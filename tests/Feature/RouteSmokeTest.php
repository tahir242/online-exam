<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Course;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamCenter;
use App\Models\Question;
use App\Models\StudentGroup;
use App\Models\User;
use App\Services\Reports\ReportService;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * Visits every GET page as each role against the demo data set and fails on any server error.
 * Catches broken views, bad queries and missing relations across the whole UI.
 */
class RouteSmokeTest extends TestCase
{
    use RefreshDatabase;

    private const SKIP_PREFIXES = ['livewire', 'storage/', 'reset-password', 'branding/', 'up', 'auth/oidc', 'logout', '_'];

    public function test_every_page_renders_for_every_role(): void
    {
        $this->seed(DemoDataSeeder::class);
        $super = User::factory()->create(['username' => 'root.test']);
        $super->assignRole(User::ROLE_SUPER_ADMIN);
        Announcement::query()->exists() || Announcement::create(['title' => 'Test', 'body' => 'Body', 'audience' => 'all', 'published_at' => now(), 'created_by' => $super->id]);

        $done = Exam::where('code', 'DEMO-DONE')->firstOrFail();
        $studentAttempt = ExamAttempt::where('exam_id', $done->id)->firstOrFail();
        $student = $studentAttempt->user;

        $users = [
            'super-admin' => $super,
            'admin' => User::where('username', 'demo.admin')->first(),
            'coordinator' => User::where('username', 'demo.coordinator')->first(),
            'examiner' => User::where('username', 'demo.examiner')->first(),
            'invigilator' => User::where('username', 'demo.invigilator')->first(),
            'student' => $student,
        ];

        $failures = [];
        $visited = 0;
        foreach ($users as $role => $user) {
            foreach ($this->urls($done, $studentAttempt) as $name => $url) {
                $this->app['auth']->forgetGuards();
                $response = $this->actingAs($user)->get($url);
                $visited++;
                if ($response->getStatusCode() >= 500) {
                    $e = $response->exception;
                    $failures[] = "[{$role}] {$name} {$url} → {$response->getStatusCode()} ".($e ? get_class($e).': '.$e->getMessage().' @ '.basename($e->getFile()).':'.$e->getLine() : '');
                }
            }
        }

        $this->assertGreaterThan(100, $visited);
        $this->assertSame([], $failures, implode("\n", $failures));
    }

    /** @return array<string, string> */
    private function urls(Exam $exam, ExamAttempt $attempt): array
    {
        $params = [
            'announcement' => Announcement::first(), 'center' => ExamCenter::first(), 'course' => Course::first(),
            'exam' => $exam, 'paper' => ($q = Question::first())->paper, 'question' => $q, 'variant' => 'questions',
            'user' => User::where('username', 'demo.examiner')->first(), 'attempt' => $attempt,
            'report' => 'exam-summary',
        ];
        $urls = [];
        /** @var Route $route */
        foreach (Router::getRoutes() as $route) {
            $uri = $route->uri();
            if (! in_array('GET', $route->methods(), true) || $this->skipped($uri)) {
                continue;
            }
            $name = $route->getName() ?? $uri;
            $bind = [];
            foreach ($route->parameterNames() as $p) {
                $value = match (true) {
                    $p === 'group' && str_starts_with($uri, 'admin/settings') => 'general',
                    $p === 'group' => StudentGroup::first(),
                    default => $params[$p] ?? null,
                };
                if ($value === null) {
                    continue 2; // e.g. {transfer}: covered by the import tests
                }
                $bind[$p] = $value;
            }
            $urls[$name] = route($name, $bind, false);
            if ($name === 'reports.show') {
                foreach (ReportService::REPORTS as $key => $r) {
                    $urls['reports.show.'.$key] = route('reports.show', ['report' => $key, 'exam_id' => $exam->id], false);
                }
            }
        }

        return $urls;
    }

    private function skipped(string $uri): bool
    {
        foreach (self::SKIP_PREFIXES as $prefix) {
            if ($uri === $prefix || str_starts_with($uri, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
