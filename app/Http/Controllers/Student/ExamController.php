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
            // Set by the camera test once it has seen the candidate (examinations that require the camera).
            'camera_ready' => [$exam->cameraRequired() ? 'accepted' : 'nullable'],
        ], [
            'confirm_identity.accepted' => 'Please confirm that the details shown are yours.',
            'agree.accepted' => 'Please confirm that you have read the instructions.',
            'camera_ready.accepted' => 'This examination needs a working camera. Run the camera test first.',
        ]);

        try {
            $attempt = $delivery->start($request->user(), $exam, $request->ip(), $request->userAgent());
        } catch (ExamRuleException $e) {
            return redirect()->route('student.exam.show', $exam)->with('error', $e->getMessage());
        }

        return redirect()->route('attempt.take', $attempt);
    }
}
