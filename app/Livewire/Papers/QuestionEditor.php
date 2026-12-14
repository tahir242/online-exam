<?php

namespace App\Livewire\Papers;

use App\Models\Paper;
use App\Models\Question;
use App\Services\Exam\ExamRuleException;
use App\Services\Papers\QuestionService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Full-page editor for one question of a paper (create or edit).
 * Options are kept as an associative array keyed by a stable id so that each option's rich-text
 * editor stays attached to the right option when options are added, removed or reordered.
 */
class QuestionEditor extends Component
{
    use WithFileUploads;

    public int $paperId;

    public ?int $questionId = null;

    public string $type = Question::TYPE_MCQ_SINGLE;

    public string $body = '';

    public string $marks = '1';

    public string $negative_marks = '0';

    public bool $allow_partial_marks = false;

    public ?string $paper_section_id = null;

    public string $expected_answer = '';

    public string $model_answer = '';

    public string $marking_scheme = '';

    public string $evaluation_criteria = '';

    public string $explanation = '';

    /** @var array<string, array{body: string, is_correct: bool}> */
    public array $options = [];

    /** Correct option for single-answer MCQs. */
    public ?string $correct = null;

    /** 0-based position inside the section for a new question; null = at the end. */
    public ?int $position = null;

    public $attachment = null;

    public ?string $attachmentPath = null;

    public bool $removeAttachment = false;

    public function mount(Paper $paper, ?Question $question = null): void
    {
        Gate::authorize('view', $paper);
        $this->paperId = $paper->id;
        if (! auth()->user()->can('update', $paper)) {
            session()->flash('warning', 'This paper is locked. Create a new version to change its questions.');
            $this->redirectRoute('admin.papers.show', $paper);

            return;
        }

        if ($question?->exists) {
            abort_unless($question->paper_id === $paper->id, 404);
            $this->questionId = $question->id;
            $this->fill($question->only(['type', 'allow_partial_marks']));
            foreach (['body', 'expected_answer', 'model_answer', 'marking_scheme', 'evaluation_criteria', 'explanation'] as $f) {
                $this->{$f} = (string) $question->{$f};
            }
            $this->marks = rtrim(rtrim((string) $question->marks, '0'), '.') ?: '0';
            $this->negative_marks = rtrim(rtrim((string) $question->negative_marks, '0'), '.') ?: '0';
            $this->paper_section_id = $question->paper_section_id ? (string) $question->paper_section_id : null;
            $this->attachmentPath = $question->attachment_path;
            foreach ($question->options as $o) {
                $uid = $this->uid();
                $this->options[$uid] = ['body' => (string) $o->body, 'is_correct' => (bool) $o->is_correct];
                if ($o->is_correct && $this->correct === null) {
                    $this->correct = $uid;
                }
            }
        } else {
            $this->paper_section_id = request('section') ? (string) request()->integer('section') : null;
            $this->position = request()->has('position') ? max(0, request()->integer('position')) : null;
            if ($last = $paper->questions()->reorder()->latest('id')->first()) {
                // Sensible defaults: same type, marks and section as the last question added.
                $this->type = $last->type;
                $this->marks = rtrim(rtrim((string) $last->marks, '0'), '.') ?: '1';
                $this->paper_section_id ??= $last->paper_section_id ? (string) $last->paper_section_id : null;
            }
            $this->resetOptions();
        }
    }

    private function uid(): string
    {
        return 'o'.Str::lower(Str::random(8));
    }

    private function resetOptions(): void
    {
        $this->options = [];
        $this->correct = null;
        if (Question::isObjectiveType($this->type)) {
            foreach (range(1, 4) as $i) {
                $this->options[$this->uid()] = ['body' => '', 'is_correct' => false];
            }
        }
    }

    public function paper(): Paper
    {
        return Paper::findOrFail($this->paperId);
    }

    public function updatedType(): void
    {
        if (Question::isObjectiveType($this->type) && count($this->options) < 2) {
            $this->resetOptions();
        }
        if ($this->type === Question::TYPE_MCQ_SINGLE) {
            // Keep the first ticked answer when switching from multiple to single.
            $this->correct ??= collect($this->options)->filter(fn ($o) => $o['is_correct'])->keys()->first();
        }
    }

    public function addOption(): void
    {
        if (count($this->options) < count(Question::LETTERS)) {
            $this->options[$this->uid()] = ['body' => '', 'is_correct' => false];
        }
    }

    public function removeOption(string $uid): void
    {
        unset($this->options[$uid]);
        if ($this->correct === $uid) {
            $this->correct = null;
        }
    }

