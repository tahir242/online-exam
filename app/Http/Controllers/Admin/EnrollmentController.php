<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\StudentEnrollment;
use App\Models\StudentGroup;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Format;
use App\Support\Spreadsheet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Student enrollments: which student studies which course in which session (and group).
 * Enrollments are never overwritten: a status change ends an enrollment and keeps it as history.
 */
class EnrollmentController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    private function filtered(Request $request): Builder
    {
        return StudentEnrollment::query()
            ->with(['user:id,name,username,email', 'user.profile:id,user_id,registration_no', 'course:id,code,name', 'academicSession:id,name', 'group:id,name'])
            ->when($request->integer('course'), fn ($q, $v) => $q->where('course_id', $v))
            ->when($request->integer('session'), fn ($q, $v) => $q->where('academic_session_id', $v))
            ->when($request->integer('group'), fn ($q, $v) => $q->where('student_group_id', $v))
            ->when($request->input('status', 'active'), fn ($q, $v) => $v === 'all' ? $q : $q->where('status', $v))
            ->when($request->string('q')->trim()->value(), fn ($q, $t) => $q->whereHas('user', fn ($u) => $u->search($t)));
    }

    public function index(Request $request): View
    {
        $current = AcademicSession::current();

        return view('admin.academic.enrollments', [
            'enrollments' => $this->filtered($request)->latest('enrolled_on')->latest('id')->paginate(50)->withQueryString(),
            'courses' => Course::where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn ($c) => [$c->id => $c->label()]),
            'sessions' => AcademicSession::orderByDesc('starts_on')->pluck('name', 'id'),
            'groups' => StudentGroup::with('academicSession:id,name')->where('is_active', true)
                ->when($request->integer('course'), fn ($q, $c) => $q->where('course_id', $c))->orderBy('name')->get()
                ->mapWithKeys(fn ($g) => [$g->id => $g->label()]),
            'current' => $current,
        ]);
    }

    private function placement(Request $request): array
    {
        $data = $request->validate([
            'course_id' => ['required', 'integer', Rule::exists('courses', 'id')->whereNull('deleted_at')],
            'academic_session_id' => ['required', 'integer', 'exists:academic_sessions,id'],
            'student_group_id' => ['nullable', 'integer', Rule::exists('student_groups', 'id')->whereNull('deleted_at')],
            'enrolled_on' => ['nullable', 'date'],
        ]);
        if (! empty($data['student_group_id'])) {
            $group = StudentGroup::find($data['student_group_id']);
            if (($group->course_id && $group->course_id !== (int) $data['course_id'])
                || ($group->academic_session_id && $group->academic_session_id !== (int) $data['academic_session_id'])) {
                back()->withErrors(['student_group_id' => 'The group belongs to a different course or session.'])->withInput()->throwResponse();
            }
        }

        return $data + ['enrolled_on' => $data['enrolled_on'] ?? now()->toDateString()];
    }

    /** Enroll one student, or move an existing enrollment for the same course/session back to active. */
    private function enroll(User $student, array $placement, Request $request, ?string $number = null): string
    {
        $existing = StudentEnrollment::where('user_id', $student->id)->where('course_id', $placement['course_id'])
            ->where('academic_session_id', $placement['academic_session_id'])->first();
        if ($existing && $existing->status === StudentEnrollment::STATUS_ACTIVE) {
            return 'exists';
        }
        if ($existing) {
            $old = $existing->only(['status', 'student_group_id']);
            $existing->update(['status' => StudentEnrollment::STATUS_ACTIVE, 'ended_on' => null, 'student_group_id' => $placement['student_group_id'] ?? null]);
            $this->audit->log('enrollment.reactivated', $existing, $old, $existing->only(['status', 'student_group_id']));

            return 'reactivated';
        }
        $enrollment = StudentEnrollment::create($placement + ['user_id' => $student->id, 'status' => StudentEnrollment::STATUS_ACTIVE,
            'enrollment_no' => $number, 'created_by' => $request->user()->id]);
        $this->audit->log('enrollment.created', $enrollment, [], $enrollment->only(['user_id', 'course_id', 'academic_session_id', 'student_group_id']));

        return 'created';
    }

    public function store(Request $request): RedirectResponse
    {
        $placement = $this->placement($request);
        $request->validate([
            'student' => ['required', 'string', 'max:150'],
            'enrollment_no' => ['nullable', 'string', 'max:50'],
        ], ['student.required' => 'Enter the student’s username, email or registration number.']);
        $id = trim((string) $request->input('student'));
        $student = User::students()->where(fn ($q) => $q->where('username', $id)->orWhere('email', $id)
            ->orWhereHas('profile', fn ($p) => $p->where('registration_no', $id)))->first();
        if (! $student) {
            return back()->withInput()->withErrors(['student' => 'No student account matches “'.$id.'”.']);
        }
        $result = $this->enroll($student, $placement, $request, $request->input('enrollment_no'));

        return back()->with($result === 'exists' ? 'warning' : 'success', match ($result) {
            'exists' => "{$student->name} is already actively enrolled in this course and session.",
            'reactivated' => "{$student->name}'s earlier enrollment was reactivated.",
            default => "{$student->name} enrolled.",
        });
    }

    /**
     * Bulk enrollment: a list of usernames, emails or registration numbers (one per line or separated by
     * commas), or all active students of another group (e.g. promote a cohort to the next session).
     */
    public function bulk(Request $request): RedirectResponse
    {
        $placement = $this->placement($request);
        $request->validate([
            'identifiers' => ['required_without:from_group', 'nullable', 'string', 'max:200000'],
            'from_group' => ['required_without:identifiers', 'nullable', 'integer', 'exists:student_groups,id'],
        ], ['identifiers.required_without' => 'Paste the students to enroll, or choose a group to copy from.']);

        $notFound = [];
        if ($request->filled('identifiers')) {
            $ids = collect(preg_split('/[\s,;]+/', (string) $request->input('identifiers')))->map(fn ($v) => trim($v))->filter()->unique()->values();
            if ($ids->count() > 2000) {
                return back()->withInput()->with('error', 'Enroll at most 2,000 students at a time.');
            }
            $byProfile = StudentProfile::whereIn('registration_no', $ids)->pluck('user_id', 'registration_no');
            $users = User::students()->where(fn ($q) => $q->whereIn('username', $ids)->orWhereIn('email', $ids)->orWhereIn('id', $byProfile->values()))->get();
            $found = $users->flatMap(fn ($u) => [mb_strtolower($u->username), mb_strtolower((string) $u->email)])
                ->merge($byProfile->keys()->map(fn ($k) => mb_strtolower($k)))->flip();
            $notFound = $ids->reject(fn ($v) => $found->has(mb_strtolower($v)))->values()->all();
        } else {
            $users = User::students()->whereHas('enrollments', fn ($q) => $q->active()->where('student_group_id', $request->integer('from_group')))->get();
        }

        $counts = ['created' => 0, 'reactivated' => 0, 'exists' => 0];
        DB::transaction(function () use ($users, $placement, $request, &$counts) {
            foreach ($users as $u) {
                $counts[$this->enroll($u, $placement, $request)]++;
            }
        });

        $msg = "{$counts['created']} enrolled";
        $msg .= $counts['reactivated'] ? ", {$counts['reactivated']} reactivated" : '';
        $msg .= $counts['exists'] ? ", {$counts['exists']} already enrolled" : '';
        $redirect = back()->with('success', $msg.'.');
        if ($notFound) {
            $redirect->with('warning', count($notFound).' not found or not students: '.implode(', ', array_slice($notFound, 0, 20)).(count($notFound) > 20 ? ' …' : ''));
        }

        return $redirect;
    }

    /** Change status or group. Ending an enrollment keeps it as history. */
    public function update(Request $request, StudentEnrollment $enrollment): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(StudentEnrollment::STATUSES))],
            'student_group_id' => ['nullable', 'integer', Rule::exists('student_groups', 'id')->where(fn ($q) => $q->whereNull('deleted_at')
                ->where(fn ($w) => $w->whereNull('course_id')->orWhere('course_id', $enrollment->course_id)))],
            'enrollment_no' => ['nullable', 'string', 'max:50'],
            'ended_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        if ($data['status'] === StudentEnrollment::STATUS_ACTIVE) {
            $data['ended_on'] = null;
        } else {
            $data['ended_on'] ??= $enrollment->ended_on?->toDateString() ?? now()->toDateString();
        }
        $old = $enrollment->only(array_keys($data));
        $enrollment->update($data);
        [$o, $n] = AuditLogger::diff($old, $enrollment->only(array_keys($data)));
        $this->audit->log('enrollment.updated', $enrollment, $o, $n);

        return back()->with('success', 'Enrollment updated.');
    }

    public function destroy(StudentEnrollment $enrollment): RedirectResponse
    {
        if ($enrollment->registrations()->exists()) {
            return back()->with('error', 'This enrollment is linked to examination registrations. Change its status instead of deleting it.');
        }
        $enrollment->delete();
        $this->audit->log('enrollment.deleted', $enrollment, $enrollment->only(['user_id', 'course_id', 'academic_session_id']));

        return back()->with('success', 'Enrollment removed (it was entered by mistake).');
    }

    public function export(Request $request): BinaryFileResponse
    {
        $rows = $this->filtered($request)->orderBy('course_id')->orderBy('user_id')->lazy(500)->map(fn ($e) => [
            $e->user?->profile?->registration_no, $e->user?->username, $e->user?->name, $e->user?->email,
            $e->course?->code, $e->course?->name, $e->academicSession?->name, $e->group?->name, $e->enrollment_no,
            StudentEnrollment::STATUSES[$e->status] ?? $e->status, Format::date($e->enrolled_on), Format::date($e->ended_on),
        ]);
        $this->audit->log('enrollment.exported', null, [], $request->only(['course', 'session', 'group', 'status']));

        return Spreadsheet::download('enrollments-'.now()->format('Ymd-His').'.xlsx',
            ['Registration no.', 'Username', 'Name', 'Email', 'Course code', 'Course', 'Session', 'Group', 'Enrollment no.', 'Status', 'Enrolled on', 'Ended on'],
            $rows, [16, 16, 28, 28, 14, 30, 14, 16, 16, 12, 12, 12]);
    }
}
