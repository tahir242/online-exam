<?php

namespace Tests\Unit;

use App\Services\Ai\PaperBlueprint;
use PHPUnit\Framework\TestCase;

class PaperBlueprintTest extends TestCase
{
    private function parameters(): array
    {
        return [
            'sections' => [
                ['title' => 'A', 'pick_count' => null, 'rows' => [['type' => 'mcq_single', 'count' => 10, 'marks' => 1, 'negative_marks' => 0.25, 'options' => 4]]],
                ['title' => 'B', 'pick_count' => null, 'rows' => [['type' => 'short', 'count' => 4, 'marks' => 2, 'negative_marks' => 1], ['type' => 'long', 'count' => 1, 'marks' => 7]]],
            ],
            'difficulty' => ['easy' => 30, 'medium' => 50, 'hard' => 20],
            'topics' => [['name' => 'Cells', 'count' => 6], ['name' => '2024', 'count' => 3]],
        ];
    }

    public function test_slots_match_the_requested_counts_exactly(): void
    {
        $slots = collect(PaperBlueprint::slots($this->parameters()));

        $this->assertSame(range(1, 15), $slots->pluck('slot')->all());
        $this->assertSame(['mcq_single' => 10, 'short' => 4, 'long' => 1], $slots->countBy('type')->all());
        $this->assertSame(25.0, $slots->sum('marks'));
        $this->assertSame(6, $slots->where('topic', 'Cells')->count());
        $this->assertSame(3, $slots->where('topic', '2024')->count());
        $this->assertSame(6, $slots->whereNull('topic')->count());
        // 30/50/20 % of 15 = 4.5/7.5/3
        $this->assertSame(3, $slots->where('difficulty', 'hard')->count());
        $this->assertSame(12, $slots->whereIn('difficulty', ['easy', 'medium'])->count());
        $this->assertGreaterThan(1, $slots->where('topic', 'Cells')->pluck('difficulty')->unique()->count());
    }

    public function test_written_questions_never_have_negative_marks_or_options(): void
    {
        $written = collect(PaperBlueprint::slots($this->parameters()))->whereIn('type', ['short', 'long']);

        $this->assertSame([0.0], $written->pluck('negative_marks')->unique()->values()->all());
        $this->assertSame([null], $written->pluck('options')->unique()->values()->all());
    }

    public function test_topic_counts_are_read_from_the_instructions(): void
    {
        $text = "Outline:\r\n- Heart: 4 chambers\r\n\r\nQuestions per topic:\r\n- Heart: 5\r\n* Cell-cycle - 2 questions\r\n3. Unit 2: Kidney: 4\r\n- [Topic 4]: 3\r\n- Liver: [number]\r\n\r\nWeeks: 12";
        $this->assertSame([['name' => 'Heart', 'count' => 5], ['name' => 'Cell-cycle', 'count' => 2], ['name' => 'Unit 2: Kidney', 'count' => 4]], PaperBlueprint::topicsFrom($text));
        $this->assertSame([], PaperBlueprint::topicsFrom("Outline:\n- Heart: 4"));
        $this->assertSame([], PaperBlueprint::topicsFrom('Choose the questions per topic yourself.'));
    }

    public function test_total_marks_follow_the_selection(): void
    {
        $this->assertSame(25.0, PaperBlueprint::totalMarks($this->parameters()['sections']));
        $equal = [['pick_count' => '3', 'rows' => [['count' => '5', 'marks' => '2']]], ['rows' => [['count' => 5, 'marks' => 2]]]];
        $this->assertSame(16.0, PaperBlueprint::totalMarks($equal));
        $this->assertSame(8.0, PaperBlueprint::totalMarks($equal, '4'));
        $this->assertSame(0.0, PaperBlueprint::totalMarks(['x', ['rows' => 'y']]));
    }

    public function test_quotas_always_add_up(): void
    {
        foreach ([1, 2, 3, 7, 99] as $total) {
            $this->assertSame($total, array_sum(PaperBlueprint::quotas(['easy' => 33, 'medium' => 33, 'hard' => 34], $total)));
        }
    }

    public function test_conflicts_with_the_paper_settings_are_reported(): void
    {
        $sections = $this->parameters()['sections'];
        $this->assertSame([], PaperBlueprint::problems(['total_marks' => 25, 'questions_per_candidate' => null], $sections));
        $this->assertStringContainsString('25 marks but the paper is set to 30', PaperBlueprint::problems(['total_marks' => 30], $sections)[0]);
        $this->assertStringContainsString('same marks', implode(' ', PaperBlueprint::problems(['total_marks' => 25, 'questions_per_candidate' => 5], $sections)));

        $pick = [['title' => 'A', 'pick_count' => 3, 'rows' => [['type' => 'short', 'count' => 5, 'marks' => 2]]]];
        $this->assertSame([], PaperBlueprint::problems(['total_marks' => 6], $pick));
        $pick[0]['pick_count'] = 6;
        $this->assertStringContainsString('has only 5', PaperBlueprint::problems(['total_marks' => 10], $pick)[0]);
    }
}
