<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\AttemptActivityEvent;
use App\Models\AttemptQuestion;
use App\Models\CameraSnapshot;
use App\Models\ExamAttempt;
use App\Services\AuditLogger;
use App\Services\Exam\ExamDeliveryService;
use App\Services\Exam\ExamRuleException;
use App\Services\SettingsService;
use App\Support\ImageProcessor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Student exam interface and its JSON API. Every action re-checks ownership and attempt state
 * on the server; nothing sent by the browser is trusted for identity, timing or scoring.
 */
class AttemptController extends Controller
{
    public function __construct(private ExamDeliveryService $delivery) {}

    /** A question's attached figure/file, only for a question that is part of the candidate's own attempt. */
    public function attachment(ExamAttempt $attempt, AttemptQuestion $attemptQuestion): Response
    {
        Gate::authorize('take', $attempt);
        abort_unless($attemptQuestion->exam_attempt_id === $attempt->id, 404);
        $path = $attemptQuestion->question?->attachment_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function take(Request $request, ExamAttempt $attempt, SettingsService $settings): View|RedirectResponse
    {
        Gate::authorize('take', $attempt);
        if ($attempt->isInProgress() && $attempt->deadline_at->isPast()) {
            $this->delivery->submit($attempt, 'timeout');
            $attempt->refresh();
        }
        if ($attempt->isFinished()) {
            return redirect()->route('attempt.finished', $attempt);
        }
        $this->delivery->touch($attempt);

        return view('student.attempt', [
            'attempt' => $attempt->load('exam.paper'),
            'payload' => $this->delivery->payload($attempt),
            'heartbeat' => (int) $settings->get('exam.heartbeat_seconds', 30),
            'defaultInstructions' => (string) $settings->get('exam.default_instructions', ''),
            'violationText' => (string) $settings->get('exam.violation_warning_text', ''),
        ]);
    }

    public function state(ExamAttempt $attempt): JsonResponse
    {
        Gate::authorize('take', $attempt);

        return response()->json($this->delivery->payload($attempt));
    }

    public function save(Request $request, ExamAttempt $attempt): JsonResponse
    {
        Gate::authorize('take', $attempt);
        $data = $request->validate([
            'id' => ['required', 'integer'],
            'rev' => ['required', 'integer', 'min:1'],
            'selected' => ['sometimes', 'array', 'max:20'],
            'selected.*' => ['integer'],
            'text' => ['sometimes', 'nullable', 'string', 'max:60000'],
            'review' => ['sometimes', 'boolean'],
        ]);

        try {
            $result = $this->delivery->saveAnswer($attempt, (int) $data['id'], $data);
        } catch (ExamRuleException $e) {
            return response()->json(['message' => $e->getMessage(), 'status' => $attempt->fresh()->status], $e->status);
        }

        return response()->json($result + ['remaining' => $attempt->secondsRemaining(), 'server_now' => now()->toIso8601String()]);
    }

    public function event(Request $request, ExamAttempt $attempt): JsonResponse
    {
        Gate::authorize('take', $attempt);
        $browserTypes = ['tab_hidden', 'window_blur', 'fullscreen_exit', 'reconnected', 'warning_shown', 'fullscreen_enter', 'offline'];
        // Camera events are accepted only for examinations that use camera monitoring.
        $cameraTypes = $attempt->exam->camera_monitoring ? AttemptActivityEvent::CAMERA_TYPES : [];
        $data = $request->validate([
            'type' => ['required', 'string', Rule::in([...$browserTypes, ...$cameraTypes])],
            'client_time' => ['nullable', 'date'],
            'duration' => ['nullable', 'integer', 'min:0', 'max:86400000'],
            'label' => ['nullable', 'required_if:type,camera_object', Rule::in(array_keys(AttemptActivityEvent::CAMERA_OBJECTS))],
            'score' => ['nullable', 'numeric', 'between:0,1'],
            'reason' => ['nullable', 'in:denied,no_camera,not_supported,ended'],
            'direction' => ['nullable', 'required_if:type,camera_looking_away', Rule::in(array_keys(AttemptActivityEvent::LOOKING_DIRECTIONS))],
        ]);
        if ($data['type'] === 'camera_object' && ! $attempt->exam->camera_detect_objects) {
            return response()->json(['message' => 'Object detection is not enabled for this examination.'], 422);
        }
        if ($data['type'] === 'camera_looking_away' && ! $attempt->exam->camera_detect_looking_away) {
            return response()->json(['message' => 'Looking-away detection is not enabled for this examination.'], 422);
        }
        // The camera monitor sends at most a few events a minute; a tighter cap keeps a faulty or
        // tampered client from filling the attempt's timeline (answers keep the shared exam limit).
        if (in_array($data['type'], AttemptActivityEvent::CAMERA_TYPES, true)) {
            $key = 'camera-events|'.$attempt->id;
            if (RateLimiter::tooManyAttempts($key, 30)) {
                return response()->json(['message' => 'Too many camera events.'], 429);
            }
            RateLimiter::hit($key, 60);
        }

        $meta = array_filter([
            'duration_ms' => $data['duration'] ?? null,
            'label' => $data['type'] === 'camera_object' ? $data['label'] : null,
            'score' => $data['type'] === 'camera_object' && isset($data['score']) ? round((float) $data['score'], 2) : null,
            'reason' => $data['type'] === 'camera_unavailable' ? ($data['reason'] ?? null) : null,
            'direction' => $data['type'] === 'camera_looking_away' ? $data['direction'] : null,
        ], fn ($v) => $v !== null);
        $result = $this->delivery->recordActivity($attempt, $data['type'], $meta, $data['client_time'] ?? null);
        // Ask the browser for an evidence photo of this alert when the examination keeps them.
        $result['evidence'] = $attempt->exam->camera_evidence
            && in_array($data['type'], AttemptActivityEvent::CAMERA_EVIDENCE, true)
            && CameraSnapshot::storedFor($attempt) < (int) config('examination.exam.camera_evidence_max', 20);

        return response()->json($result + ['status' => $attempt->fresh()->status]);
    }

    /**
     * Evidence photo for a camera alert just reported by this attempt (camera_evidence examinations).
     * Accepted shortly after the alert even if that alert ended the attempt. The image is re-encoded
     * (which also removes metadata) and stored privately with its SHA-256.
     */
    public function snapshot(Request $request, ExamAttempt $attempt, AuditLogger $audit): JsonResponse
    {
        Gate::authorize('take', $attempt);
        abort_unless($attempt->exam->camera_monitoring && $attempt->exam->camera_evidence, 404);
        $data = $request->validate([
            'event_id' => ['required', 'integer'],
            'image' => ['required', 'file', 'mimetypes:image/jpeg', 'max:512', 'dimensions:max_width=1280,max_height=1280'],
        ]);
        $event = AttemptActivityEvent::where('exam_attempt_id', $attempt->id)->whereKey($data['event_id'])
            ->whereIn('type', AttemptActivityEvent::CAMERA_EVIDENCE)->where('created_at', '>=', now()->subMinutes(2))->first();
        if (! $event) {
            return response()->json(['message' => 'No recent camera alert to attach this photo to.'], 422);
        }
        if (CameraSnapshot::storedFor($attempt) >= (int) config('examination.exam.camera_evidence_max', 20)) {
            return response()->json(['message' => 'The evidence photo limit for this attempt was reached.'], 429);
        }

        try {
            $jpeg = ImageProcessor::toJpeg($data['image']->getRealPath(), 960, 80);
        } catch (\RuntimeException) {
            return response()->json(['message' => 'The photo could not be read.'], 422);
        }
        $path = sprintf('camera-evidence/%d/%d/%s.jpg', $attempt->exam_id, $attempt->id, Str::ulid());
        Storage::disk(CameraSnapshot::DISK)->put($path, $jpeg);
        try {
            $snapshot = CameraSnapshot::create([
                'exam_id' => $attempt->exam_id, 'exam_attempt_id' => $attempt->id, 'attempt_activity_event_id' => $event->id,
                'path' => $path, 'sha256' => hash('sha256', $jpeg), 'size' => strlen($jpeg),
            ]);
        } catch (UniqueConstraintViolationException) {
            Storage::disk(CameraSnapshot::DISK)->delete($path);

            return response()->json(['message' => 'This alert already has a photo.'], 409);
        }
        $audit->log('camera.snapshot_saved', $snapshot, [], ['event' => $event->type, 'sha256' => $snapshot->sha256]);

        return response()->json(['ok' => true], 201);
    }

    public function heartbeat(ExamAttempt $attempt): JsonResponse
    {
        Gate::authorize('take', $attempt);
        if ($attempt->isInProgress() && $attempt->deadline_at->isPast()) {
            $this->delivery->submit($attempt, 'timeout');
            $attempt->refresh();
        }
        $this->delivery->touch($attempt);

        return response()->json([
            'status' => $attempt->status,
            'remaining' => $attempt->secondsRemaining(),
            'deadline' => $attempt->deadline_at->toIso8601String(),
            'server_now' => now()->toIso8601String(),
        ]);
    }

    public function submit(ExamAttempt $attempt): JsonResponse
    {
        Gate::authorize('take', $attempt);
        $reason = $attempt->deadline_at->isPast() ? 'timeout' : 'student';
        $this->delivery->submit($attempt, $reason);

        return response()->json(['status' => $attempt->fresh()->status, 'redirect' => route('attempt.finished', $attempt)]);
    }

    public function finished(ExamAttempt $attempt): View|RedirectResponse
    {
        Gate::authorize('take', $attempt);
        if ($attempt->isInProgress()) {
            return redirect()->route('attempt.take', $attempt);
        }
        $attempt->load('exam');
        $items = $attempt->attemptQuestions()->get(['id', 'selected_option_ids', 'answer_text', 'is_marked_for_review']);

        // As scored: an answer still marked for review at submission is not counted (see the instructions).
        $answered = $items->filter->isAnswered();

        return view('student.attempt-finished', [
            'attempt' => $attempt,
            'total' => $items->count(),
            'saved' => $answered->where('is_marked_for_review', false)->count(),
            'review' => $answered->where('is_marked_for_review', true)->count(),
            'unanswered' => $items->count() - $answered->count(),
        ]);
    }
}
