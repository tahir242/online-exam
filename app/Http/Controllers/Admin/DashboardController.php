<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Paper;
use App\Models\User;
use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        // Aggregates are cached briefly so that many open dashboards do not load the database.
        $stats = Cache::remember('dashboard.admin.stats', 60, fn () => [
            'students' => User::role(User::ROLE_STUDENT)->where('is_active', true)->count(),
            'staff' => User::role([User::ROLE_ADMIN, User::ROLE_COORDINATOR, User::ROLE_EXAMINER, User::ROLE_INVIGILATOR])->where('is_active', true)->count(),
            'upcoming' => Exam::upcoming()->count(),
            'questions' => DB::table('questions')->count(),
            'pendingPapers' => Paper::where('status', Paper::STATUS_REVIEW)->count(),
            'toMark' => ExamAttempt::where('result_status', 'evaluating')->count(),
            'toReview' => ExamAttempt::whereIn('result_status', ['under_review', 'verified', 'approved'])->count(),
            'attemptsPerDay' => $this->attemptsPerDay(),
            'resultMix' => ExamAttempt::where('status', '!=', 'in_progress')->where('started_at', '>=', now()->subDays(90))
                ->selectRaw('result_status, COUNT(*) n')->groupBy('result_status')->pluck('n', 'result_status')->all(),
            'failedLogins' => AuditLog::where('event', 'auth.failed')->where('created_at', '>=', now()->subDay())->count(),
        ]);

        $running = Exam::running()->withCount([
            'attempts as writing_count' => fn ($q) => $q->where('status', 'in_progress'),
            'attempts as finished_count' => fn ($q) => $q->where('status', '!=', 'in_progress'),
            'registrations as registered_count' => fn ($q) => $q->where('status', 'approved'),
        ])->orderBy('ends_at')->get();
        $today = Exam::scheduled()->whereBetween('starts_at', [now(), now()->endOfDay()->addHours(24)])->orderBy('starts_at')->take(8)
            ->withCount(['registrations as registered_count' => fn ($q) => $q->where('status', 'approved')])->get();

        return view('admin.dashboard', compact('stats', 'running', 'today'));
    }

    private function attemptsPerDay(): array
    {
        $tz = Format::tz();
        $rows = ExamAttempt::where('started_at', '>=', now()->subDays(29)->startOfDay())->get(['started_at'])
            ->groupBy(fn ($a) => $a->started_at->copy()->setTimezone($tz)->toDateString())->map->count();
        $out = [];
        for ($i = 29; $i >= 0; $i--) {
            $d = now($tz)->subDays($i)->toDateString();
            $out[$d] = $rows[$d] ?? 0;
        }

        return $out;
    }
}
