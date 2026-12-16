<?php

namespace Tests\Feature;

use App\Models\AttemptActivityEvent;
use App\Models\AuditLog;
use App\Models\CameraSnapshot;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamIncident;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsExams;
use Tests\TestCase;

/**
 * Camera evidence photos and the optional camera policy (alerts counted as violations, automatic
 * submission after a number of camera alerts).
 */
class CameraEvidenceTest extends TestCase
{
    use BuildsExams, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Storage::fake(CameraSnapshot::DISK);
    }

    private function start(Exam $exam): array
    {
        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);
        $this->actingAs($student)->post(route('student.exam.start', $exam), ['confirm_identity' => 1, 'agree' => 1, 'camera_consent' => 1, 'camera_ready' => 1])->assertRedirect();

        return [$student, ExamAttempt::where('user_id', $student->id)->where('exam_id', $exam->id)->firstOrFail()];
    }

    private function evidenceExam(array $over = []): Exam
    {
        return $this->makeExam(['camera_monitoring' => true, 'camera_detect_objects' => true, 'camera_evidence' => true] + $over);
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('alert.jpg', 640, 480);
    }

    /** Report an alert and upload its photo; returns the stored snapshot. */
    private function alertWithPhoto(User $student, ExamAttempt $attempt, string $type = 'camera_object', array $meta = ['label' => 'cell phone', 'score' => 0.7]): CameraSnapshot
    {
        $r = $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => $type] + $meta)->assertOk()->assertJson(['evidence' => true]);
        $this->actingAs($student)->post(route('attempt.snapshot', $attempt), ['event_id' => $r->json('event_id'), 'image' => $this->photo()], ['Accept' => 'application/json'])->assertCreated();

        return CameraSnapshot::where('attempt_activity_event_id', $r->json('event_id'))->sole();
    }

    public function test_camera_alerts_are_activity_events_under_the_exam_policy(): void
    {
        $exam = $this->makeExam(['camera_monitoring' => true, 'violation_warning_threshold' => 1, 'max_violations' => 3, 'violation_action' => 'auto_submit']);
        [$student, $attempt] = $this->start($exam);

        $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_on'])->assertJson(['warn' => false]);
        $first = $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_no_face'])
            ->assertOk()->assertJson(['warn' => true, 'count' => 1, 'max' => 3, 'kind' => 'camera']);
        $this->assertSame('The camera cannot see your face. This is recorded as an activity event, and the invigilator can see it.', $first->json('message'));
        $this->assertSame(1, $attempt->fresh()->violation_count);

        // Camera alerts and browser events share one count.
        $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'tab_hidden'])->assertJson(['count' => 2, 'kind' => 'activity']);
        $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_multiple_faces'])->assertJson(['action' => 'submitted']);
        $attempt->refresh();
        $this->assertSame('auto_submitted', $attempt->status);
        $this->assertSame('violations', $attempt->submit_reason);

        // Further alerts after submission change nothing.
        $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_no_face'])->assertJson(['action' => null, 'warn' => false]);
        $this->assertSame(3, $attempt->fresh()->violation_count);
    }

    public function test_camera_monitoring_needs_the_camera_test_before_starting(): void
    {
        $student = $this->makeUser(User::ROLE_STUDENT);
        $exam = $this->makeExam(['camera_monitoring' => true]);
        $this->register($student, $exam);
        $this->assertTrue($exam->cameraRequired());

        $this->actingAs($student)->get(route('student.exam.show', $exam))->assertOk()->assertSee('A working camera is needed');
        $this->actingAs($student)->post(route('student.exam.start', $exam), ['confirm_identity' => 1, 'agree' => 1, 'camera_consent' => 1])
            ->assertSessionHasErrors('camera_ready');
        $this->assertSame(0, ExamAttempt::where('exam_id', $exam->id)->count());
        $this->actingAs($student)->post(route('student.exam.start', $exam), ['confirm_identity' => 1, 'agree' => 1, 'camera_consent' => 1, 'camera_ready' => 1])
            ->assertRedirect();

        // Without camera monitoring nothing changes.
        $plain = $this->makeExam();
        $this->register($student, $plain);
        $this->assertFalse($plain->cameraRequired());
        $this->actingAs($student)->get(route('student.exam.show', $plain))->assertDontSee('Camera test');
        $this->actingAs($student)->post(route('student.exam.start', $plain), ['confirm_identity' => 1, 'agree' => 1])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_candidates_agree_to_camera_monitoring_before_starting(): void
    {
        $student = $this->makeUser(User::ROLE_STUDENT);
        $plain = $this->makeExam(['camera_monitoring' => true]);
        $this->register($student, $plain);
        $this->actingAs($student)->get(route('student.exam.show', $plain))->assertOk()
            ->assertSee('No video is recorded, sent or stored.')->assertSee('No photos are taken or saved.')
            ->assertSee('I agree to camera monitoring for this examination');

        $this->actingAs($student)->post(route('student.exam.start', $plain), ['confirm_identity' => 1, 'agree' => 1, 'camera_ready' => 1])
            ->assertSessionHasErrors('camera_consent');
        $this->assertSame(0, ExamAttempt::where('exam_id', $plain->id)->count());

        $this->actingAs($student)->post(route('student.exam.start', $plain), ['confirm_identity' => 1, 'agree' => 1, 'camera_consent' => 1, 'camera_ready' => 1])->assertRedirect();
        $attempt = ExamAttempt::where('exam_id', $plain->id)->sole();
        $consent = AttemptActivityEvent::where('exam_attempt_id', $attempt->id)->where('type', 'consented_camera')->sole();
        $this->assertSame('Agreed to camera monitoring', $consent->label());
        $this->assertSame(0, $attempt->fresh()->violation_count);

        // With evidence photos the notice says so, with who sees them and when they are deleted.
        $evidence = $this->evidenceExam();
        $this->register($student, $evidence);
        $this->actingAs($student)->get(route('student.exam.show', $evidence))->assertOk()
            ->assertSee('one still photo is saved as evidence', false)->assertDontSee('No photos are taken or saved.')
            ->assertSee(config('examination.exam.camera_evidence_days').' days after the examination');

        // Examinations without the camera ask nothing.
        $none = $this->makeExam();
        $this->register($student, $none);
        $this->actingAs($student)->get(route('student.exam.show', $none))->assertOk()->assertDontSee('camera monitoring');
    }

    public function test_camera_off_is_never_counted_or_submitted(): void
    {
        $exam = $this->makeExam(['camera_monitoring' => true, 'max_violations' => 1, 'violation_action' => 'auto_submit']);
        [$student, $attempt] = $this->start($exam);

        foreach (['denied', 'no_camera', 'ended'] as $reason) {
            $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_unavailable', 'reason' => $reason])
                ->assertOk()->assertJson(['warn' => false, 'action' => null, 'status' => 'in_progress']);
        }
        $this->assertSame(0, $attempt->fresh()->violation_count);
        $this->actingAs($student)->get(route('attempt.take', $attempt))->assertOk()->assertSee('Turn your camera on to continue');
    }

    public function test_an_evidence_photo_is_stored_privately_with_its_hash(): void
    {
        [$student, $attempt] = $this->start($this->evidenceExam());
        $snapshot = $this->alertWithPhoto($student, $attempt);

        Storage::disk(CameraSnapshot::DISK)->assertExists($snapshot->path);
        $this->assertStringStartsWith("camera-evidence/{$attempt->exam_id}/{$attempt->id}/", $snapshot->path);
        $this->assertSame(hash('sha256', Storage::disk(CameraSnapshot::DISK)->get($snapshot->path)), $snapshot->sha256);
        $this->assertSame('pending', $snapshot->review);
        $this->assertTrue(AuditLog::where('event', 'camera.snapshot_saved')->exists());

        // One photo per alert.
        $this->actingAs($student)->post(route('attempt.snapshot', $attempt), ['event_id' => $snapshot->attempt_activity_event_id, 'image' => $this->photo()], ['Accept' => 'application/json'])->assertStatus(409);
    }

    public function test_photos_are_refused_without_a_matching_recent_alert(): void
    {
        [$student, $attempt] = $this->start($this->evidenceExam());
        $on = $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_on'])->assertJson(['evidence' => false]);
        $post = fn (array $data, ?User $as = null) => $this->actingAs($as ?? $student)->post(route('attempt.snapshot', $attempt), $data, ['Accept' => 'application/json']);

        $post(['event_id' => $on->json('event_id'), 'image' => $this->photo()])->assertStatus(422); // not an alert
        $post(['event_id' => 999999, 'image' => $this->photo()])->assertStatus(422);

        $alert = $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_no_face'])->json('event_id');
        $post(['event_id' => $alert, 'image' => UploadedFile::fake()->create('x.jpg', 10, 'text/plain')])->assertStatus(422);
        $post(['event_id' => $alert, 'image' => UploadedFile::fake()->image('big.jpg', 3000, 2000)])->assertStatus(422);
        $post(['event_id' => $alert, 'image' => $this->photo()], $this->makeUser(User::ROLE_STUDENT))->assertForbidden();

        AttemptActivityEvent::whereKey($alert)->update(['created_at' => now()->subMinutes(5)]);
        $post(['event_id' => $alert, 'image' => $this->photo()])->assertStatus(422); // too late
        $this->assertSame(0, CameraSnapshot::count());

        // Examinations without evidence photos accept none.
        [$other, $plain] = $this->start($this->makeExam(['camera_monitoring' => true]));
        $id = $this->actingAs($other)->postJson(route('attempt.event', $plain), ['type' => 'camera_no_face'])->json('event_id');
        $this->actingAs($other)->post(route('attempt.snapshot', $plain), ['event_id' => $id, 'image' => $this->photo()], ['Accept' => 'application/json'])->assertNotFound();
    }

    public function test_the_photo_of_the_alert_that_ended_the_attempt_is_still_accepted(): void
    {
        [$student, $attempt] = $this->start($this->evidenceExam(['max_violations' => 1, 'violation_action' => 'auto_submit']));
        $snapshot = $this->alertWithPhoto($student, $attempt);

        $this->assertSame('auto_submitted', $attempt->fresh()->status);
        Storage::disk(CameraSnapshot::DISK)->assertExists($snapshot->path);
        $this->actingAs($student)->get(route('attempt.finished', $attempt))->assertOk()->assertDontSee('limit reached')->assertDontSee('camera alert');
    }

    public function test_only_staff_monitoring_the_exam_can_view_photos_and_each_view_is_logged(): void
    {
        $exam = $this->evidenceExam();
        [$student, $attempt] = $this->start($exam);
        $snapshot = $this->alertWithPhoto($student, $attempt);
        $assigned = $this->makeUser(User::ROLE_INVIGILATOR);
        $exam->staff()->attach($assigned->id, ['role' => 'invigilator']);

        $this->actingAs($assigned)->get(route('monitoring.snapshot', $snapshot))->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame(1, AuditLog::where('event', 'camera.snapshot_viewed')->where('user_id', $assigned->id)->count());

        $this->actingAs($this->makeUser(User::ROLE_INVIGILATOR))->get(route('monitoring.snapshot', $snapshot))->assertForbidden();
        $this->actingAs($student)->get(route('monitoring.snapshot', $snapshot))->assertForbidden();

        $this->actingAs($assigned)->get(route('monitoring.attempt', $attempt))->assertOk()->assertSee('Camera evidence')->assertSee('Phone seen by camera');
    }

    public function test_thumbnails_are_small_staff_only_and_logged_once_an_hour(): void
    {
        $exam = $this->evidenceExam();
        [$student, $attempt] = $this->start($exam);
        $snapshot = $this->alertWithPhoto($student, $attempt);
        $assigned = $this->makeUser(User::ROLE_INVIGILATOR);
        $exam->staff()->attach($assigned->id, ['role' => 'invigilator']);

        $thumb = $this->actingAs($assigned)->get(route('monitoring.snapshot.thumbnail', $snapshot))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame(320, getimagesizefromstring($thumb->getContent())[0]);
        $this->actingAs($assigned)->get(route('monitoring.snapshot.thumbnail', $snapshot))->assertOk();
        $this->assertSame(1, AuditLog::where('event', 'camera.snapshot_previewed')->where('user_id', $assigned->id)->count());
        $this->assertSame(0, AuditLog::where('event', 'camera.snapshot_viewed')->count());

        $this->actingAs($this->makeUser(User::ROLE_INVIGILATOR))->get(route('monitoring.snapshot.thumbnail', $snapshot))->assertForbidden();
        $this->actingAs($student)->get(route('monitoring.snapshot.thumbnail', $snapshot))->assertForbidden();

        // The candidate page shows the record in tabs, with thumbnails.
        $this->actingAs($assigned)->get(route('monitoring.attempt', $attempt))->assertOk()
            ->assertSee('role="tablist"', false)->assertSee('Camera evidence')->assertSee('Incidents')->assertSee('Timeline')->assertSee('thumbnail');
    }

    public function test_dismissing_deletes_the_photo_and_confirming_records_an_incident(): void
    {
        $exam = $this->evidenceExam();
        [$student, $attempt] = $this->start($exam);
        $wrong = $this->alertWithPhoto($student, $attempt);
        $real = $this->alertWithPhoto($student, $attempt, 'camera_multiple_faces', []);
        $admin = $this->makeUser(User::ROLE_ADMIN);

        // The live monitor points to the candidate with photos to review; the candidate page lists them without loading images.
        $this->actingAs($admin)->get(route('monitoring.exam', $exam))->assertOk()->assertSee('2 to review')->assertSee('camera photos to review');
        $this->actingAs($admin)->get(route('monitoring.attempt', $attempt))->assertOk()->assertSee('2<span class="sr-only"> to review</span>', false)
            ->assertDontSee('<img src="'.route('monitoring.snapshot', $wrong), false);

        // From the viewer, a decision returns to the review list and opens the next photo.
        $this->actingAs($admin)->post(route('monitoring.snapshot.review', $wrong), ['decision' => 'dismiss', 'continue' => 1])
            ->assertRedirect(route('monitoring.attempt', $attempt).'?review=1#camera-evidence');
        $wrong->refresh();
        $this->assertSame('dismissed', $wrong->review);
        $this->assertNull($wrong->path);
        $this->assertCount(1, Storage::disk(CameraSnapshot::DISK)->allFiles('camera-evidence'));

        $this->actingAs($admin)->post(route('monitoring.snapshot.review', $real), ['decision' => 'confirm', 'severity' => 'high', 'note' => 'Second person beside the candidate'])->assertRedirect();
        $real->refresh();
        $this->assertSame('confirmed', $real->review);
        $incident = ExamIncident::findOrFail($real->exam_incident_id);
        $this->assertSame($student->id, $incident->student_id);
        $this->assertSame('high', $incident->severity);
        $this->assertStringContainsString('more than one face in view', $incident->description);

        // Reviewed once only.
        $this->actingAs($admin)->post(route('monitoring.snapshot.review', $real), ['decision' => 'dismiss'])->assertSessionHas('error');
        $this->assertNotNull($real->fresh()->path);

        // Candidates are never shown the photos or violation details after submitting.
        $this->actingAs($student)->post(route('attempt.submit', $attempt))->assertOk();
        $this->actingAs($student)->get(route('attempt.finished', $attempt))->assertOk()
            ->assertDontSee('camera-evidence')->assertDontSee(route('monitoring.snapshot', $real))->assertDontSee('incident');
        $this->actingAs($student)->get(route('student.exams'))->assertOk()->assertDontSee('evidence');
    }

    public function test_looking_away_takes_a_photo_and_counts_as_an_event(): void
    {
        $exam = $this->evidenceExam(['camera_detect_looking_away' => true, 'max_violations' => 2, 'violation_action' => 'auto_submit']);
        [$student, $attempt] = $this->start($exam);

        $first = $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_looking_away', 'direction' => 'sideways'])
            ->assertOk()->assertJson(['evidence' => true, 'warn' => true, 'count' => 1, 'max' => 2, 'kind' => 'camera']);
        $this->assertStringStartsWith('You have been looking away from the screen', $first->json('message'));
        $this->assertStringContainsString('keyboard', $first->json('tip'));
        $this->actingAs($student)->post(route('attempt.snapshot', $attempt), ['event_id' => $first->json('event_id'), 'image' => $this->photo()], ['Accept' => 'application/json'])->assertCreated();

        $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_looking_away', 'direction' => 'down'])->assertJson(['action' => 'submitted']);
        $this->assertSame('violations', $attempt->fresh()->submit_reason);
    }

    public function test_dismissed_photos_do_not_count_toward_the_photo_cap(): void
    {
        config(['examination.exam.camera_evidence_max' => 1]);
        $exam = $this->evidenceExam();
        [$student, $attempt] = $this->start($exam);
        $first = $this->alertWithPhoto($student, $attempt);

        // Cap reached: the next alert asks for no photo.
        $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_multiple_faces'])->assertJson(['evidence' => false]);

        // Once the stored photo is dismissed (and deleted), photos are accepted again.
        $this->actingAs($this->makeUser(User::ROLE_ADMIN))->post(route('monitoring.snapshot.review', $first), ['decision' => 'dismiss']);
        $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'camera_no_face'])->assertJson(['evidence' => true]);
    }

    public function test_candidates_cannot_review_photos(): void
    {
        $exam = $this->evidenceExam();
        [$student, $attempt] = $this->start($exam);
        $snapshot = $this->alertWithPhoto($student, $attempt);
        $this->actingAs($student)->post(route('monitoring.snapshot.review', $snapshot), ['decision' => 'dismiss'])->assertForbidden();
        $this->assertSame('pending', $snapshot->fresh()->review);
    }

    public function test_photos_are_deleted_after_the_retention_period_unless_confirmed(): void
    {
        config(['examination.exam.camera_evidence_days' => 30]);
        $exam = $this->evidenceExam();
        [$student, $attempt] = $this->start($exam);
        $pending = $this->alertWithPhoto($student, $attempt);
        $confirmed = $this->alertWithPhoto($student, $attempt, 'camera_no_face', []);
        $this->actingAs($this->makeUser(User::ROLE_ADMIN))->post(route('monitoring.snapshot.review', $confirmed), ['decision' => 'confirm']);
        Storage::disk(CameraSnapshot::DISK)->put('camera-evidence/999/999/orphan.jpg', 'x');

        $this->artisan('exams:prune-camera-evidence')->assertSuccessful();
        $this->assertNotNull($pending->fresh()->path, 'Within the retention period nothing is deleted.');
        Storage::disk(CameraSnapshot::DISK)->assertMissing('camera-evidence/999/999/orphan.jpg');

        $exam->forceFill(['ends_at' => now()->subDays(31)])->save();
        $this->artisan('exams:prune-camera-evidence')->assertSuccessful();
        $this->assertNull($pending->fresh()->path);
        $this->assertNotNull($pending->fresh()->deleted_image_at);
        $this->assertNotNull($confirmed->fresh()->path, 'Evidence confirmed into an incident is kept with it.');
    }

    public function test_settings_save_and_require_the_camera(): void
    {
        $paper = $this->makePaper();
        $admin = $this->makeUser(User::ROLE_ADMIN);
        $form = fn (array $over) => array_merge([
            'title' => 'Camera exam', 'paper_id' => $paper->id,
            'mode' => 'online', 'starts_at' => now()->addDay()->format('Y-m-d H:i'), 'duration_minutes' => 60, 'timing_mode' => 'fixed_window',
            'max_attempts' => 1, 'negative_marking' => 0, 'floor_score_at_zero' => 0, 'registration_requires_approval' => 0,
            'result_policy' => 'manual', 'allow_answer_review' => 0, 'require_fullscreen' => 0,
            'violation_warning_threshold' => 1, 'max_violations' => 0, 'violation_action' => 'record', 'status' => 'draft',
        ], $over);

        $this->actingAs($admin)->post(route('admin.exams.store'), $form(['code' => 'EV-1', 'camera_monitoring' => 1, 'camera_evidence' => 1]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('exams', ['code' => 'EV-1', 'camera_evidence' => true]);

        $this->actingAs($admin)->post(route('admin.exams.store'), $form(['code' => 'EV-2', 'camera_monitoring' => 0, 'camera_evidence' => 1]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('exams', ['code' => 'EV-2', 'camera_evidence' => false]);
    }

    public function test_the_start_page_shows_only_the_camera_test_and_the_exam_help_explains_photos_and_consequences(): void
    {
        $exam = $this->evidenceExam(['max_violations' => 3, 'violation_action' => 'auto_submit']);
        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);

        $this->actingAs($student)->get(route('student.exam.show', $exam))->assertOk()
            ->assertSee('Camera test')->assertSee('Test my camera')
            ->assertSee('This examination uses your camera');

        [$candidate, $attempt] = $this->start($exam);
        $this->actingAs($candidate)->get(route('attempt.take', $attempt))->assertOk()
            ->assertSee('one still photo is saved as evidence at each camera alert')
            ->assertSee('Each camera alert is recorded as an activity event')
            ->assertSee('After 3 times, your examination is', false);
    }
}
