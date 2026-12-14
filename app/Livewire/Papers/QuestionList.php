<?php

namespace App\Livewire\Papers;

use App\Models\Paper;
use App\Models\Question;
use App\Services\Exam\ExamRuleException;
use App\Services\Papers\PaperService;
use App\Services\Papers\QuestionService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Questions of a paper on its details page, grouped by section. Drafts can be reordered by drag and
 * drop (also between sections), duplicated, deleted and copied into another draft paper.
 * Answer keys are only rendered for staff allowed to see them.
 */
class QuestionList extends Component
{
    #[Locked]
    public int $paperId;

    /** @var list<int> Questions selected for copying. */
    public array $selected = [];

    public ?int $targetPaper = null;

    public ?int $targetSection = null;

    public bool $showKeys = false;

    public function mount(Paper $paper): void
    {
        $this->paperId = $paper->id;
    }

    private function paper(): Paper
    {
        $paper = Paper::findOrFail($this->paperId);
        Gate::authorize('view', $paper);

        return $paper;
    }

    private function editablePaper(): Paper
    {
        $paper = $this->paper();
        Gate::authorize('update', $paper);

        return $paper;
    }

    private function question(Paper $paper, int $id): Question
    {
        return Question::where('paper_id', $paper->id)->findOrFail($id);
    }

    private function reload(string $message, string $level = 'success'): void
    {
        session()->flash($level, $message);
        $this->redirectRoute('admin.papers.show', $this->paperId);
    }

    /** wire:sort handler: $group is the section id ("none" for questions without a section). */
    public function sortQuestion(int $id, int $position, string $group = 'none'): void
    {
        $paper = $this->editablePaper();
        $sectionId = $group === 'none' ? null : (int) $group;
        try {
            $moved = $this->question($paper, $id);
            $changedSection = $moved->paper_section_id !== $sectionId;
            app(PaperService::class)->moveQuestion($paper, $moved, $sectionId, $position, auth()->user());
        } catch (ExamRuleException $e) {
            $this->reload($e->getMessage(), 'error');

            return;
        }
        if ($changedSection) {
            // Section totals and validation change when a question moves between sections.
            $this->reload('Question moved.');
        }
    }

    public function moveToSection(int $id, ?int $sectionId): void
    {
        $this->sortQuestion($id, PHP_INT_MAX, $sectionId ? (string) $sectionId : 'none');
    }

    public function duplicate(int $id): void
    {
        $paper = $this->editablePaper();
        try {
            $copy = app(QuestionService::class)->duplicate($paper, $this->question($paper, $id), auth()->user());
        } catch (ExamRuleException $e) {
            $this->reload($e->getMessage(), 'error');

            return;
        }
        $this->reload('Question duplicated as question '.$copy->fresh()->sort_order.'.');
    }

    public function delete(int $id): void
    {
        $paper = $this->editablePaper();
        try {
            app(QuestionService::class)->delete($paper, $this->question($paper, $id), auth()->user());
        } catch (ExamRuleException $e) {
            $this->reload($e->getMessage(), 'error');

            return;
        }
        $this->reload('Question deleted.');
    }

    public function updatedTargetPaper(): void
    {
        $this->targetSection = null;
    }

    public function copySelected(): void
    {
        $paper = $this->paper();
        $this->validate(['selected' => ['required', 'array', 'min:1'], 'targetPaper' => ['required', 'integer']],
            ['selected.required' => 'Select at least one question.', 'targetPaper.required' => 'Choose the destination paper.']);
        $target = Paper::findOrFail($this->targetPaper);
        Gate::authorize('update', $target);
        try {
            $count = app(QuestionService::class)->copyTo($paper, $this->selected, $target, $this->targetSection, auth()->user());
        } catch (ExamRuleException $e) {
            $this->addError('targetPaper', $e->getMessage());

            return;
        }
        $this->selected = [];
        $this->dispatch('close-modal', 'copy-questions');
        $this->dispatch('toast', message: "{$count} question(s) copied to {$target->code} v{$target->version}. They are independent copies.");
    }

    public function render()
    {
        $paper = $this->paper()->load('sections');
        $user = auth()->user();
        $canKeys = $user->can('viewAnswerKeys', $paper);
        $editable = $user->can('update', $paper);
        $questions = $paper->questions()->with('options')->get();

        $groups = collect([(object) ['id' => null, 'section' => null]])
            ->concat($paper->sections->map(fn ($s) => (object) ['id' => $s->id, 'section' => $s]))
            ->map(fn ($g) => (object) ['id' => $g->id, 'section' => $g->section,
                'questions' => $questions->where('paper_section_id', $g->id)->values()])
            ->filter(fn ($g) => $g->section || $g->questions->isNotEmpty() || $paper->sections->isEmpty())
            ->values();

        return view('livewire.papers.question-list', [
            'paper' => $paper,
            'groups' => $groups,
            'count' => $questions->count(),
            'editable' => $editable,
            'canKeys' => $canKeys,
            'keys' => $canKeys && $this->showKeys,
            'numbers' => $questions->values()->mapWithKeys(fn ($q, $i) => [$q->id => $i + 1]),
            'targets' => $user->can('papers.manage')
                ? Paper::where('status', Paper::STATUS_DRAFT)->whereKeyNot($paper->id)->orderBy('code')->get(['id', 'code', 'version', 'title'])
                    ->filter(fn ($p) => $user->can('update', $p))->mapWithKeys(fn ($p) => [$p->id => $p->code.' v'.$p->version.' – '.$p->title])
                : collect(),
            'targetSections' => $this->targetPaper ? Paper::find($this->targetPaper)?->sections()->pluck('title', 'id') ?? collect() : collect(),
        ]);
    }
}
