<?php

namespace App\Http\Controllers;

use App\Models\AttemptActivityEvent;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamIncident;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Exam\ExamDeliveryService;
use App\Services\Exam\ExamRuleException;
use App\Services\Monitoring\MonitoringService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class MonitoringController extends Controller
{
    public function __construct(private MonitoringService $monitoring) {}

    /** Exams the user may monitor: everything for monitoring.all, assigned exams for invigilators. */
    public static function monitorable(User $user)
    {
        abort_unless($user->can('monitoring.all') || $user->can('monitoring.assigned'), 403);

        return Exam::scheduled()->when(! $user->can('monitoring.all'), fn ($q) => $q->whereHas('invigilators', fn ($w) => $w->where('users.id', $user->id)));
    }

    public function index(Request $request): View
    {
        $base = self::monitorable($request->user());

        return view('monitoring.index', [
            'running' => (clone $base)->running()->withCount([
                'attempts as writing_count' => fn ($q) => $q->where('status', 'in_progress'),
                'attempts as finished_count' => fn ($q) => $q->where('status', '!=', 'in_progress'),
                'attempts as flagged_count' => fn ($q) => $q->where('flagged', true),
                'registrations as registered_count' => fn ($q) => $q->where('status', 'approved'),
            ])->orderBy('ends_at')->get(),
            'upcoming' => (clone $base)->upcoming()->where('starts_at', '<', now()->addDays(7))->orderBy('starts_at')->take(20)->get(),
            'recent' => (clone $base)->completed()->where('ends_at', '>', now()->subDays(2))->orderByDesc('ends_at')->take(10)->get(),
        ]);
    }

    public function exam(Exam $exam): View
    {
        Gate::authorize('monitor', $exam);

        return view('monitoring.exam', ['exam' => $exam->load(['centers:id,name', 'paper:id,title'])]);
    }

    public function attempt(ExamAttempt $attempt): View
    {
        Gate::authorize('monitor', $attempt);
        $attempt->load(['exam', 'user', 'registration.room']);

        return view('monitoring.attempt', [
            'attempt' => $attempt,
            'events' => AttemptActivityEvent::where('exam_attempt_id', $attempt->id)->orderBy('id')->get(),
            'incidents' => ExamIncident::with('reporter:id,name')->where('exam_attempt_id', $attempt->id)->latest()->get(),
            'answered' => $attempt->attemptQuestions()->where(fn ($q) => $q->whereNotNull('selected_option_ids')->orWhereNotNull('answer_text'))->count(),
            'review' => $attempt->attemptQuestions()->where('is_marked_for_review', true)->count(),
            'lastSeen' => app(ExamDeliveryService::class)->lastSeen($attempt->id),
        ]);
    }

    public function incident(Request $request, Exam $exam, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('monitor', $exam);
        abort_unless($request->user()->can('incidents.manage'), 403);
        $data = $request->validate([
            'exam_attempt_id' => ['nullable', 'integer', 'exists:exam_attempts,id,exam_id,'.$exam->id],
            'severity' => ['required', 'in:low,medium,high'],
            'category' => ['required', 'in:misconduct,technical,identity,health,disturbance,other'],
            'description' => ['required', 'string', 'max:2000'],
            'action_taken' => ['nullable', 'in:none,warning'],
        ]);
        $attempt = isset($data['exam_attempt_id']) ? ExamAttempt::find($data['exam_attempt_id']) : null;
        $incident = ExamIncident::create($data + ['exam_id' => $exam->id, 'student_id' => $attempt?->user_id, 'reported_by' => $request->user()->id]);
        $audit->log('incident.reported', $incident, [], ['severity' => $data['severity'], 'category' => $data['category']]);

        return back()->with('success', 'Incident recorded.');
    }

    public function terminate(Request $request, ExamAttempt $attempt): RedirectResponse
    {
        Gate::authorize('monitor', $attempt);
        abort_unless($request->user()->can('incidents.manage'), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']], ['reason.required' => 'A reason is required to end an attempt.']);
        try {
            $this->monitoring->terminate($attempt, $request->user(), $data['reason']);
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'The attempt has been ended and submitted. Answers saved so far will be evaluated.');
    }

    public function extend(Request $request, ExamAttempt $attempt): RedirectResponse
    {
        Gate::authorize('monitor', $attempt);
        abort_unless($request->user()->can('incidents.manage'), 403);
        $data = $request->validate([
            'minutes' => ['required', 'integer', 'min:1', 'max:120'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);
        try {
            $this->monitoring->extend($attempt, $request->user(), $data['minutes'], $data['reason']);
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "{$data['minutes']} minute(s) added. The candidate's timer updates within a few seconds.");
    }
}
