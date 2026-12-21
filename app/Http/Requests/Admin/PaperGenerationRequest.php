<?php

namespace App\Http\Requests\Admin;

use App\Models\Paper;
use App\Models\Question;
use App\Services\Ai\PaperBlueprint;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The paper form (PaperRequest) plus what the AI needs: free-text instructions, sections with
 * question types and counts, a difficulty distribution and per-topic counts. With a paper_id the
 * questions are for an existing draft and the paper details are not asked for.
 */
class PaperGenerationRequest extends PaperRequest
{
    private ?Paper $target = null;

    public function target(): ?Paper
    {
        return $this->target ??= $this->integer('paper_id') ? Paper::findOrFail($this->integer('paper_id')) : null;
    }

    public function authorize(): bool
    {
        return $this->target() ? $this->user()->can('update', $this->target()) : $this->user()->can('create', Paper::class);
    }

    /** The total follows from the sections, so the two cannot disagree. */
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        if (! $this->target()) {
            $this->merge(['total_marks' => PaperBlueprint::totalMarks($this->input('sections'), $this->input('questions_per_candidate')) ?: 1]);
        }
    }

    public function rules(): array
    {
        return ($this->target() ? [] : parent::rules()) + [
            'provider' => ['required', 'string', Rule::exists('ai_providers', 'key')->where('is_enabled', true)],
            'prompt' => ['required', 'string', 'min:10', 'max:30000'],
            'sections' => ['required', 'array', 'min:1', 'max:20'],
            'sections.*.title' => ['nullable', 'required_with:sections.*.pick_count', 'string', 'max:255', 'distinct:ignore_case'],
            'sections.*.instructions' => ['nullable', 'string', 'max:2000'],
            'sections.*.pick_count' => ['nullable', 'integer', 'min:1', 'max:'.PaperBlueprint::MAX_QUESTIONS],
            'sections.*.rows' => ['required', 'array', 'min:1', 'max:10'],
            'sections.*.rows.*.type' => ['required', Rule::in(array_keys(Question::TYPES))],
            'sections.*.rows.*.count' => ['required', 'integer', 'min:1', 'max:'.PaperBlueprint::MAX_QUESTIONS],
            'sections.*.rows.*.marks' => ['required', 'numeric', 'min:0.25', 'max:1000'],
            'sections.*.rows.*.negative_marks' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'sections.*.rows.*.options' => ['nullable', 'integer', 'min:2', 'max:'.count(Question::LETTERS)],
            'difficulty' => ['required', 'array:'.implode(',', array_keys(PaperBlueprint::DIFFICULTIES))],
            'difficulty.*' => ['required', 'integer', 'min:0', 'max:100'],
            'topics' => ['nullable', 'array', 'max:50'],
            'topics.*.name' => ['required', 'string', 'max:200', 'distinct:ignore_case'],
            'topics.*.count' => ['required', 'integer', 'min:1', 'max:'.PaperBlueprint::MAX_QUESTIONS],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'sections.*.title.required_with' => 'Give a section a title when candidates answer only some of its questions.',
            'sections.*.title.distinct' => 'Section titles must be different.',
            'topics.*.name.distinct' => 'List each topic once.',
        ];
    }

    public function attributes(): array
    {
        return ['prompt' => 'instructions for the AI', 'sections.*.title' => 'section title', 'sections.*.pick_count' => 'questions to answer',
            'sections.*.rows' => 'questions of a section', 'sections.*.rows.*.type' => 'question type', 'sections.*.rows.*.count' => 'number of questions',
            'sections.*.rows.*.marks' => 'marks', 'sections.*.rows.*.negative_marks' => 'negative marks', 'sections.*.rows.*.options' => 'options',
            'difficulty.*' => 'difficulty percentage', 'topics.*.name' => 'topic', 'topics.*.count' => 'number of questions for a topic'];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $sections = $this->input('sections');
            $total = collect($sections)->flatMap(fn ($s) => $s['rows'])->sum(fn ($r) => (int) $r['count']);
            if ($total > PaperBlueprint::MAX_QUESTIONS) {
                $validator->errors()->add('sections', 'Generate at most '.PaperBlueprint::MAX_QUESTIONS." questions at a time ({$total} requested).");

                return;
            }
            if (array_sum($this->input('difficulty')) !== 100) {
                $validator->errors()->add('difficulty', 'The difficulty percentages must add up to 100.');
            }
            $topicTotal = collect($this->input('topics'))->sum(fn ($t) => (int) $t['count']);
            if ($topicTotal > $total) {
                $validator->errors()->add('topics', "The topics ask for {$topicTotal} questions but the sections have only {$total}.");
            }
            // An existing paper may already have questions, so its totals are checked on the paper page.
            if (! $this->target()) {
                foreach (PaperBlueprint::problems($this->only(['total_marks', 'questions_per_candidate']), $sections) as $problem) {
                    $validator->errors()->add('sections', $problem);
                }
            }
        }];
    }

    public function paperData(): array
    {
        return Arr::only(parent::paperData(), ['title', 'code', 'course_id', 'description', 'instructions', 'duration_minutes',
            'total_marks', 'questions_per_candidate', 'shuffle_questions', 'shuffle_options']);
    }

    /** The structure as stored with the draft and read by PaperBlueprint. */
    public function parameters(): array
    {
        $data = $this->validated();

        return [
            'paper' => $this->target() ? null : $this->paperData(),
            'sections' => array_values(array_map(fn ($s) => ['title' => $s['title'] ?? null, 'instructions' => $s['instructions'] ?? null,
                'pick_count' => isset($s['pick_count']) ? (int) $s['pick_count'] : null, 'rows' => array_values($s['rows'])], $data['sections'])),
            'difficulty' => array_map('intval', $data['difficulty']),
            'topics' => array_values($data['topics'] ?? []),
        ];
    }
}
