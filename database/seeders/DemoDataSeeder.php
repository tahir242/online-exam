<?php

namespace Database\Seeders;

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Exam;
use App\Models\ExamCenter;
use App\Models\Paper;
use App\Models\StudentEnrollment;
use App\Models\StudentGroup;
use App\Models\User;
use App\Services\Exam\ExamDeliveryService;
use App\Services\Exam\RegistrationService;
use App\Services\Exam\ResultService;
use App\Services\Papers\PaperService;
use App\Services\Papers\QuestionService;
use App\Services\UserService;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Demonstration data for LOCAL development and testing only. Refuses to run in production.
 *
 *   php artisan db:seed --class=DemoDataSeeder
 *
 * Accounts use the password in DEMO_PASSWORD (default "Demo-pass-2026"):
 *   demo.admin, demo.coordinator, demo.examiner, demo.invigilator, student01 … student40
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DemoDataSeeder must not run in production.');
        }
        $this->call(RolesAndPermissionsSeeder::class);
        $password = env('DEMO_PASSWORD', 'Demo-pass-2026');
        $users = app(UserService::class);

        // ---- Academic structure
        $session = AcademicSession::firstOrCreate(['name' => now()->year.'–'.substr((string) (now()->year + 1), 2)],
            ['code' => 'AY'.now()->format('y'), 'starts_on' => now()->startOfYear(), 'ends_on' => now()->endOfYear(), 'status' => 'active', 'is_current' => true]);
        $program = Course::firstOrCreate(['code' => 'BSC-HS'], ['name' => 'BSc Health Sciences', 'course_type' => 'program', 'is_active' => true]);
        $course = Course::firstOrCreate(['code' => 'HS-101'], ['name' => 'Foundations of Human Physiology', 'course_type' => 'course', 'parent_id' => $program->id, 'is_active' => true]);
        Course::firstOrCreate(['code' => 'MATH-110'], ['name' => 'Statistics for Health Sciences', 'course_type' => 'course', 'parent_id' => $program->id, 'is_active' => true]);
        $groupA = StudentGroup::firstOrCreate(['name' => 'Section A', 'course_id' => $course->id, 'academic_session_id' => $session->id], ['capacity' => 25, 'is_active' => true]);
        $groupB = StudentGroup::firstOrCreate(['name' => 'Section B', 'course_id' => $course->id, 'academic_session_id' => $session->id], ['capacity' => 25, 'is_active' => true]);

        // ---- Venues
        $center = ExamCenter::firstOrCreate(['code' => 'MAIN'], ['name' => 'Main Campus Examination Hall', 'address' => '1 University Road', 'city' => 'Example City',
            'contact_name' => 'Examination Office', 'contact_phone' => '+00 000 0000000', 'contact_email' => 'exams@example.test', 'is_active' => true]);
        $center->rooms()->firstOrCreate(['name' => 'Computer Lab 1'], ['code' => 'LAB1', 'capacity' => 30, 'computer_seats' => 30]);
        $center->rooms()->firstOrCreate(['name' => 'Computer Lab 2'], ['code' => 'LAB2', 'capacity' => 20, 'computer_seats' => 20]);
        $north = ExamCenter::firstOrCreate(['code' => 'NORTH'], ['name' => 'North Campus Testing Centre', 'city' => 'Example City', 'is_active' => true]);
        $north->rooms()->firstOrCreate(['name' => 'Room 12'], ['capacity' => 40, 'computer_seats' => 24]);

        // ---- Staff and students
        $staff = [];
        foreach (['admin' => 'Demo Administrator', 'coordinator' => 'Demo Coordinator', 'examiner' => 'Demo Examiner', 'invigilator' => 'Demo Invigilator'] as $role => $name) {
            $staff[$role] = User::where('username', 'demo.'.$role)->first()
                ?? $users->create(['name' => $name, 'username' => 'demo.'.$role, 'email' => 'demo.'.$role.'@example.test', 'password' => $password, 'is_active' => true], $role);
        }
        $admin = $staff['admin'];
        $center->staff()->syncWithoutDetaching([$staff['invigilator']->id => ['role' => 'invigilator']]);
        for ($i = 1; $i <= 40; $i++) {
            $u = sprintf('student%02d', $i);
            $student = User::where('username', $u)->first() ?? $users->create(
                ['name' => fake()->name(), 'username' => $u, 'email' => $u.'@example.test', 'password' => $password, 'is_active' => true],
                User::ROLE_STUDENT, $admin, false, sprintf('REG-%s-%03d', now()->format('y'), $i));
            StudentEnrollment::firstOrCreate(['user_id' => $student->id, 'course_id' => $course->id, 'academic_session_id' => $session->id], [
                'student_group_id' => $i <= 20 ? $groupA->id : $groupB->id, 'status' => 'active', 'enrolled_on' => $session->starts_on, 'created_by' => $admin->id,
            ]);
        }

        // ---- Papers: questions belong to the paper
        $papers = app(PaperService::class);
        $questions = app(QuestionService::class);
        $paper = Paper::where('code', 'HS101-MID')->first();
        if (! $paper) {
            $paper = $papers->create(['title' => 'Human Physiology – Mid-term', 'code' => 'HS101-MID', 'course_id' => $course->id, 'duration_minutes' => 30,
                'total_marks' => 14, 'shuffle_questions' => true, 'shuffle_options' => true,
                'instructions' => '<p>Answer <strong>all</strong> questions. Each wrong multiple-choice answer loses 0.25 marks.</p>'], $admin);
            $mcq = $papers->saveSection($paper, null, ['title' => 'Section A – Multiple choice', 'instructions' => 'Choose the best answer.'], $admin);
            $written = $papers->saveSection($paper, null, ['title' => 'Section B – Written answers', 'instructions' => 'Answer in complete sentences.'], $admin);
            $bank = [
                ['Which organ produces insulin?', ['Liver', 'Pancreas', 'Kidney', 'Spleen'], [1]],
                ['What is the normal resting adult heart rate range (beats per minute)?', ['20–40', '60–100', '120–160', '180–220'], [1]],
                ['Which blood cells carry oxygen?', ['Red blood cells', 'White blood cells', 'Platelets', 'Plasma cells'], [0]],
                ['Select <strong>all</strong> organs that are part of the digestive system.', ['Stomach', 'Lungs', 'Small intestine', 'Kidney'], [0, 2]],
                ['Body mass index is \\( \\text{BMI} = \\frac{m}{h^2} \\). A person of 80 kg and 2 m has a BMI of:', ['10', '20', '40', '160'], [1]],
                ['Which gas is the main product of cellular respiration that is exhaled?', ['Oxygen', 'Nitrogen', 'Carbon dioxide', 'Helium'], [2]],
                ['The functional unit of the kidney is the:', ['Neuron', 'Nephron', 'Alveolus', 'Sarcomere'], [1]],
                ['Which part of the brain controls balance and coordination?', ['Cerebrum', 'Cerebellum', 'Medulla', 'Hypothalamus'], [1]],
            ];
            foreach ($bank as [$body, $opts, $correct]) {
                $questions->save($paper, null, ['type' => count($correct) > 1 ? 'mcq_multiple' : 'mcq_single', 'body' => '<p>'.$body.'</p>', 'marks' => 1,
                    'negative_marks' => 0.25, 'paper_section_id' => $mcq->id, 'allow_partial_marks' => count($correct) > 1],
                    array_map(fn ($o, $k) => ['body' => $o, 'is_correct' => in_array($k, $correct, true)], $opts, array_keys($opts)), $admin);
            }
            $questions->save($paper, null, ['type' => 'short', 'paper_section_id' => $written->id, 'marks' => 2,
                'body' => '<p>Name the two divisions of the autonomic nervous system.</p>',
                'expected_answer' => 'Sympathetic and parasympathetic nervous systems.'], [], $admin);
            $questions->save($paper, null, ['type' => 'long', 'paper_section_id' => $written->id, 'marks' => 4,
                'body' => '<p>Describe how the body regulates blood glucose after a meal. Refer to at least two hormones.</p>',
                'model_answer' => '<p>After a meal blood glucose rises; the pancreas releases <strong>insulin</strong>, which promotes uptake by cells and storage as glycogen. When glucose falls, <strong>glucagon</strong> stimulates glycogen breakdown.</p>',
                'marking_scheme' => '<ul><li>1 mark: rise in glucose detected by the pancreas</li><li>1 mark: role of insulin</li><li>1 mark: storage as glycogen</li><li>1 mark: role of glucagon</li></ul>'], [], $admin);
            $papers->submit($paper, $staff['coordinator']);
            $papers->approve($paper, $admin, 'Reviewed for the demonstration.');
        }
        if (! Paper::where('code', 'MATH110-QUIZ')->exists()) {
            $draft = $papers->create(['title' => 'Statistics – Weekly Quiz', 'code' => 'MATH110-QUIZ', 'course_id' => Course::where('code', 'MATH-110')->value('id'),
                'duration_minutes' => 15, 'total_marks' => 3], $admin);
            $questions->save($draft, null, ['type' => 'mcq_single', 'marks' => 1, 'body' => '<p>The mean of 2, 4, 6 and 8 is \\( \\bar{x} = \\)</p>'],
                [['body' => '4', 'is_correct' => false], ['body' => '5', 'is_correct' => true], ['body' => '6', 'is_correct' => false], ['body' => '20', 'is_correct' => false]], $admin);
        }

        // ---- Examinations
        $regs = app(RegistrationService::class);
        $mk = function (string $code, string $title, $start, int $minutes) use ($paper, $course, $session, $center, $admin, $regs, $staff) {
            $exam = Exam::firstOrCreate(['code' => $code], [
                'title' => $title, 'paper_id' => $paper->id, 'course_id' => $course->id, 'academic_session_id' => $session->id, 'mode' => 'onsite',
                'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes($minutes), 'duration_minutes' => $minutes, 'timing_mode' => 'fixed_window',
                'max_attempts' => 1, 'passing_marks' => 7, 'negative_marking' => true, 'result_policy' => 'manual', 'violation_warning_threshold' => 1,
                'max_violations' => 5, 'violation_action' => 'flag', 'status' => 'scheduled', 'created_by' => $admin->id, 'allow_answer_review' => true,
            ]);
            if ($exam->wasRecentlyCreated) {
                $exam->centers()->sync([$center->id]);
                $regs->bulk($exam, $admin, $course->id, $session->id, null);
                $regs->allocateSeats($exam, $admin);
                $exam->staff()->syncWithoutDetaching([$staff['invigilator']->id => ['role' => 'invigilator', 'exam_center_id' => $center->id],
                    $staff['examiner']->id => ['role' => 'examiner']]);
            }

            return $exam;
        };
        $mk('DEMO-LIVE', 'Physiology Mid-term – Live demonstration', now()->subMinutes(5)->startOfMinute(), 180);
        $mk('DEMO-NEXT', 'Physiology Mid-term – Upcoming sitting', now()->addDay()->setTime(9, 0), 30);
        $done = $mk('DEMO-DONE', 'Physiology Mid-term – Completed sitting', now()->subDays(3)->setTime(9, 0), 30);

        // Simulated submissions for the completed examination, processed by the real exam engine.
        if (! $done->attempts()->exists()) {
            $delivery = app(ExamDeliveryService::class);
            $done->update(['starts_at' => now()->subMinutes(2), 'ends_at' => now()->addMinutes(28)]);
            $students = User::students()->whereHas('enrollments', fn ($q) => $q->where('course_id', $course->id))->orderBy('id')->take(30)->get();
            foreach ($students as $s) {
                $attempt = $delivery->start($s, $done->fresh());
                foreach ($attempt->attemptQuestions()->with('question')->get() as $aq) {
                    if (random_int(1, 10) > 8) {
                        continue; // leave some unanswered
                    }
                    $data = ['rev' => 1];
                    $aq->question->isObjective()
                        ? $data['selected'] = [collect($aq->option_order)->random()]
                        : $data['text'] = 'Insulin lowers blood glucose and glucagon raises it.';
                    $delivery->saveAnswer($attempt, $aq->id, $data);
                }
                $delivery->submit($attempt, 'student');
                app(ResultService::class)->evaluate($attempt->fresh());
            }
            $past = now()->subDays(3)->setTime(9, 0);
            $done->update(['starts_at' => $past, 'ends_at' => $past->copy()->addMinutes(30)]);
            $done->attempts()->update(['started_at' => $past->copy()->addMinute(), 'submitted_at' => $past->copy()->addMinutes(28), 'deadline_at' => $past->copy()->addMinutes(30)]);
        }
    }
}
