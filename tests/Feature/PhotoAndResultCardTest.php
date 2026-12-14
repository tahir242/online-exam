<?php

namespace Tests\Feature;

use App\Models\ExamAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsExams;
use Tests\TestCase;

class PhotoAndResultCardTest extends TestCase
{
    use BuildsExams, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Storage::fake('local');
    }

    public function test_photos_are_private_and_re_encoded(): void
    {
        $admin = $this->makeUser(User::ROLE_ADMIN);
        $student = $this->makeUser(User::ROLE_STUDENT);
        $other = $this->makeUser(User::ROLE_STUDENT);

        $this->actingAs($admin)->post(route('admin.users.photo.update', $student), ['photo' => UploadedFile::fake()->image('me.png', 400, 500)])
            ->assertSessionHasNoErrors()->assertRedirect();
        $path = $student->refresh()->avatar_path;
        $this->assertNotNull($path);
        $this->assertStringEndsWith('.jpg', $path);
        $this->assertSame('image/jpeg', getimagesizefromstring(Storage::disk('local')->get($path))['mime']);

        $this->actingAs($student)->get(route('users.photo', $student))->assertOk();
        $this->actingAs($admin)->get(route('users.photo', $student))->assertOk()->assertHeader('Cache-Control', 'max-age=86400, private');
        $this->actingAs($other)->get(route('users.photo', $student))->assertForbidden();

        // Students cannot change photos (they are identity documents).
        $this->actingAs($student)->post(route('admin.users.photo.update', $student), ['photo' => UploadedFile::fake()->image('x.png', 200, 200)])->assertForbidden();
        $this->actingAs($admin)->post(route('admin.users.photo.update', $student), ['photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('photo');
    }

    public function test_result_card_is_shown_only_when_published_and_carries_the_verification_code(): void
    {
        $student = $this->makeUser(User::ROLE_STUDENT);
        $exam = $this->makeExam(['starts_at' => now()->subDays(2), 'passing_marks' => 3]);
        $attempt = ExamAttempt::forceCreate(['exam_id' => $exam->id, 'user_id' => $student->id, 'attempt_no' => 1, 'status' => 'submitted',
            'started_at' => now()->subDays(2), 'deadline_at' => now()->subDays(2)->addHour(), 'submitted_at' => now()->subDays(2), 'score' => 5, 'max_score' => 7, 'percentage' => 71.43,
            'result_status' => 'approved', 'question_count' => 4, 'answered_count' => 4]);

        $this->actingAs($student)->get(route('student.results.show', $attempt))->assertForbidden();

        $attempt->forceFill(['result_status' => 'published', 'published_at' => now(), 'verification_code' => 'ABCD-EFGH-JKMN'])->save();
        $this->actingAs($student)->get(route('student.results.show', $attempt))->assertOk()
            ->assertSee('ABCD-EFGH-JKMN')->assertSee(route('results.verify'), false);

        $this->get(route('results.verify', ['code' => 'abcd efgh jkmn']))->assertOk()->assertSee('Genuine published result');
        $attempt->forceFill(['result_status' => 'withheld'])->save();
        $this->get(route('results.verify', ['code' => 'ABCD-EFGH-JKMN']))->assertOk()->assertDontSee('Genuine published result');
    }
}
