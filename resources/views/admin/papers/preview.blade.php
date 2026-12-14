@php
    use App\Models\Paper;
    use App\Models\Question;
    use App\Support\Format;
    $settings = app(\App\Services\SettingsService::class);
    $n = 0;
@endphp
<x-layouts.app :title="'Preview · '.$paper->code">
    <div class="no-print">
        <x-page-header title="Paper preview" :subtitle="$showKeys ? 'Answer keys are shown. This view is recorded in the audit log.' : 'As candidates will see it, with every question and in authoring order.'"
                       :back="route('admin.papers.show', $paper)" back-label="Back to paper">
            <x-slot:actions>
                @if ($canKeys)
                    <a href="{{ route('admin.papers.preview', [$paper, 'keys' => $showKeys ? 0 : 1]) }}" class="btn-secondary">
                        <x-icon :name="$showKeys ? 'eye' : 'key'" class="size-4" /> {{ $showKeys ? 'Hide answer keys' : 'Show answer keys' }}
                    </a>
                @endif
                <button type="button" class="btn-primary" onclick="window.print()"><x-icon name="printer" class="size-4" /> Print</button>
            </x-slot:actions>
        </x-page-header>
    </div>

    <article class="mx-auto max-w-4xl rounded-card border border-line bg-white px-6 py-8 shadow-card sm:px-12 sm:py-10 print:max-w-none print:border-0 print:p-0 print:shadow-none">
        <header class="border-b-2 border-ink pb-5 text-center">
            <p class="eyebrow">{{ $settings->get('general.organization') ?: config('app.name') }}</p>
            <h1 class="mt-2 font-display text-2xl font-bold text-ink">{{ $paper->title }}</h1>
            @if ($paper->course)<p class="mt-1 text-sm text-slate-600">{{ $paper->course->label() }}</p>@endif
            <div class="mt-4 flex flex-wrap justify-center gap-x-6 gap-y-1 text-sm text-slate-700">
                <span><strong>Code:</strong> {{ $paper->code }} v{{ $paper->version }}</span>
                <span><strong>Time:</strong> {{ Format::duration($paper->duration_minutes) }}</span>
                <span><strong>Total marks:</strong> {{ Format::marks($paper->total_marks) }}</span>
            </div>
            @if ($showKeys)<p class="mt-3 inline-block rounded bg-red-600 px-3 py-1 text-xs font-bold tracking-wider text-white uppercase">Confidential — contains answer keys</p>@endif
        </header>

        @if ($paper->instructions)
            <section class="mt-6 rounded-lg border border-line bg-slate-50 p-4 print:bg-white">
                <h2 class="eyebrow mb-2">Instructions</h2>
                <div class="prose-exam prose-exam-sm">@rich($paper->instructions)</div>
            </section>
        @endif

        @forelse ($groups as $sectionId => $questions)
            @php($section = $sectionId ? $paper->sections->firstWhere('id', $sectionId) : null)
            @if ($section)
                <div class="mt-8 border-b border-line pb-2">
                    <h2 class="font-display text-lg font-semibold text-ink">{{ $section->title }}</h2>
                    @if ($section->instructions || $section->pick_count)
                        <p class="text-sm text-slate-600">{{ $section->instructions }}@if ($section->pick_count) Answer {{ $section->pick_count }} of {{ $questions->count() }} questions.@endif</p>
                    @endif
                </div>
            @endif
            <ol class="mt-5 space-y-6">
                @foreach ($questions as $q)
                    @php($n++)
                    <li class="break-inside-avoid">
                        <div class="flex gap-3">
                            <span class="font-display font-semibold text-ink">{{ $n }}.</span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-start justify-between gap-4">
                                    <div class="prose-exam min-w-0 flex-1">{!! $q->body !!}</div>
                                    <span class="num shrink-0 text-sm text-slate-500">[{{ Format::marks($q->marks) }}]</span>
                                </div>
                                @if ($q->attachment_path)<p class="mt-2 text-xs text-slate-500"><x-icon name="paper-clip" class="inline size-3.5" /> Attachment provided on screen</p>@endif
                                @if ($q->isObjective())
                                    <ol class="mt-3 grid gap-x-6 gap-y-1.5 sm:grid-cols-2">
                                        @foreach ($q->options as $o)
                                            <li class="flex gap-2 text-[0.95rem] {{ $showKeys && $o->is_correct ? 'font-semibold text-emerald-800' : '' }}">
                                                <span>({{ strtolower(Question::LETTERS[$loop->index] ?? '?') }})</span>
                                                <div class="prose-exam prose-exam-inline min-w-0 flex-1 {{ $showKeys && $o->is_correct ? 'text-emerald-800' : '' }}">{!! $o->body !!}</div>
                                                @if ($showKeys && $o->is_correct)<x-icon name="check" class="size-4 text-emerald-700" />@endif
                                            </li>
                                        @endforeach
                                    </ol>
                                    @if ($q->type === Question::TYPE_MCQ_MULTIPLE)<p class="mt-1 text-xs text-slate-500">Select all that apply.</p>@endif
                                @elseif (! $showKeys)
                                    <div class="mt-3 rounded border border-dashed border-slate-300 {{ $q->type === Question::TYPE_LONG ? 'h-40' : 'h-16' }}"></div>
                                @endif
                                @if ($showKeys)
                                    <div class="mt-3 space-y-1.5 rounded-lg border border-emerald-200 bg-emerald-50/60 p-3 text-sm">
                                        @if ($q->isObjective())
                                            <p><strong>Answer:</strong> {{ $q->correctLetters() ?: '—' }}@if ((float) $q->negative_marks > 0) · −{{ Format::marks($q->negative_marks) }} if wrong @endif</p>
                                        @else
                                            @if ($q->expected_answer)<p><strong>Expected answer:</strong> {{ $q->expected_answer }}</p>@endif
                                            @if ($q->model_answer)<div><strong>Model answer</strong><div class="prose-exam prose-exam-sm">{!! $q->model_answer !!}</div></div>@endif
                                            @if ($q->marking_scheme)<div><strong>Marking scheme</strong><div class="prose-exam prose-exam-sm">{!! $q->marking_scheme !!}</div></div>@endif
                                            @if ($q->evaluation_criteria)<p><strong>Criteria:</strong> {{ $q->evaluation_criteria }}</p>@endif
                                        @endif
                                        @if ($q->explanation)<div><strong>Explanation</strong><div class="prose-exam prose-exam-sm">{!! $q->explanation !!}</div></div>@endif
                                    </div>
                                @endif
                            </div>
                        </div>
                    </li>
                @endforeach
            </ol>
        @empty
            <x-empty title="No questions yet" icon="document" />
        @endforelse

        <footer class="mt-10 border-t border-line pt-3 text-center text-xs text-slate-400">{{ $paper->code }} v{{ $paper->version }} · {{ Paper::STATUSES[$paper->status] ?? '' }} · printed {{ Format::dateTime(now()) }}</footer>
    </article>
</x-layouts.app>
