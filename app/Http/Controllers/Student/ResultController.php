<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\ExamAttempt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ResultController extends Controller
{
    public function index(Request $request): View
    {
        $attempts = ExamAttempt::with('exam')->where('user_id', $request->user()->id)
            ->where('status', '!=', 'in_progress')->latest('submitted_at')->get();

        return view('student.results', compact('attempts'));
    }

    public function show(ExamAttempt $attempt): View
    {
        Gate::authorize('viewResult', $attempt);
        $attempt->load(['exam.course', 'user.profile']);

        return view('student.result', ['attempt' => $attempt]);
    }

    public function script(ExamAttempt $attempt): View
    {
        Gate::authorize('viewAnswerScript', $attempt);
        $attempt->load(['exam', 'attemptQuestions.question.options']);

        return view('results.answer-script', ['attempt' => $attempt, 'showKey' => true, 'layout' => 'student']);
    }
}
