<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamRegistration;
use App\Services\Exam\ExamDeliveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, ExamDeliveryService $delivery): View
    {
        $user = $request->user();
        $delivery->finalizeExpiredFor($user);
        $registrations = ExamRegistration::with(['exam.paper', 'exam.course', 'center', 'room'])
            ->where('user_id', $user->id)->where('status', '!=', 'cancelled')
            ->whereHas('exam', fn ($q) => $q->where('status', 'scheduled')->where('ends_at', '>', now()))
            ->get()->sortBy(fn ($r) => $r->exam->starts_at);

        $attempts = ExamAttempt::with('exam')->where('user_id', $user->id)->latest('started_at')->get();
        $cards = $registrations->map(function ($reg) use ($delivery, $user, $attempts) {
            $check = $delivery->eligibility($user, $reg->exam);
            $finished = $attempts->where('exam_id', $reg->exam_id)->filter->isFinished()->isNotEmpty();

            return ['registration' => $reg, 'exam' => $reg->exam, 'check' => $check, 'finished' => $finished];
        });

        return view('student.dashboard', [
            'cards' => $cards,
            'history' => $attempts->filter->isFinished()->take(5),
            'published' => $attempts->where('result_status', 'published')->count(),
            'announcements' => Announcement::visibleTo($user)->latest('published_at')->take(5)->get(),
        ]);
    }

    public function exams(Request $request, ExamDeliveryService $delivery): View
    {
        $user = $request->user();
        $delivery->finalizeExpiredFor($user);
        $registrations = ExamRegistration::with(['exam.course', 'center'])
            ->where('user_id', $user->id)->get()->sortByDesc(fn ($r) => $r->exam?->starts_at);
        $attempts = ExamAttempt::where('user_id', $user->id)->get()->groupBy('exam_id');

        return view('student.exams', compact('registrations', 'attempts'));
    }

    /** Lightweight status poll used by the dashboard to refresh when an exam opens. */
    public function status(Request $request, Exam $exam): JsonResponse
    {
        abort_unless(ExamRegistration::where('exam_id', $exam->id)->where('user_id', $request->user()->id)->exists(), 404);
        $state = Cache::remember("exam.state.{$exam->id}", 10, fn () => $exam->state());

        return response()->json(['state' => $state, 'starts_in' => max(0, (int) now()->diffInSeconds($exam->starts_at, false))]);
    }
}
