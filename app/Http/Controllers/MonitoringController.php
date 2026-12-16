<?php

namespace App\Http\Controllers;

use App\Models\AttemptActivityEvent;
use App\Models\CameraSnapshot;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamIncident;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Exam\ExamDeliveryService;
use App\Services\Exam\ExamRuleException;
use App\Services\Monitoring\MonitoringService;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
            'events' => AttemptActivityEvent::where('exam_attempt_id', $attempt->id)->orderByDesc('id')->get(),
            'snapshots' => CameraSnapshot::with(['event', 'reviewer:id,name'])->where('exam_attempt_id', $attempt->id)->orderByDesc('id')->get(),
            'incidents' => ExamIncident::with('reporter:id,name')->where('exam_attempt_id', $attempt->id)->latest()->get(),
            'answered' => $attempt->attemptQuestions()->where(fn ($q) => $q->whereNotNull('selected_option_ids')->orWhereNotNull('answer_text'))->count(),
            'review' => $attempt->attemptQuestions()->where('is_marked_for_review', true)->count(),
            'lastSeen' => app(ExamDeliveryService::class)->lastSeen($attempt->id),
        ]);
    }

    /** An evidence photo, for staff who may monitor the attempt. Every view is written to the audit log. */
    public function snapshot(CameraSnapshot $snapshot, AuditLogger $audit): StreamedResponse
    {
        Gate::authorize('monitor', $snapshot->attempt);
        abort_unless($snapshot->hasImage() && Storage::disk(CameraSnapshot::DISK)->exists($snapshot->path), 404);
        $audit->log('camera.snapshot_viewed', $snapshot);

        return self::image($snapshot);
    }

    /**
     * A small copy of an evidence photo for the thumbnail grid. Seeing thumbnails is audit-logged once an
     * hour per person and photo, so paging through the grid does not flood the log; opening the full photo
     * is logged every time.
     */
    public function thumbnail(CameraSnapshot $snapshot, AuditLogger $audit): Response
    {
        Gate::authorize('monitor', $snapshot->attempt);
        abort_unless($snapshot->hasImage() && Storage::disk(CameraSnapshot::DISK)->exists($snapshot->path), 404);
        if (Cache::add('snapshot.previewed.'.auth()->id().'.'.$snapshot->id, true, now()->addHour())) {
            $audit->log('camera.snapshot_previewed', $snapshot);
        }

        $bytes = Storage::disk(CameraSnapshot::DISK)->get($snapshot->path);
        $image = @imagecreatefromstring((string) $bytes);
        if ($image !== false && imagesx($image) > 320) {
            $small = imagescale($image, 320);
            if ($small !== false) {
                ob_start();
                imagejpeg($small, null, 75);
                $bytes = (string) ob_get_clean();
            }
        }

        return response($bytes, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
    }

    /**
     * Confirm an alert (the photo is kept with a new incident) or dismiss it as a detection mistake
     * (the photo is deleted at once).
     */
    public function reviewSnapshot(Request $request, CameraSnapshot $snapshot, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('monitor', $snapshot->attempt);
        abort_unless($request->user()->can('incidents.manage'), 403);
        $data = $request->validate([
            'decision' => ['required', 'in:confirm,dismiss'],
            'severity' => ['nullable', 'in:low,medium,high'],
            'note' => ['nullable', 'string', 'max:1000'],
            'continue' => ['nullable', 'boolean'],
        ]);
        // From the viewer: come back to the candidate's page and open the next photo still to review.
        $back = fn (string $level, string $message) => ($request->boolean('continue')
            ? redirect()->to(route('monitoring.attempt', $snapshot->exam_attempt_id).'?review=1#camera-evidence')
            : back())->with($level, $message);
        $this->monitoring->forget($snapshot->exam);
        if ($snapshot->review !== 'pending') {
            return $back('error', 'This photo has already been reviewed.');
        }

        if ($data['decision'] === 'dismiss') {
            $snapshot->forceFill(['review' => 'dismissed', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()])->save();
            $snapshot->deleteImage();
            $audit->log('camera.snapshot_dismissed', $snapshot, [], [], $data['note'] ?? null);

            return $back('success', 'Alert dismissed. The photo has been deleted.');
        }

        abort_unless($snapshot->hasImage(), 422, 'The photo is no longer available.');
        DB::transaction(function () use ($snapshot, $data, $request, $audit) {
            $snapshot->loadMissing('event', 'attempt');
            $incident = ExamIncident::create([
                'exam_id' => $snapshot->exam_id, 'exam_attempt_id' => $snapshot->exam_attempt_id, 'student_id' => $snapshot->attempt->user_id,
                'reported_by' => $request->user()->id, 'severity' => $data['severity'] ?? 'medium', 'category' => 'misconduct',
                'description' => 'Camera evidence confirmed: '.lcfirst($snapshot->event->label()).' at '.Format::dateTime($snapshot->event->created_at)
                    .(($data['note'] ?? '') !== '' ? '. '.$data['note'] : '.'),
            ]);
            $snapshot->forceFill(['review' => 'confirmed', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'exam_incident_id' => $incident->id])->save();
            $audit->log('camera.snapshot_confirmed', $snapshot, [], ['incident' => $incident->id]);
        });

        return $back('success', 'Alert confirmed and recorded as an incident. The photo is kept with it.');
    }

    /** Stream a stored evidence photo without letting browsers or proxies keep a copy. */
    private static function image(CameraSnapshot $snapshot): StreamedResponse
    {
        return Storage::disk(CameraSnapshot::DISK)->response($snapshot->path, 'camera-evidence-'.$snapshot->id.'.jpg', [
            'Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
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

    public function reopen(Request $request, ExamAttempt $attempt): RedirectResponse
    {
        Gate::authorize('monitor', $attempt);
        abort_unless($request->user()->can('incidents.manage'), 403);
        $data = $request->validate([
            'minutes' => ['nullable', 'integer', 'min:0', 'max:120'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ], ['reason.required' => 'A reason is required to reopen an attempt.']);
        try {
            $this->monitoring->reopen($attempt, $request->user(), (int) ($data['minutes'] ?? 0), $data['reason']);
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'The attempt is open again. The candidate can continue from the examination page with their saved answers.');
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
