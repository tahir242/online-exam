<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Exam;
use App\Models\ExamRegistration;
use App\Models\StudentGroup;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Exam\ExamRuleException;
use App\Services\Exam\RegistrationService;
use App\Support\Format;
use App\Support\Spreadsheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Candidates of an examination: registration, approval, seating, and the candidate list. */
class RegistrationController extends Controller
{
    public function __construct(private RegistrationService $registrations) {}

    private function guard(Exam $exam, ?ExamRegistration $reg = null): void
    {
        Gate::authorize('manageRegistrations', $exam);
        abort_if($reg && $reg->exam_id !== $exam->id, 404);
    }

    private function query(Request $request, Exam $exam)
    {
        return ExamRegistration::where('exam_id', $exam->id)
            ->with(['user:id,name,username,email,is_active', 'user.profile:id,user_id,registration_no', 'enrollment.group:id,name', 'center:id,code,name', 'room:id,name,code'])
            ->when($request->input('status'), fn ($q, $s) => $q->where('exam_registrations.status', $s))
            ->when($request->integer('center'), fn ($q, $c) => $q->where('exam_registrations.exam_center_id', $c))
            ->when($request->input('seating') === 'unseated', fn ($q) => $q->whereNull('exam_registrations.exam_room_id'))
            ->when($request->string('q')->trim()->value(), fn ($q, $t) => $q->whereHas('user', fn ($u) => $u->search($t)));
    }

    /** All upcoming examinations with registration counts. */
    public function overview(): View
    {
        return view('admin.registrations.overview', [
            'exams' => Exam::with(['course:id,code', 'centers:id,code'])->where('status', '!=', 'cancelled')->where('ends_at', '>', now()->subDays(7))
                ->withCount([
                    'registrations as approved_count' => fn ($q) => $q->where('status', 'approved'),
                    'registrations as pending_count' => fn ($q) => $q->where('status', 'pending'),
                    'registrations as unseated_count' => fn ($q) => $q->where('status', '!=', 'cancelled')->whereNull('exam_room_id'),
                ])->orderBy('starts_at')->get(),
        ]);
    }

