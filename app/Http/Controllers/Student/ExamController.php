<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Services\Exam\ExamDeliveryService;
use App\Services\Exam\ExamRuleException;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExamController extends Controller
{
    /** Instructions, identity confirmation and agreement before starting. */
    public function show(Request $request, Exam $exam, ExamDeliveryService $delivery, SettingsService $settings): View
    {
        $user = $request->user();
        $registration = $delivery->registrationFor($user, $exam);
        abort_unless($registration, 404);
        $delivery->finalizeExpiredFor($user);
        $exam->load(['paper', 'course']);

        return view('student.exam-instructions', [
            'exam' => $exam,
            'registration' => $registration,
            'check' => $delivery->eligibility($user, $exam),
            'defaultInstructions' => $settings->get('exam.default_instructions'),
            'questionCount' => $exam->paper?->questions_per_candidate ?: $exam->paper?->questions()->count(),
        ]);
    }

    public function start(Request $request, Exam $exam, ExamDeliveryService $delivery): RedirectResponse
    {
        $request->validate([
            'confirm_identity' => ['accepted'],
            'agree' => ['accepted'],
            // Camera-monitored examinations: consent to the notice, and the camera test has seen the candidate.
            'camera_consent' => [$exam->camera_monitoring ? 'accepted' : 'nullable'],
            'camera_ready' => [$exam->cameraRequired() ? 'accepted' : 'nullable'],
        ], [
            'confirm_identity.accepted' => 'Please confirm that the details shown are yours.',
            'agree.accepted' => 'Please confirm that you have read the instructions.',
            'camera_consent.accepted' => 'Please agree to camera monitoring to sit this examination.',
            'camera_ready.accepted' => 'This examination needs a working camera. Run the camera test first.',
        ]);

        try {
            $attempt = $delivery->start($request->user(), $exam, $request->ip(), $request->userAgent());
            if ($exam->camera_monitoring) {
                $delivery->logEvent($attempt, 'consented_camera', ['evidence' => (bool) $exam->camera_evidence]);
            }
        } catch (ExamRuleException $e) {
            return redirect()->route('student.exam.show', $exam)->with('error', $e->getMessage());
        }

        return redirect()->route('attempt.take', $attempt);
    }
}
