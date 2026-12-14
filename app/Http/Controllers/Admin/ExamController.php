<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ExamRequest;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Exam;
use App\Models\ExamCenter;
use App\Models\ExamRoom;
use App\Models\Paper;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ExamController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Exam::class);
        $state = $request->input('state');
        $exams = Exam::with(['paper:id,title,code,version', 'course:id,code,name', 'centers:id,code,name'])
            ->withCount(['registrations as registered_count' => fn ($q) => $q->where('status', '!=', 'cancelled'), 'attempts'])
            ->when($request->string('q')->trim()->value(), fn ($q, $t) => $q->where(fn ($w) => $w->where('title', 'like', "%$t%")->orWhere('code', 'like', "%$t%")))
            ->when($state === 'upcoming', fn ($q) => $q->upcoming())
            ->when($state === 'running', fn ($q) => $q->running())
            ->when($state === 'completed', fn ($q) => $q->completed())
            ->when($state === 'draft', fn ($q) => $q->where('status', 'draft'))
            ->when($state === 'cancelled', fn ($q) => $q->where('status', 'cancelled'))
            ->when($request->input('course'), fn ($q, $c) => $q->where('course_id', $c))
            ->orderByDesc('starts_at')->paginate(25)->withQueryString();

        return view('admin.exams.index', ['exams' => $exams, 'courses' => Course::orderBy('code')->get()->mapWithKeys(fn ($c) => [$c->id => $c->label()])]);
    }

    private function formData(Exam $exam): array
    {
        return [
            'exam' => $exam,
            // Approved papers can be scheduled; drafts and papers under review only for draft examinations.
            'papers' => Paper::whereIn('status', [Paper::STATUS_APPROVED, Paper::STATUS_DRAFT, Paper::STATUS_REVIEW])
                ->orWhere('id', $exam->paper_id)->orderBy('code')->orderByDesc('version')
                ->get(['id', 'title', 'code', 'version', 'status', 'course_id', 'duration_minutes', 'total_marks']),
            'courses' => Course::where('is_active', true)->orWhere('id', $exam->course_id)->orderBy('code')->get()->mapWithKeys(fn ($c) => [$c->id => $c->label()]),
            'sessions' => AcademicSession::orderByDesc('starts_on')->pluck('name', 'id'),
            'centers' => ExamCenter::where('is_active', true)->orWhereIn('id', $exam->exists ? $exam->centers()->pluck('exam_centers.id') : [])
                ->withSum('rooms', 'capacity')->orderBy('name')->get(['id', 'code', 'name']),
            'selectedCenters' => old('centers', $exam->exists ? $exam->centers()->pluck('exam_centers.id')->all() : []),
            'hasAttempts' => $exam->exists && $exam->attempts()->exists(),
        ];
    }

    public function create(Request $request, SettingsService $settings): View
    {
        Gate::authorize('create', Exam::class);
        $paper = $request->integer('paper') ? Paper::find($request->integer('paper')) : null;
        $exam = new Exam([
            'mode' => 'onsite', 'timing_mode' => 'fixed_window', 'max_attempts' => 1, 'negative_marking' => true,
            'result_policy' => 'manual', 'violation_warning_threshold' => 1, 'max_violations' => 0, 'violation_action' => 'record',
            'status' => 'draft', 'duration_minutes' => $paper?->duration_minutes ?? 60, 'paper_id' => $paper?->id,
            'title' => $paper?->title, 'starts_at' => now()->addDay()->setTime(9, 0), 'course_id' => $paper?->course_id,
            'academic_session_id' => AcademicSession::current()?->id,
        ]);
        $exam->code = 'EX-'.now()->format('ymd').'-'.str_pad((string) (Exam::withTrashed()->count() + 1), 3, '0', STR_PAD_LEFT);

        return view('admin.exams.form', $this->formData($exam));
    }

    public function store(ExamRequest $request): RedirectResponse
    {
        $exam = DB::transaction(function () use ($request) {
            $exam = Exam::create($request->examData() + ['created_by' => $request->user()->id]);
            $exam->centers()->sync($request->input('mode') === 'onsite' ? $request->input('centers', []) : []);

            return $exam;
        });
        $this->audit->log('exam.created', $exam, [], $exam->only(['code', 'title', 'starts_at', 'ends_at', 'status']));

        return redirect()->route('admin.exams.show', $exam)->with('success', 'Examination saved. Next: register candidates and assign invigilators.');
    }

    public function show(Exam $exam): View
    {
        Gate::authorize('view', $exam);
        $exam->load(['paper', 'course', 'academicSession', 'centers.rooms', 'staff']);
        $regs = $exam->registrations()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $attempts = $exam->attempts()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $results = $exam->attempts()->where('status', '!=', 'in_progress')->selectRaw('result_status, COUNT(*) as n')->groupBy('result_status')->pluck('n', 'result_status');

        return view('admin.exams.show', [
            'exam' => $exam,
            'regs' => $regs,
            'attemptCounts' => $attempts,
            'results' => $results,
            'staffCandidates' => User::role([User::ROLE_INVIGILATOR, User::ROLE_EXAMINER, User::ROLE_COORDINATOR, User::ROLE_ADMIN])
                ->where('is_active', true)->orderBy('name')->get(['id', 'name', 'username']),
            'rooms' => $exam->centers->flatMap(fn ($c) => $c->rooms->mapWithKeys(fn ($r) => [$r->id => $c->name.' / '.$r->name])),
            'incidents' => $exam->incidents()->with('reporter:id,name')->latest()->take(10)->get(),
        ]);
    }

    public function edit(Exam $exam): View
    {
        Gate::authorize('update', $exam);

        return view('admin.exams.form', $this->formData($exam));
    }

    public function update(ExamRequest $request, Exam $exam): RedirectResponse
    {
        $data = $request->examData();
        $old = $exam->only(array_keys($data));
        $oldCenters = $exam->centers()->pluck('exam_centers.id')->sort()->values()->all();
        DB::transaction(function () use ($exam, $data, $request) {
            $exam->update($data);
            $exam->centers()->sync($request->input('mode') === 'onsite' ? $request->input('centers', []) : []);
        });
        [$o, $n] = AuditLogger::diff($old, $exam->only(array_keys($data)));
        $newCenters = $exam->centers()->pluck('exam_centers.id')->sort()->values()->all();
        if ($oldCenters !== $newCenters) {
            [$o['centers'], $n['centers']] = [$oldCenters, $newCenters];
        }
        $this->audit->log('exam.updated', $exam, $o, $n);

        // Candidates already writing get the added time (the request refuses making the window end earlier).
        if (array_key_exists('ends_at', $n) && $old['ends_at'] && $exam->ends_at->gt($old['ends_at'])) {
            $this->extendRunningAttempts($exam, $old['ends_at']);
        }
        $msg = 'Examination updated.';
        if (array_intersect(array_keys($n), ['negative_marking', 'floor_score_at_zero', 'passing_marks']) && $exam->attempts()->where('status', '!=', 'in_progress')->exists()) {
            $msg .= ' Scoring rules changed: use "Recalculate" on the results page to apply them to submitted attempts.';
        }

        return redirect()->route('admin.exams.show', $exam)->with('success', $msg);
    }

    /**
     * Moves the deadlines of attempts in progress after the window was extended. Never shortens a
     * deadline, so time extensions given to individual candidates are kept.
     *  - Fixed window: everyone ends with the window, so each deadline moves by the same amount.
     *  - Per candidate: an attempt cut short by the old closing time gets up to its full duration.
     */
    private function extendRunningAttempts(Exam $exam, $oldEnds): void
    {
        $oldEnds = Carbon::parse($oldEnds);
        $added = (int) $oldEnds->diffInSeconds($exam->ends_at);
        DB::transaction(function () use ($exam, $added) {
            $exam->attempts()->where('status', 'in_progress')->lockForUpdate()->get()->each(function ($a) use ($exam, $added) {
                $new = $exam->timing_mode === 'fixed_window'
                    ? $a->deadline_at->copy()->addSeconds($added)
                    : $a->started_at->copy()->addMinutes($exam->duration_minutes)->min($exam->ends_at)->max($a->deadline_at);
                if ($new->ne($a->deadline_at)) {
                    $this->audit->log('attempt.deadline_moved', $a, ['deadline_at' => $a->deadline_at->toIso8601String()],
                        ['deadline_at' => $new->toIso8601String()], 'Examination window extended');
                    $a->forceFill(['deadline_at' => $new])->save();
                }
            });
        });
    }

    public function destroy(Exam $exam): RedirectResponse
    {
        if (! request()->user()->can('delete', $exam)) {
            // Say which rule applies: missing permission, or candidates have already sat it.
            abort_unless(request()->user()->can('exams.manage'), 403, 'You are not allowed to delete examinations.');

            return back()->with('error', 'Examinations that candidates have attempted cannot be deleted. Cancel or archive them instead.');
        }
        $exam->registrations()->delete();
        $exam->delete();
        $this->audit->log('exam.deleted', $exam, $exam->only(['code', 'title']));

        return redirect()->route('admin.exams.index')->with('success', 'Examination deleted.');
    }

    public function cancel(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('update', $exam);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Give a reason for the cancellation.']);
        if ($exam->attempts()->where('status', 'in_progress')->exists()) {
            return back()->with('error', 'Candidates are currently writing this examination. End their attempts from the monitoring screen first.');
        }
        $old = $exam->status;
        $exam->update(['status' => 'cancelled']);
        $this->audit->log('exam.cancelled', $exam, ['status' => $old], ['status' => 'cancelled'], $data['reason']);

        return back()->with('success', 'Examination cancelled. Candidates can no longer start it.');
    }

    public function addStaff(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('update', $exam);
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'role' => ['required', 'in:invigilator,examiner'],
            'exam_room_id' => ['nullable', 'integer', Rule::exists('exam_rooms', 'id')->whereIn('exam_center_id', $exam->centers()->pluck('exam_centers.id')->all())],
        ]);
        $user = User::findOrFail($data['user_id']);
        $needed = $data['role'] === 'invigilator' ? 'monitoring.assigned' : 'evaluation.perform';
        if (! $user->can($needed) && ! $user->can($data['role'] === 'invigilator' ? 'monitoring.all' : 'evaluation.moderate')) {
            return back()->with('error', "{$user->name} does not have a role that allows {$data['role']} duties.");
        }
        DB::table('exam_staff')->updateOrInsert(
            ['exam_id' => $exam->id, 'user_id' => $user->id, 'role' => $data['role']],
            ['exam_room_id' => $data['exam_room_id'] ?? null, 'exam_center_id' => isset($data['exam_room_id']) ? ExamRoom::find($data['exam_room_id'])?->exam_center_id : null,
                'updated_at' => now(), 'created_at' => now()]
        );
        $this->audit->log('exam.staff_added', $exam, [], ['user' => $user->username, 'role' => $data['role']]);

        return back()->with('success', "{$user->name} assigned as {$data['role']}.");
    }

    public function removeStaff(Exam $exam, User $user, string $role): RedirectResponse
    {
        Gate::authorize('update', $exam);
        abort_unless(in_array($role, ['invigilator', 'examiner'], true), 404);
        DB::table('exam_staff')->where(['exam_id' => $exam->id, 'user_id' => $user->id, 'role' => $role])->delete();
        $this->audit->log('exam.staff_removed', $exam, ['user' => $user->username, 'role' => $role], []);

        return back()->with('success', 'Assignment removed.');
    }
}
