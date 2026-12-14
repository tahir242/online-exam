<div class="space-y-5">
    {{-- Toolbar --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="font-display text-lg font-semibold text-ink">Questions <span class="num text-slate-400">({{ $count }})</span></h2>
            @if ($editable && $count > 1)<p class="text-xs text-slate-500">Drag <x-icon name="grip" class="inline size-3.5" /> to reorder, also between sections.</p>@endif
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($canKeys && $count)
                <label class="inline-flex cursor-pointer items-center gap-2 rounded-control border border-line bg-white px-3 py-1.5 text-xs font-semibold text-slate-600 shadow-xs">
                    <input type="checkbox" wire:model.live="showKeys" class="checkbox"> Show answer keys
                </label>
            @endif
            @if ($count && $targets->isNotEmpty())
                <button type="button" class="btn-secondary btn-sm" @click="$dispatch('open-modal', 'copy-questions')"><x-icon name="copy" class="size-4" /> Copy to paper…</button>
            @endif
            @if ($editable)
                @if ($paper->sections->isNotEmpty() || $count)
                    <button type="button" class="btn-secondary btn-sm" @click="$dispatch('open-modal', 'add-section')"><x-icon name="layers" class="size-4" /> Add section</button>
                @endif
                <a href="{{ route('admin.papers.questions.create', $paper) }}" class="btn-primary btn-sm"><x-icon name="plus" class="size-4" /> Add question</a>
            @endif
        </div>
    </div>

    @if ($count === 0 && $paper->sections->isEmpty())
        <div class="card">
            <x-empty title="This paper has no questions yet" image="empty-paper">
                @if ($editable)
                    Add questions one by one, or import a whole paper from an Excel workbook.
                    <x-slot:actions>
                        <a href="{{ route('admin.papers.questions.create', $paper) }}" class="btn-primary"><x-icon name="plus" class="size-4" /> Add the first question</a>
                        @can('import', [App\Models\Paper::class, $paper])
                            <a href="{{ route('admin.papers.import', ['paper' => $paper->id]) }}" class="btn-secondary"><x-icon name="upload" class="size-4" /> Import from Excel</a>
                        @endcan
                        <button type="button" class="btn-ghost" @click="$dispatch('open-modal', 'add-section')"><x-icon name="layers" class="size-4" /> Organise in sections first</button>
                    </x-slot:actions>
                @endif
            </x-empty>
        </div>
    @endif

    @foreach ($groups as $group)
        <section wire:key="group-{{ $group->id ?? 'none' }}" class="space-y-3">
            @if ($group->section)
                @php($s = $group->section)
                <div class="flex flex-wrap items-start justify-between gap-3 rounded-xl border border-brand/15 bg-brand-tint/60 px-4 py-3">
                    <div class="min-w-0">
                        <h3 class="font-display font-semibold text-brand-dark">{{ $s->title }}</h3>
                        <p class="text-xs text-slate-600">
                            {{ $group->questions->count() }} question(s) · {{ \App\Support\Format::marks($group->questions->sum(fn ($q) => (float) $q->marks)) }} marks
                            @if ($s->pick_count) · candidates answer {{ $s->pick_count }} @endif
                            @if ($s->total_marks !== null) · declared {{ \App\Support\Format::marks($s->total_marks) }} marks @endif
                        </p>
                        @if ($s->instructions)<p class="mt-1 text-sm text-slate-600">{{ $s->instructions }}</p>@endif
                    </div>
                    @if ($editable)
                        <div class="flex items-center gap-1">
                            <a href="{{ route('admin.papers.questions.create', ['paper' => $paper, 'section' => $s->id]) }}" class="btn-ghost btn-sm"><x-icon name="plus" class="size-4" /> Question</a>
                            <button type="button" class="btn-icon" @click="$dispatch('open-modal', 'section-{{ $s->id }}')" aria-label="Edit section"><x-icon name="pencil" class="size-4" /></button>
                            <form method="POST" action="{{ route('admin.papers.sections.destroy', [$paper, $s]) }}" x-data x-confirm="Remove the section “{{ $s->title }}”? Its questions are kept without a section.">
                                @csrf @method('DELETE')
                                <button class="btn-icon hover:text-red-700" aria-label="Remove section"><x-icon name="trash" class="size-4" /></button>
                            </form>
                        </div>
                    @endif
                </div>
            @elseif ($paper->sections->isNotEmpty() && $group->questions->isNotEmpty())
                <p class="eyebrow px-1">Without section</p>
            @endif

            <ol class="space-y-3 {{ $editable ? 'min-h-12' : '' }}"
                @if ($editable) wire:sort="sortQuestion" wire:sort:group="questions" wire:sort:group-id="{{ $group->id ?? 'none' }}" @endif>
                @foreach ($group->questions as $q)
                    <li wire:key="q-{{ $q->id }}" id="q-{{ $q->id }}" @if ($editable) wire:sort:item="{{ $q->id }}" @endif
                        class="card group scroll-mt-24 target:ring-2 target:ring-brand/40">
                        <div class="flex gap-3 p-4 sm:p-5">
                            <div class="flex shrink-0 flex-col items-center gap-2">
                                @if ($editable)
                                    <button type="button" wire:sort:handle class="cursor-grab touch-none rounded p-1 text-slate-300 transition hover:bg-slate-100 hover:text-slate-500 active:cursor-grabbing" aria-label="Drag to reorder"><x-icon name="grip" class="size-4" /></button>
                                @endif
                                <span class="grid size-8 place-items-center rounded-lg bg-slate-100 font-display text-sm font-semibold text-slate-700">{{ $numbers[$q->id] }}</span>
                                @if ($targets->isNotEmpty())
                                    <input type="checkbox" value="{{ $q->id }}" wire:model="selected" class="checkbox" aria-label="Select question {{ $numbers[$q->id] }}">
                                @endif
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="mb-2 flex flex-wrap items-center gap-2 text-xs">
                                    <span class="badge-brand">{{ \App\Models\Question::SHORT_TYPES[$q->type] ?? $q->type }}</span>
                                    <span class="badge-gray num">{{ \App\Support\Format::marks($q->marks) }} {{ (float) $q->marks === 1.0 ? 'mark' : 'marks' }}</span>
                                    @if ((float) $q->negative_marks > 0)<span class="badge-red num">−{{ \App\Support\Format::marks($q->negative_marks) }} if wrong</span>@endif
                                    @if ($q->allow_partial_marks)<span class="badge-blue">Partial marks</span>@endif
                                    @if ($q->attachment_path)<span class="badge-gray"><x-icon name="paper-clip" class="size-3" /> Attachment</span>@endif
                                    @if ($canKeys && ! $q->hasAnswerKey())<span class="badge-amber">No answer key</span>@endif
                                </div>
                                <div class="prose-exam prose-exam-sm">{!! $q->body !!}</div>

                                @if ($q->isObjective())
                                    <ul class="mt-3 grid gap-1.5 sm:grid-cols-2">
                                        @foreach ($q->options as $o)
                                            @php($right = $keys && $o->is_correct)
                                            <li class="flex items-start gap-2 rounded-lg border px-3 py-2 text-sm {{ $right ? 'border-emerald-300 bg-emerald-50' : 'border-line' }}">
                                                <span class="font-semibold {{ $right ? 'text-emerald-700' : 'text-slate-500' }}">{{ \App\Models\Question::LETTERS[$loop->index] ?? '?' }}.</span>
                                                <div class="prose-exam prose-exam-sm prose-exam-inline min-w-0 flex-1">{!! $o->body !!}</div>
                                                @if ($right)<x-icon name="check" class="size-4 shrink-0 text-emerald-600" />@endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @elseif ($keys)
                                    <div class="mt-3 space-y-2 rounded-lg border border-emerald-200 bg-emerald-50/60 p-3 text-sm">
                                        @if ($q->expected_answer)<p><span class="font-semibold text-emerald-800">Expected answer:</span> {{ $q->expected_answer }}</p>@endif
                                        @if ($q->model_answer)<div><p class="font-semibold text-emerald-800">Model answer</p><div class="prose-exam prose-exam-sm">{!! $q->model_answer !!}</div></div>@endif
                                        @if ($q->marking_scheme)<div><p class="font-semibold text-emerald-800">Marking scheme</p><div class="prose-exam prose-exam-sm">{!! $q->marking_scheme !!}</div></div>@endif
                                        @if ($q->evaluation_criteria)<p><span class="font-semibold text-emerald-800">Criteria:</span> {{ $q->evaluation_criteria }}</p>@endif
                                        @unless ($q->hasAnswerKey())<p class="text-amber-800">No answer key yet.</p>@endunless
                                    </div>
                                @endif
                                @if ($keys && $q->explanation)
                                    <div class="mt-2 text-xs text-slate-600"><span class="font-semibold">Explanation:</span> <div class="prose-exam prose-exam-sm inline">{!! $q->explanation !!}</div></div>
                                @endif
                            </div>
                            @if ($editable)
                                <div class="flex shrink-0 items-start gap-1 sm:opacity-60 sm:transition sm:group-hover:opacity-100 sm:focus-within:opacity-100">
                                    <a href="{{ route('admin.papers.questions.edit', [$paper, $q]) }}" class="btn-icon" aria-label="Edit question {{ $numbers[$q->id] }}"><x-icon name="pencil" class="size-4" /></a>
                                    <x-dropdown>
                                        <x-slot:trigger><button type="button" class="btn-icon" aria-label="More actions"><x-icon name="ellipsis" class="size-4" /></button></x-slot:trigger>
                                        <x-dropdown-item type="button" icon="copy" wire:click="duplicate({{ $q->id }})">Duplicate</x-dropdown-item>
                                        <x-dropdown-item :href="route('admin.papers.questions.create', ['paper' => $paper, 'section' => $q->paper_section_id, 'position' => $group->questions->search(fn ($x) => $x->id === $q->id) + 1])" icon="plus">Insert question below</x-dropdown-item>
                                        @if ($paper->sections->isNotEmpty())
                                            <div class="my-1 border-t border-line"></div>
                                            <p class="px-3 py-1 text-[11px] font-semibold tracking-wide text-slate-400 uppercase">Move to</p>
                                            @if ($q->paper_section_id)<x-dropdown-item type="button" icon="arrow-right" wire:click="moveToSection({{ $q->id }}, null)">Without section</x-dropdown-item>@endif
                                            @foreach ($paper->sections as $sec)
                                                @if ($sec->id !== $q->paper_section_id)
                                                    <x-dropdown-item type="button" icon="arrow-right" wire:click="moveToSection({{ $q->id }}, {{ $sec->id }})">{{ str($sec->title)->limit(28) }}</x-dropdown-item>
                                                @endif
                                            @endforeach
                                        @endif
                                        <div class="my-1 border-t border-line"></div>
                                        <x-dropdown-item type="button" icon="trash" danger wire:click="delete({{ $q->id }})" wire:confirm="Delete question {{ $numbers[$q->id] }}? This cannot be undone.">Delete</x-dropdown-item>
                                    </x-dropdown>
                                </div>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
            @if ($group->section && $group->questions->isEmpty())
                <p class="rounded-xl border border-dashed border-line px-4 py-6 text-center text-sm text-slate-500">
                    No questions in this section yet{{ $editable ? ' — add one or drag questions here.' : '.' }}
                </p>
            @endif
        </section>
    @endforeach

    {{-- Copy questions into another paper --}}
    @if ($targets->isNotEmpty())
        <x-modal name="copy-questions" title="Copy questions to another paper">
            <div class="space-y-4">
                <p class="text-sm text-slate-600">
                    <span class="font-semibold">{{ count($selected) }}</span> question(s) selected. Copies are independent: later changes to one paper never affect the other.
                </p>
                @error('selected')<p class="field-error">{{ $message }}</p>@enderror
                <x-select name="targetPaper" label="Destination paper (drafts only)" :options="$targets" placeholder="Choose a paper" wire:model.live="targetPaper" />
                @if ($targetSections->isNotEmpty())
                    <x-select name="targetSection" label="Section" :options="$targetSections" placeholder="No section" wire:model="targetSection" />
                @endif
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn-secondary" @click="$dispatch('close-modal', 'copy-questions')">Cancel</button>
                    <button type="button" class="btn-primary" wire:click="copySelected" wire:loading.attr="disabled"><x-icon name="copy" class="size-4" /> Copy</button>
                </div>
            </div>
        </x-modal>
    @endif

    {{-- Sections --}}
    @if ($editable)
        <x-modal name="add-section" title="Add section">
            @include('admin.papers.partials.section-form', ['action' => route('admin.papers.sections.store', $paper), 'section' => null])
        </x-modal>
        @foreach ($paper->sections as $s)
            <x-modal name="section-{{ $s->id }}" title="Edit section">
                @include('admin.papers.partials.section-form', ['action' => route('admin.papers.sections.update', [$paper, $s]), 'section' => $s])
            </x-modal>
        @endforeach
    @endif
</div>
