<?php

namespace Tests\Feature;

use App\Models\AttemptActivityEvent;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\User;
use App\Services\Monitoring\MonitoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\BuildsExams;
use Tests\TestCase;

/**
 * Optional on-device camera monitoring. Detection runs in the browser; the server only receives
 * event names, shown to invigilators. Alerts count as activity events; camera on/off/restored never do.
 */
class CameraMonitoringTest extends TestCase
{
    use BuildsExams, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    private function start(Exam $exam): array
    {
        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);
        $this->actingAs($student)->post(route('student.exam.start', $exam), ['confirm_identity' => 1, 'agree' => 1, 'camera_consent' => 1, 'camera_ready' => 1])->assertRedirect();

        return [$student, ExamAttempt::where('user_id', $student->id)->where('exam_id', $exam->id)->firstOrFail()];
    }

    public function test_camera_events_are_refused_when_the_exam_does_not_use_the_camera(): void
    {
        [$student, $attempt] = $this->start($this->makeExam());

        $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_no_face'])->assertStatus(422);
        $this->assertSame(0, AttemptActivityEvent::where('exam_attempt_id', $attempt->id)->where('type', 'like', 'camera%')->count());
    }

    public function test_camera_status_events_never_count_and_alerts_follow_the_activity_policy(): void
    {
        $exam = $this->makeExam(['camera_monitoring' => true, 'camera_detect_objects' => true, 'violation_warning_threshold' => 5, 'max_violations' => 0]);
        [$student, $attempt] = $this->start($exam);

        foreach (['camera_on', 'camera_restored', 'camera_unavailable'] as $type) {
            $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => $type, 'duration' => 6000])
                ->assertOk()->assertJson(['count' => 0, 'warn' => false, 'action' => null, 'status' => 'in_progress']);
        }
        foreach (['camera_no_face', 'camera_multiple_faces'] as $i => $type) {
            $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => $type, 'duration' => 6000])
                ->assertOk()->assertJson(['count' => $i + 1, 'warn' => false, 'action' => null, 'status' => 'in_progress']);
        }
        $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_object', 'label' => 'cell phone', 'score' => 0.8123])->assertOk();

        $attempt->refresh();
        $this->assertSame(3, $attempt->violation_count);
        $this->assertFalse($attempt->flagged);
        $this->assertSame('in_progress', $attempt->status);

        $object = AttemptActivityEvent::where('exam_attempt_id', $attempt->id)->where('type', 'camera_object')->sole();
        $this->assertSame(['label' => 'cell phone', 'score' => 0.81], $object->meta);
        $this->assertSame('Phone seen by camera', $object->label());
    }

    public function test_object_events_need_object_detection_and_a_known_label(): void
    {
        [$student, $attempt] = $this->start($this->makeExam(['camera_monitoring' => true]));
        $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_object', 'label' => 'cell phone'])->assertStatus(422);

        [$student, $attempt] = $this->start($this->makeExam(['camera_monitoring' => true, 'camera_detect_objects' => true]));
        $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_object', 'label' => 'person'])->assertStatus(422);
        $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_object'])->assertStatus(422);
        $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_unavailable', 'reason' => 'hacked'])->assertStatus(422);
    }

    public function test_looking_away_alerts_need_the_setting_and_a_direction(): void
    {
        [$student, $attempt] = $this->start($this->makeExam(['camera_monitoring' => true]));
        $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_looking_away', 'direction' => 'down'])->assertStatus(422);

        $exam = $this->makeExam(['camera_monitoring' => true, 'camera_detect_looking_away' => true, 'violation_warning_threshold' => 1, 'max_violations' => 0]);
        [$student, $attempt] = $this->start($exam);
        $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_looking_away'])->assertStatus(422);
        $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_looking_away', 'direction' => 'behind'])->assertStatus(422);

        // An activity event like the other camera alerts.
        $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_looking_away', 'direction' => 'down'])
            ->assertOk()->assertJson(['count' => 1, 'warn' => true, 'action' => null, 'status' => 'in_progress']);
        $event = AttemptActivityEvent::where('exam_attempt_id', $attempt->id)->where('type', 'camera_looking_away')->sole();
        $this->assertSame(['direction' => 'down'], $event->meta);
        $this->assertSame('Looking away from the screen (down)', $event->label());

        // Invigilators see it as the candidate's camera state.
        Cache::put('attempt.seen.'.$attempt->id, now()->getTimestamp(), 600);
        $monitor = app(MonitoringService::class);
        $monitor->forget($exam);
        $this->assertSame('looking_away', collect($monitor->snapshot($exam)['rows'])->firstWhere('user_id', $student->id)['camera']);
        $this->actingAs($this->makeUser(User::ROLE_ADMIN))->get(route('monitoring.exam', $exam))->assertOk()->assertSee('Camera: looking away');

        // The exam help tells candidates about it.
        $this->actingAs($student)->get(route('attempt.take', $attempt))->assertOk()->assertSee('when you keep looking away from the screen');
    }

    public function test_invigilators_see_the_camera_state_and_alerts(): void
    {
        $exam = $this->makeExam(['camera_monitoring' => true]);
        [$student, $attempt] = $this->start($exam);
        $monitor = app(MonitoringService::class);
        $row = fn () => collect($monitor->snapshot($exam)['rows'])->firstWhere('user_id', $student->id);
        Cache::put('attempt.seen.'.$attempt->id, now()->getTimestamp(), 600); // the candidate is connected

        $this->assertSame('off', $row()['camera'], 'No camera event yet: the camera is shown as off.');

        $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_on'])->assertOk();
        $monitor->forget($exam);
        $this->assertSame('ok', $row()['camera']);

        $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_no_face'])->assertOk();
        $monitor->forget($exam);
        $this->assertSame('no_face', $row()['camera']);
        $this->assertContains('camera_no_face', $monitor->recentEvents($exam)->pluck('type')->all());

        $invigilator = $this->makeUser(User::ROLE_ADMIN);
        $this->actingAs($invigilator)->get(route('monitoring.attempt', $attempt))->assertOk()->assertSee('No face in camera view');
    }

    public function test_exam_form_saves_camera_settings_and_objects_need_the_camera(): void
    {
        $paper = $this->makePaper();
        $admin = $this->makeUser(User::ROLE_ADMIN);
        $form = fn (array $over) => array_merge([
            'title' => 'Camera exam', 'code' => 'CAM-'.uniqid(), 'paper_id' => $paper->id,
            'mode' => 'online', 'starts_at' => now()->addDay()->format('Y-m-d H:i'), 'duration_minutes' => 60, 'timing_mode' => 'fixed_window',
            'max_attempts' => 1, 'negative_marking' => 0, 'floor_score_at_zero' => 0, 'registration_requires_approval' => 0,
            'result_policy' => 'manual', 'allow_answer_review' => 0, 'require_fullscreen' => 0,
            'violation_warning_threshold' => 1, 'max_violations' => 0, 'violation_action' => 'record', 'status' => 'draft',
        ], $over);

        $this->actingAs($admin)->post(route('admin.exams.store'), $form(['code' => 'CAM-1', 'camera_monitoring' => 1, 'camera_detect_objects' => 1, 'camera_detect_looking_away' => 1]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('exams', ['code' => 'CAM-1', 'camera_monitoring' => true, 'camera_detect_objects' => true, 'camera_detect_looking_away' => true]);

        $this->actingAs($admin)->post(route('admin.exams.store'), $form(['code' => 'CAM-2', 'camera_monitoring' => 0, 'camera_detect_objects' => 1, 'camera_detect_looking_away' => 1]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('exams', ['code' => 'CAM-2', 'camera_monitoring' => false, 'camera_detect_objects' => false, 'camera_detect_looking_away' => false]);

        $this->actingAs($admin)->post(route('admin.exams.store'), $form(['code' => 'CAM-3', 'camera_monitoring' => 'yes please']))->assertSessionHasErrors('camera_monitoring');

        // An option left out of the request is turned off, like an unticked box.
        $exam = Exam::where('code', 'CAM-1')->sole();
        $this->actingAs($admin)->put(route('admin.exams.update', $exam), $form(['code' => 'CAM-1', 'paper_id' => $exam->paper_id, 'camera_monitoring' => 1, 'camera_detect_objects' => 1]))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('exams', ['code' => 'CAM-1', 'camera_detect_objects' => true, 'camera_detect_looking_away' => false]);
    }

    public function test_candidates_are_told_about_the_camera_before_starting(): void
    {
        $exam = $this->makeExam(['camera_monitoring' => true]);
        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);

        $this->actingAs($student)->get(route('student.exam.show', $exam))->assertOk()
            ->assertSee('Camera test')->assertSee('Test my camera')->assertSee('This examination uses your camera');
    }

    public function test_camera_events_are_capped_per_attempt(): void
    {
        [$student, $attempt] = $this->start($this->makeExam(['camera_monitoring' => true]));

        for ($i = 0; $i < 30; $i++) {
            $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_on'])->assertOk();
        }
        $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_no_face'])->assertStatus(429);
        // Other activity is not affected by the camera cap.
        $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'reconnected'])->assertOk();
    }

    public function test_camera_state_is_hidden_when_the_candidate_has_no_signal(): void
    {
        $exam = $this->makeExam(['camera_monitoring' => true]);
        [$student, $attempt] = $this->start($exam);
        $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_on'])->assertOk();
        Cache::forget('attempt.seen.'.$attempt->id);

        $row = collect(app(MonitoringService::class)->snapshot($exam)['rows'])->firstWhere('user_id', $student->id);
        $this->assertSame('idle', $row['state']);
        $this->assertNull($row['camera']);
    }
}
