<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\AttemptQuestion;
use App\Models\ExamAttempt;
use App\Services\Exam\ExamDeliveryService;
use App\Services\Exam\ExamRuleException;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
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
        $data = $request->validate([
            'type' => ['required', 'string', 'in:tab_hidden,window_blur,fullscreen_exit,reconnected,warning_shown,fullscreen_enter,offline'],
            'client_time' => ['nullable', 'date'],
            'duration' => ['nullable', 'integer', 'min:0'],
        ]);

        $result = $this->delivery->recordActivity($attempt, $data['type'], array_filter(['duration_ms' => $data['duration'] ?? null]), $data['client_time'] ?? null);

        return response()->json($result + ['status' => $attempt->fresh()->status]);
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
