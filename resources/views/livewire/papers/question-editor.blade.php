<div>
    <x-page-header :title="$questionId ? 'Edit question '.$number : 'Add question '.$number"
                   :eyebrow="$paper->displayCode()" :back="route('admin.papers.show', $paper)" :back-label="$paper->title" />

    <form wire:submit="save" class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="space-y-6">
            @error('form')
                <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">{{ $message }}</div>
            @enderror

            {{-- Question type --}}
            <div class="card card-body">
                <p class="label">Question type</p>
                <div class="grid gap-2 sm:grid-cols-4" role="radiogroup">
                    @foreach (\App\Models\Question::TYPES as $value => $label)
                        <label class="flex cursor-pointer items-center gap-2 rounded-control border px-3 py-2.5 text-sm transition
                                      {{ $type === $value ? 'border-brand bg-brand-tint font-semibold text-brand-dark' : 'border-line hover:border-slate-300' }}">
                            <input type="radio" wire:model.live="type" value="{{ $value }}" class="sr-only">
                            <x-icon :name="match ($value) { 'mcq_single' => 'check-circle', 'mcq_multiple' => 'squares', 'short' => 'pencil', default => 'document' }" class="size-4" />
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </div>

            {{-- Question text --}}
            <div class="card card-body">
                <x-rich-editor model="body" label="Question" required placeholder="Type the question. Use the toolbar for tables, images and formulas." />
                <div class="mt-4" x-data="{ open: @js((bool) $attachmentPath) }">
                    <button type="button" class="btn-ghost btn-sm -ml-2" @click="open = !open" x-show="!open">
                        <x-icon name="paper-clip" class="size-4" /> Attach a file (PDF or image)
                    </button>
                    <div x-show="open" x-cloak class="panel">
                        <p class="label">Attachment</p>
                        @if ($attachmentPath && ! $removeAttachment && ! $attachment)
                            <p class="mb-2 flex items-center gap-2 text-sm text-slate-600">
                                <x-icon name="paper-clip" class="size-4" /> {{ basename($attachmentPath) }}
                                <button type="button" wire:click="$set('removeAttachment', true)" class="link text-red-700">Remove</button>
                            </p>
                        @endif
                        <input type="file" wire:model="attachment" accept=".pdf,.png,.jpg,.jpeg,.gif,.webp" class="block text-sm text-slate-600 file:mr-3 file:rounded-control file:border-0 file:bg-white file:px-3 file:py-2 file:text-sm file:font-semibold file:shadow-xs">
                        <div wire:loading wire:target="attachment" class="mt-2 text-xs text-slate-500"><span class="spinner size-3"></span> Uploading…</div>
                        <p class="help">Shown to candidates below the question. Up to 10 MB. Images can also be placed directly in the question text.</p>
                        @error('attachment')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                </div>
            </div>

            {{-- Options --}}
            @if ($objective)
                <div class="card">
                    <div class="card-header">
                        <div>
                            <h2 class="card-title">Options</h2>
                            <p class="text-xs text-slate-500">
                                {{ $type === 'mcq_single' ? 'Select the one correct answer.' : 'Tick every correct answer.' }}
                                Two to {{ count(\App\Models\Question::LETTERS) }} options; empty options are ignored.
                            </p>
                        </div>
                        @if (count($options) < count(\App\Models\Question::LETTERS))
                            <button type="button" wire:click="addOption" class="btn-secondary btn-sm"><x-icon name="plus" class="size-4" /> Add option</button>
                        @endif
                    </div>
                    <ul class="divide-y divide-line">
                        @foreach ($options as $uid => $option)
                            @php($isCorrect = $type === 'mcq_single' ? $correct === $uid : ($option['is_correct'] ?? false))
                            <li wire:key="opt-{{ $uid }}" class="flex gap-3 px-5 py-4 transition-colors sm:px-6 {{ $isCorrect ? 'bg-emerald-50/50' : '' }}">
                                <div class="flex flex-col items-center gap-2 pt-1">
                                    <span class="grid size-8 place-items-center rounded-full font-display text-sm font-semibold {{ $isCorrect ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-600' }}">
                                        {{ \App\Models\Question::LETTERS[$loop->index] ?? '?' }}
                                    </span>
                                    <label class="flex cursor-pointer flex-col items-center gap-1 text-[11px] font-medium text-slate-500" title="Correct answer">
                                        @if ($type === 'mcq_single')
                                            <input type="radio" wire:model.live="correct" value="{{ $uid }}" class="checkbox rounded-full">
                                        @else
                                            <input type="checkbox" wire:model.live="options.{{ $uid }}.is_correct" class="checkbox">
                                        @endif
                                        Correct
                                    </label>
                                </div>
                                <x-rich-editor :model="'options.'.$uid.'.body'" compact class="min-w-0 flex-1" :placeholder="'Option '.(\App\Models\Question::LETTERS[$loop->index] ?? '')" />
                                <div class="flex flex-col gap-1">
                                    <button type="button" class="btn-icon" wire:click="moveOption('{{ $uid }}', -1)" @disabled($loop->first) aria-label="Move option up"><x-icon name="chevron-up" class="size-4" /></button>
                                    <button type="button" class="btn-icon" wire:click="moveOption('{{ $uid }}', 1)" @disabled($loop->last) aria-label="Move option down"><x-icon name="chevron-down" class="size-4" /></button>
                                    <button type="button" class="btn-icon hover:text-red-700" wire:click="removeOption('{{ $uid }}')" @disabled(count($options) <= 2) aria-label="Remove option"><x-icon name="trash" class="size-4" /></button>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @else
                <div class="card card-body space-y-5">
                    <div>
                        <h2 class="card-title">Answer key for examiners</h2>
                        <p class="text-xs text-slate-500">Never shown to candidates. At least one of these is required before the paper can be approved.</p>
                    </div>
                    <x-textarea name="expected_answer" label="Expected answer (short)" wire:model="expected_answer" rows="2" help="The key points or the short answer the examiner looks for." />
                    <x-rich-editor model="model_answer" label="Model answer" compact />
                    <x-rich-editor model="marking_scheme" label="Marking scheme" compact help="How marks are distributed, e.g. 2 marks for the definition, 3 for an example." />
                    <x-textarea name="evaluation_criteria" label="Evaluation criteria" wire:model="evaluation_criteria" rows="2" />
                </div>
            @endif

            <div class="card card-body">
                <x-rich-editor model="explanation" label="Explanation (optional)" compact help="Shown to examiners, and to candidates only if result settings allow reviewing answers." />
            </div>
        </div>

        {{-- Settings --}}
        <aside class="space-y-6 xl:sticky xl:top-24 xl:self-start">
            <div class="card card-body space-y-4">
                <div class="grid grid-cols-2 gap-3">
                    <x-input name="marks" label="Marks" type="number" step="0.25" min="0.25" wire:model="marks" required />
                    @if ($objective)
                        <x-input name="negative_marks" label="Negative" type="number" step="0.25" min="0" wire:model="negative_marks" help="Deducted if wrong." />
                    @endif
                </div>
                @if ($type === 'mcq_multiple')
                    <label class="flex items-start gap-2 text-sm text-slate-700">
                        <input type="checkbox" wire:model="allow_partial_marks" class="checkbox mt-0.5">
                        <span>Partial marks<span class="block text-xs text-slate-500">Award marks in proportion to correct options chosen, if no wrong option is chosen.</span></span>
                    </label>
                @endif
                @if ($sections->isNotEmpty())
                    <x-select name="paper_section_id" label="Section" :options="$sections" placeholder="No section" wire:model="paper_section_id" />
                @endif
            </div>
            <div class="card card-body space-y-2">
                <button type="submit" class="btn-primary w-full" wire:loading.attr="disabled" wire:target="save">
                    <span wire:loading.remove wire:target="save"><x-icon name="check" class="size-4" /></span>
                    <span wire:loading wire:target="save" class="spinner"></span>
                    {{ $questionId ? 'Save question' : 'Add question' }}
                </button>
                @unless ($questionId)
                    <button type="button" class="btn-secondary w-full" wire:click="save(true)" wire:loading.attr="disabled" wire:target="save">
                        <x-icon name="plus" class="size-4" /> Add and create another
                    </button>
                @endunless
                <a href="{{ route('admin.papers.show', $paper) }}" class="btn-ghost w-full">Cancel</a>
            </div>
            <p class="px-1 text-xs leading-relaxed text-slate-500">
                Formulas: use the <strong>Formula</strong> button or type LaTeX between <code>\(</code> and <code>\)</code>.
                They are rendered for candidates exactly as in the preview.
            </p>
        </aside>
    </form>
</div>
