@php
    use App\Models\Paper;
    use App\Support\Format;
    $errorsList = collect($problems)->where('level', 'error');
    $warnings = collect($problems)->where('level', 'warning');
    $user = auth()->user();
    $steps = [Paper::STATUS_DRAFT => 'Draft', Paper::STATUS_REVIEW => 'Under review', Paper::STATUS_APPROVED => 'Approved'];
    $stepIndex = array_search($paper->status, array_keys($steps), true);
@endphp
<x-layouts.app :title="$paper->title">
    <x-page-header :title="$paper->title" :back="route('admin.papers.index')" back-label="Papers">
        <x-slot:meta>
            <div class="mt-2 flex flex-wrap items-center gap-2 text-sm text-slate-500">
                <span class="{{ Paper::STATUS_BADGES[$paper->status] ?? 'badge-gray' }}">{{ Paper::STATUSES[$paper->status] }}</span>
                <span class="font-mono text-slate-700">{{ $paper->code }}</span><span>· version {{ $paper->version }}</span>
                @if ($paper->course)<span>· {{ $paper->course->label() }}</span>@endif
                @unless ($editable)<span class="badge-slate"><x-icon name="lock" class="size-3" /> Locked</span>@endunless
            </div>
        </x-slot:meta>
        <x-slot:actions>
            <a href="{{ route('admin.papers.preview', $paper) }}" class="btn-secondary"><x-icon name="eye" class="size-4" /> Preview</a>
            @if ($editable)
                @if ($aiGeneration)<a href="{{ route('admin.papers.ai.create', ['paper' => $paper->id]) }}" class="btn-secondary"><x-icon name="sparkles" class="size-4" /> Generate with AI</a>@endif
                <a href="{{ route('admin.papers.edit', $paper) }}" class="btn-secondary"><x-icon name="cog" class="size-4" /> Settings</a>
            @endif
            <x-dropdown width="w-64">
                <x-slot:trigger><button type="button" class="btn-secondary" aria-label="More actions"><x-icon name="ellipsis" class="size-4" /> More</button></x-slot:trigger>
                @can('export', $paper)
                    <p class="px-3 pt-1.5 pb-1 text-[11px] font-semibold tracking-wide text-slate-400 uppercase">Export to Excel</p>
                    <x-dropdown-item :href="route('admin.papers.export', [$paper, 'questions'])" icon="download">Questions only (no keys)</x-dropdown-item>
                    <x-dropdown-item :href="route('admin.papers.export', [$paper, 'marks'])" icon="download">Marks distribution</x-dropdown-item>
                    @can('viewAnswerKeys', $paper)
                        <x-dropdown-item :href="route('admin.papers.export', [$paper, 'answer_key'])" icon="key">Answer key</x-dropdown-item>
                        <x-dropdown-item :href="route('admin.papers.export', [$paper, 'complete'])" icon="download">Complete paper (re-importable)</x-dropdown-item>
                    @endcan
                    <div class="my-1 border-t border-line"></div>
                @endcan
                @can('import', [Paper::class, $paper])
                    <x-dropdown-item :href="route('admin.papers.import', ['paper' => $paper->id])" icon="upload">Import questions from Excel</x-dropdown-item>
                @endcan
                @can('create', Paper::class)
                    @if (in_array($paper->status, [Paper::STATUS_APPROVED, Paper::STATUS_ARCHIVED, Paper::STATUS_REVIEW], true) || ! $editable)
                        <form method="POST" action="{{ route('admin.papers.new-version', $paper) }}" x-data x-confirm="Create version {{ $versions->max('version') + 1 }} as a new draft? This version stays unchanged.">
                            @csrf<x-dropdown-item icon="layers">Create new version</x-dropdown-item>
                        </form>
                    @endif
                    <x-dropdown-item type="button" icon="copy" @click="$dispatch('open-modal', 'duplicate-paper')">Copy as a new paper…</x-dropdown-item>
                @endcan
                @can('manageLifecycle', $paper)
                    @if (in_array($paper->status, [Paper::STATUS_DRAFT, Paper::STATUS_APPROVED], true))
                        <form method="POST" action="{{ route('admin.papers.archive', $paper) }}" x-data x-confirm="Archive this paper? It will no longer be offered for new examinations. You can restore it later.">
                            @csrf<x-dropdown-item icon="archive">Archive</x-dropdown-item>
                        </form>
                    @elseif ($paper->status === Paper::STATUS_ARCHIVED)
                        <form method="POST" action="{{ route('admin.papers.restore', $paper) }}">@csrf<x-dropdown-item icon="refresh">Restore</x-dropdown-item></form>
                    @endif
                @endcan
                @can('delete', $paper)
                    <div class="my-1 border-t border-line"></div>
                    <form method="POST" action="{{ route('admin.papers.destroy', $paper) }}" x-data x-confirm="Delete this draft paper and all its questions? This cannot be undone.">
                        @csrf @method('DELETE')<x-dropdown-item icon="trash" danger>Delete paper</x-dropdown-item>
                    </form>
                @endcan
            </x-dropdown>
        </x-slot:actions>
    </x-page-header>

    {{-- Lifecycle --}}
    @if ($paper->status !== Paper::STATUS_ARCHIVED)
        <ol class="mb-6 grid grid-cols-3 gap-2 text-xs sm:text-sm" aria-label="Paper status">
            @foreach ($steps as $key => $label)
                @php($done = $loop->index < $stepIndex || $paper->status === Paper::STATUS_APPROVED)
                @php($now = $key === $paper->status)
                <li class="flex items-center gap-2 rounded-xl border px-3 py-2.5 {{ $now ? 'border-brand bg-brand-tint text-brand-dark' : ($done ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-line bg-white text-slate-500') }}">
                    <span class="grid size-6 shrink-0 place-items-center rounded-full text-xs font-semibold {{ $now ? 'bg-brand text-white' : ($done ? 'bg-emerald-600 text-white' : 'bg-slate-100') }}">
                        @if ($done && ! $now)<x-icon name="check" class="size-3.5" />@else{{ $loop->iteration }}@endif
                    </span>
                    <span class="font-medium">{{ $label }}</span>
                </li>
            @endforeach
        </ol>
    @else
        <div class="mb-6 flex items-center gap-3 rounded-xl border border-line bg-slate-50 px-4 py-3 text-sm text-slate-600">
            <x-icon name="archive" class="size-5" /> This paper is archived. It cannot be used for new examinations; existing results are unaffected.
        </div>
    @endif

    @if ($paper->review_comment && $paper->status !== Paper::STATUS_APPROVED)
        <div class="mb-6 flex gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            <x-icon name="information" class="size-5 shrink-0" />
            <div><p class="font-semibold">Reviewer's comments</p><p class="mt-0.5 whitespace-pre-line">{{ $paper->review_comment }}</p></div>
        </div>
    @endif

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="min-w-0">
            <livewire:papers.question-list :paper="$paper" />
        </div>

        <aside class="space-y-6">
            {{-- Readiness / workflow action --}}
            <div class="card overflow-hidden">
                <div class="card-header">
                    <h2 class="card-title">Readiness</h2>
                    @if ($paper->status !== Paper::STATUS_ARCHIVED)
                        @if ($errorsList->isEmpty())
                            <span class="badge-green"><x-icon name="check" class="size-3" /> Ready</span>
                        @else
                            <span class="badge-red">{{ $errorsList->count() }} to fix</span>
                        @endif
                    @endif
                </div>
                <div class="card-body space-y-4">
                    @if ($problems)
                        <ul class="space-y-2 text-sm">
                            @foreach ($problems as $p)
                                <li class="flex gap-2 {{ $p['level'] === 'error' ? 'text-red-800' : 'text-amber-800' }}">
                                    <x-icon :name="$p['level'] === 'error' ? 'x' : 'warning'" class="mt-0.5 size-4 shrink-0" />
                                    @if (isset($p['question_id']))
                                        <a href="#q-{{ $p['question_id'] }}" class="hover:underline">{{ $p['message'] }}</a>
                                    @else
                                        <span>{{ $p['message'] }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @elseif ($paper->status !== Paper::STATUS_ARCHIVED)
                        <p class="flex items-center gap-2 text-sm text-emerald-800"><x-icon name="badge-check" class="size-5" /> All checks passed.</p>
                    @endif

                    @if ($paper->status === Paper::STATUS_DRAFT)
                        @can('submit', $paper)
                            <form method="POST" action="{{ route('admin.papers.submit', $paper) }}" x-data x-confirm="Submit for review? The paper is locked while it is being reviewed.">
                                @csrf
                                <button class="btn-primary w-full" @disabled($errorsList->isNotEmpty())><x-icon name="arrow-right" class="size-4" /> Submit for review</button>
                            </form>
                            @if ($errorsList->isNotEmpty())<p class="text-xs text-slate-500">Fix the items above to submit.</p>@endif
                        @endcan
                    @elseif ($paper->status === Paper::STATUS_REVIEW)
                        @can('review', $paper)
                            <form method="POST" class="space-y-3" x-data>
                                @csrf
                                <x-textarea name="comment" label="Review comment" rows="3" help="Required when returning the paper to its author." />
                                <div class="grid grid-cols-2 gap-2">
                                    <button formaction="{{ route('admin.papers.return', $paper) }}" class="btn-secondary">Return to draft</button>
                                    <button formaction="{{ route('admin.papers.approve', $paper) }}" class="btn-success" @disabled($errorsList->isNotEmpty())
                                            x-confirm="Approve this paper? It becomes locked; later changes need a new version.">Approve</button>
                                </div>
                            </form>
                        @else
                            <p class="text-sm text-slate-600">Submitted by {{ $paper->submitter?->name ?? 'unknown' }} {{ Format::dateTime($paper->submitted_at) }}. Waiting for a reviewer.</p>
                        @endcan
                    @elseif ($paper->status === Paper::STATUS_APPROVED)
                        <p class="text-sm text-slate-600">Approved by {{ $paper->approver?->name ?? 'unknown' }} {{ Format::dateTime($paper->approved_at) }}. Approved papers cannot change; create a new version to revise it.</p>
                        @can('exams.manage')
                            <a href="{{ route('admin.exams.create', ['paper' => $paper->id]) }}" class="btn-primary w-full"><x-icon name="calendar" class="size-4" /> Schedule an examination</a>
                        @endcan
                    @endif
                    @if ($paper->status === Paper::STATUS_DRAFT && $paper->hasDeliveredAttempts())
                        <p class="text-xs text-amber-800">Candidates have already received questions from this paper, so it can no longer be edited.</p>
                    @endif
                </div>
            </div>

            {{-- Marks distribution --}}
            <div class="card">
                <div class="card-header"><h2 class="card-title">Marks</h2></div>
                <div class="card-body space-y-4 text-sm">
                    <dl class="grid grid-cols-3 gap-2 text-center">
                        <div class="rounded-lg bg-slate-50 p-2"><dt class="text-xs text-slate-500">Questions</dt><dd class="num font-display text-lg font-semibold">{{ $stats['count'] }}</dd></div>
                        <div class="rounded-lg bg-slate-50 p-2"><dt class="text-xs text-slate-500">Obtainable</dt><dd class="num font-display text-lg font-semibold">{{ Format::marks($stats['obtainable']) }}</dd></div>
                        <div class="rounded-lg p-2 {{ abs($stats['obtainable'] - (float) $paper->total_marks) < 0.001 ? 'bg-emerald-50' : 'bg-amber-50' }}">
                            <dt class="text-xs text-slate-500">Declared</dt><dd class="num font-display text-lg font-semibold">{{ Format::marks($paper->total_marks) }}</dd>
                        </div>
                    </dl>
                    @if ($stats['by_type'])
                        <div>
                            <p class="eyebrow mb-2">By type</p>
                            @php($maxMarks = max(1, collect($stats['by_type'])->max('marks')))
                            <ul class="space-y-2">
                                @foreach ($stats['by_type'] as $row)
                                    <li>
                                        <div class="flex justify-between text-xs"><span>{{ $row['label'] }} <span class="text-slate-400">× {{ $row['count'] }}</span></span><span class="num font-semibold">{{ Format::marks($row['marks']) }}</span></div>
                                        <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-brand" style="width: {{ round($row['marks'] / $maxMarks * 100) }}%"></div></div>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    @if (count($stats['by_section']) > 1 || ($stats['by_section'][0]['id'] ?? null))
                        <div>
                            <p class="eyebrow mb-2">By section</p>
                            <ul class="divide-y divide-line">
                                @foreach ($stats['by_section'] as $row)
                                    <li class="flex justify-between gap-2 py-1.5 text-xs">
                                        <span class="truncate">{{ $row['title'] }}@if ($row['pick']) <span class="text-slate-400">(answer {{ $row['pick'] }})</span>@endif</span>
                                        <span class="num shrink-0">{{ $row['count'] }} q · <strong>{{ Format::marks($row['marks']) }}</strong>@if ($row['declared'] !== null) / {{ Format::marks($row['declared']) }}@endif</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Details --}}
            <div class="card">
                <div class="card-header"><h2 class="card-title">Details</h2>@if ($editable)<a href="{{ route('admin.papers.edit', $paper) }}" class="link text-sm">Edit</a>@endif</div>
                <dl class="card-body grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                    <dt class="text-slate-500">Duration</dt><dd>{{ Format::duration($paper->duration_minutes) }}</dd>
                    <dt class="text-slate-500">Per candidate</dt><dd>{{ $paper->questions_per_candidate ? $paper->questions_per_candidate.' random questions' : 'All questions' }}</dd>
                    <dt class="text-slate-500">Shuffle</dt><dd>{{ collect(['questions' => $paper->shuffle_questions, 'options' => $paper->shuffle_options])->filter()->keys()->join(' and ') ?: 'No' }}</dd>
                    <dt class="text-slate-500">Created</dt><dd>{{ Format::dateTime($paper->created_at) }}<br><span class="text-xs text-slate-500">{{ $paper->creator?->name }}</span></dd>
                    <dt class="text-slate-500">Last change</dt><dd>{{ Format::dateTime($paper->updated_at) }}<br><span class="text-xs text-slate-500">{{ $paper->updater?->name }}</span></dd>
                    @if ($paper->parent)<dt class="text-slate-500">Based on</dt><dd><a href="{{ route('admin.papers.show', $paper->parent_id) }}" class="link">{{ $paper->parent->code }} v{{ $paper->parent->version }}</a></dd>@endif
                </dl>
                @if ($paper->description)<p class="border-t border-line px-6 py-4 text-sm text-slate-600">{{ $paper->description }}</p>@endif
            </div>

            @if ($versions->count() > 1)
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Versions</h2></div>
                    <ul class="divide-y divide-line text-sm">
                        @foreach ($versions as $v)
                            <li class="flex items-center justify-between gap-2 px-6 py-2.5 {{ $v->id === $paper->id ? 'bg-brand-tint/50' : '' }}">
                                <a href="{{ route('admin.papers.show', $v) }}" class="font-medium {{ $v->id === $paper->id ? 'text-brand-dark' : 'text-ink hover:text-brand' }}">Version {{ $v->version }}</a>
                                <span class="{{ Paper::STATUS_BADGES[$v->status] ?? 'badge-gray' }}">{{ Paper::STATUSES[$v->status] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($paper->exams->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Used in examinations</h2></div>
                    <ul class="divide-y divide-line text-sm">
                        @foreach ($paper->exams as $exam)
                            <li class="px-6 py-2.5"><a href="{{ route('admin.exams.show', $exam) }}" class="font-medium text-ink hover:text-brand">{{ $exam->title }}</a><br><span class="text-xs text-slate-500">{{ Format::dateTime($exam->starts_at) }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </aside>
    </div>

    @can('create', Paper::class)
        <x-modal name="duplicate-paper" title="Copy as a new paper">
            <form method="POST" action="{{ route('admin.papers.duplicate', $paper) }}" class="space-y-4">
                @csrf
                <p class="text-sm text-slate-600">Creates an independent draft with all sections and questions. Use <em>Create new version</em> instead to revise this paper under the same code.</p>
                <x-input name="title" label="Title" :value="$paper->title.' (copy)'" required id="dup-title" />
                <x-input name="code" label="New code" :value="old('code')" required class="font-mono" id="dup-code" />
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn-secondary" @click="show = false">Cancel</button>
                    <button class="btn-primary"><x-icon name="copy" class="size-4" /> Create copy</button>
                </div>
            </form>
        </x-modal>
        @if ($errors->has('code') || $errors->has('title'))
            <div x-data x-init="$nextTick(() => $dispatch('open-modal', 'duplicate-paper'))"></div>
        @endif
    @endcan
</x-layouts.app>