    public function index(Request $request, Exam $exam): View
    {
        $this->guard($exam);
        $exam->load(['centers.rooms', 'course', 'academicSession']);

        return view('admin.registrations.index', [
            'exam' => $exam,
            'registrations' => $this->query($request, $exam)->join('users', 'users.id', '=', 'exam_registrations.user_id')
                ->orderBy('users.name')->select('exam_registrations.*')->paginate(50)->withQueryString(),
            'counts' => ExamRegistration::where('exam_id', $exam->id)->selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status'),
            'unseated' => ExamRegistration::where('exam_id', $exam->id)->where('status', '!=', 'cancelled')->whereNull('exam_room_id')->count(),
            'attempted' => $exam->attempts()->pluck('status', 'user_id'),
            'courses' => Course::where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn ($c) => [$c->id => $c->label()]),
            'sessions' => AcademicSession::orderByDesc('starts_on')->pluck('name', 'id'),
            'groups' => StudentGroup::where('is_active', true)->when($exam->course_id, fn ($q) => $q->where(fn ($w) => $w->whereNull('course_id')->orWhere('course_id', $exam->course_id)))
                ->orderBy('name')->pluck('name', 'id'),
            'rooms' => $exam->centers->flatMap(fn ($c) => $c->rooms->where('is_active', true)->mapWithKeys(fn ($r) => [$r->id => $c->name.' / '.$r->name])),
            'centers' => $exam->centers->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request, Exam $exam): RedirectResponse
    {
        $this->guard($exam);
        $data = $request->validate([
            'student' => ['required', 'string', 'max:190'],
            'seat_no' => ['nullable', 'string', 'max:20'],
            'exam_room_id' => ['nullable', 'integer'],
            'exam_center_id' => ['nullable', 'integer'],
        ]);
        $key = trim($data['student']);
        $student = User::students()->where(fn ($q) => $q->where('username', $key)->orWhere('email', $key)
            ->orWhereHas('profile', fn ($p) => $p->where('registration_no', $key)))->first();
        if (! $student) {
            return back()->withInput()->withErrors(['student' => 'No student account matches this username, email or registration number.']);
        }
        try {
            $created = $this->registrations->register($exam, $student, $request->user(), $data);
        } catch (ExamRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        $warning = $exam->course_id && ! $this->registrations->matchingEnrollment($exam, $student)
            ? " Note: {$student->name} is not actively enrolled in {$exam->course?->code}." : '';

        return back()->with('success', ($created ? "{$student->name} registered." : "{$student->name} was already registered; details updated.").$warning);
    }

    public function update(Request $request, Exam $exam, ExamRegistration $registration): RedirectResponse
    {
        $this->guard($exam, $registration);
        $data = $request->validate([
            'exam_center_id' => ['nullable', 'integer'],
            'exam_room_id' => ['nullable', 'integer'],
            'seat_no' => ['nullable', 'string', 'max:20'],
        ]);
        try {
            $place = $this->registrations->placement($exam, $data);
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage());
        }
        $place += ['exam_center_id' => null, 'exam_room_id' => null, 'seat_no' => null];
        try {
            // Room capacity and seat numbers count every examination held in the room at the same time.
            DB::transaction(function () use ($exam, $registration, $place) {
                if ($place['exam_room_id']) {
                    $this->registrations->assertRoomHasSpace($exam, $place['exam_room_id'], $place['seat_no'], $registration->id);
                }
                $registration->update($place);
            });
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Seating updated for '.$registration->user->name.'.');
    }

    public function bulk(Request $request, Exam $exam): RedirectResponse
    {
        $this->guard($exam);
        $data = $request->validate([
            'action' => ['required', 'in:register,approve_pending,allocate_seats'],
            'course_id' => ['required_if:action,register', 'nullable', 'integer', Rule::exists('courses', 'id')->whereNull('deleted_at')],
            'academic_session_id' => ['nullable', 'integer', 'exists:academic_sessions,id'],
            'student_group_id' => ['nullable', 'integer', 'exists:student_groups,id'],
            'exam_center_id' => ['nullable', 'integer'],
        ], ['course_id.required_if' => 'Choose the course whose enrolled students should be registered.']);
        try {
            if ($data['action'] === 'approve_pending') {
                $n = 0;
                ExamRegistration::where('exam_id', $exam->id)->where('status', 'pending')->each(function ($r) use ($request, &$n) {
                    $this->registrations->approve($r, $request->user());
                    $n++;
                });

                return back()->with('success', "{$n} registration(s) approved.");
            }
            if ($data['action'] === 'allocate_seats') {
                $r = $this->registrations->allocateSeats($exam, $request->user());

                return back()->with($r['unseated'] ? 'warning' : 'success', "{$r['seated']} candidate(s) seated."
                    .($r['unseated'] ? " {$r['unseated']} could not be seated: add rooms or capacity at the examination's centres." : ''));
            }
            $c = $this->registrations->bulk($exam, $request->user(), (int) $data['course_id'], $data['academic_session_id'] ?? null,
                $data['student_group_id'] ?? null, $data['exam_center_id'] ?? null);
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "{$c['created']} student(s) registered; {$c['existing']} were already registered.");
    }

    public function approve(Request $request, Exam $exam, ExamRegistration $registration): RedirectResponse
    {
        $this->guard($exam, $registration);
        try {
            $this->registrations->approve($registration, $request->user());
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Registration approved.');
    }

    public function cancel(Request $request, Exam $exam, ExamRegistration $registration): RedirectResponse
    {
        $this->guard($exam, $registration);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
        try {
            $this->registrations->cancel($registration, $request->user(), $data['reason'] ?? null);
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Registration cancelled.');
    }

    public function restore(Request $request, Exam $exam, ExamRegistration $registration): RedirectResponse
    {
        $this->guard($exam, $registration);
        try {
            $this->registrations->restore($registration, $request->user());
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Registration restored.');
    }

    /** Candidate list / attendance sheet. */
    public function export(Request $request, Exam $exam, AuditLogger $audit): BinaryFileResponse
    {
        $this->guard($exam);
        $audit->log('registrations.exported', $exam);
        $attempts = $exam->attempts()->get(['user_id', 'status', 'started_at', 'submitted_at'])->keyBy('user_id');

        return Spreadsheet::download($exam->code.'-candidates.xlsx',
            ['Student', 'Username', 'Registration no.', 'Email', 'Group', 'Registration', 'Centre', 'Room', 'Seat', 'Attempt status', 'Started', 'Submitted', 'Signature'],
            (function () use ($request, $exam, $attempts) {
                foreach ($this->query($request, $exam)->orderBy('exam_center_id')->orderBy('exam_room_id')->orderBy('seat_no')->lazy(500) as $r) {
                    $a = $attempts[$r->user_id] ?? null;
                    yield [$r->user->name, $r->user->username, $r->user->profile?->registration_no, $r->user->email, $r->enrollment?->group?->name,
                        ExamRegistration::STATUSES[$r->status] ?? $r->status, $r->center?->name, $r->room?->name, $r->seat_no,
                        $a ? str_replace('_', ' ', $a->status) : 'not started', Format::dateTime($a?->started_at), Format::dateTime($a?->submitted_at), ''];
                }
            })(), [28, 18, 16, 28, 16, 14, 22, 14, 12, 16, 18, 18, 20]);
    }
}