    public function moveOption(string $uid, int $direction): void
    {
        $keys = array_keys($this->options);
        $i = array_search($uid, $keys, true);
        $j = $i + $direction;
        if ($i === false || $j < 0 || $j >= count($keys)) {
            return;
        }
        [$keys[$i], $keys[$j]] = [$keys[$j], $keys[$i]];
        $this->options = array_combine($keys, array_map(fn ($k) => $this->options[$k], $keys));
    }

    protected function rules(): array
    {
        return [
            'type' => ['required', 'in:'.implode(',', array_keys(Question::TYPES))],
            'body' => ['required', 'string', 'max:200000'],
            'marks' => ['required', 'numeric', 'min:0.25', 'max:1000'],
            'negative_marks' => ['nullable', 'numeric', 'min:0', 'lte:marks'],
            'allow_partial_marks' => ['boolean'],
            'paper_section_id' => ['nullable', 'integer'],
            'expected_answer' => ['nullable', 'string', 'max:20000'],
            'model_answer' => ['nullable', 'string', 'max:200000'],
            'marking_scheme' => ['nullable', 'string', 'max:100000'],
            'evaluation_criteria' => ['nullable', 'string', 'max:20000'],
            'explanation' => ['nullable', 'string', 'max:100000'],
            'options.*.body' => ['nullable', 'string', 'max:50000'],
            'attachment' => ['nullable', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg,gif,webp'],
        ];
    }

    protected function validationAttributes(): array
    {
        return ['body' => 'question text', 'negative_marks' => 'negative marks', 'paper_section_id' => 'section'];
    }

    public function save(bool $another = false): void
    {
        $paper = $this->paper();
        Gate::authorize('update', $paper);
        $this->validate();

        $options = [];
        foreach ($this->options as $uid => $o) {
            $options[] = ['body' => $o['body'] ?? '', 'is_correct' => $this->type === Question::TYPE_MCQ_SINGLE
                ? $this->correct === $uid : (bool) ($o['is_correct'] ?? false)];
        }
        $data = [
            'type' => $this->type, 'body' => $this->body, 'marks' => $this->marks,
            'negative_marks' => Question::isObjectiveType($this->type) ? ($this->negative_marks ?: 0) : 0,
            'allow_partial_marks' => $this->type === Question::TYPE_MCQ_MULTIPLE ? $this->allow_partial_marks : false,
            'paper_section_id' => $this->paper_section_id ?: null,
            'expected_answer' => $this->expected_answer, 'model_answer' => $this->model_answer,
            'marking_scheme' => $this->marking_scheme, 'evaluation_criteria' => $this->evaluation_criteria,
            'explanation' => $this->explanation,
        ];

        $oldAttachment = $this->attachmentPath;
        if ($this->attachment) {
            $data['attachment_path'] = $this->attachment->store('attachments/'.$paper->id, 'local');
        } elseif ($this->removeAttachment) {
            $data['attachment_path'] = null;
        }

        try {
            $question = app(QuestionService::class)->save($paper, $this->questionId ? Question::findOrFail($this->questionId) : null,
                $data, $options, auth()->user(), $this->questionId ? null : $this->position);
        } catch (ExamRuleException $e) {
            if (isset($data['attachment_path'])) {
                Storage::disk('local')->delete($data['attachment_path']);
            }
            $this->addError('form', $e->getMessage());

            return;
        }
        if (array_key_exists('attachment_path', $data) && $oldAttachment && $oldAttachment !== $data['attachment_path']) {
            // Copied questions share the attachment file, so it is deleted only when no question uses it any more.
            if (! Question::where('attachment_path', $oldAttachment)->exists()) {
                Storage::disk('local')->delete($oldAttachment);
            }
        }

        if ($another) {
            session()->flash('success', 'Question '.$question->sort_order.' saved. Add the next one.');
            $this->redirectRoute('admin.papers.questions.create', ['paper' => $paper, 'section' => $question->paper_section_id]);

            return;
        }
        session()->flash('success', $this->questionId ? 'Question saved.' : 'Question added.');
        $this->redirect(route('admin.papers.show', $paper).'#q-'.$question->id);
    }

    public function render()
    {
        $paper = $this->paper()->load('sections');
        $number = $this->questionId
            ? Question::where('paper_id', $paper->id)->whereKey($this->questionId)->value('sort_order')
            : Question::where('paper_id', $paper->id)->count() + 1;

        return view('livewire.papers.question-editor', [
            'paper' => $paper,
            'number' => $number,
            'sections' => $paper->sections->pluck('title', 'id'),
            'objective' => Question::isObjectiveType($this->type),
        ])->title(($this->questionId ? 'Edit question' : 'Add question').' · '.$paper->code);
    }
}
