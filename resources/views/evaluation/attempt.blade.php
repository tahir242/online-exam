@php($F = \App\Support\Format::class)
<x-layouts.app :title="'Marking – '.$attempt->user->name">
    <a href="{{ route('evaluation.exam', $attempt->exam) }}" class="mb-1 inline-flex items-center gap-1 text-sm text-slate-600 hover:text-ink"><x-icon name="arrow-left" class="size-4" /> {{ $attempt->exam->title }}</a>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">{{ $attempt->user->name }} <span class="text-base font-normal text-slate-500">{{ $attempt->user->username }}</span></h1>
            <p class="muted">Score {{ $F::marks($attempt->score) }} / {{ $F::marks($attempt->max_score) }} · {{ $attempt->pending_evaluation_count }} unmarked · {{ \App\Models\ExamAttempt::RESULT_STATUSES[$attempt->result_status] }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($aiMarking && ! $locked && $attempt->attemptQuestions->contains(fn ($aq) => $aq->awarded_marks === null && $assistant->blockedReason($aq) === null && ! ($aq->aiSuggestion?->matches($aq) && ($aq->aiSuggestion->isRunning() || $aq->aiSuggestion->status === \App\Models\AiMarkSuggestion::STATUS_READY))))
                <form method="POST" action="{{ route('evaluation.suggest.attempt', $attempt) }}">@csrf<button class="btn-secondary"><x-icon name="sparkles" class="size-4" /> Suggest marks</button></form>
            @endif
            <a href="?pending={{ $onlyPending ? 0 : 1 }}" class="btn-secondary">{{ $onlyPending ? 'Show all answers' : 'Show only answers needing marks' }}</a>
            @if ($nextId)<a href="{{ route('evaluation.attempt', $nextId) }}" class="btn-primary">Next candidate <x-icon name="arrow-right" class="size-4" /></a>@endif
        </div>
    </div>
    @if ($locked)<div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">This result is approved or published. Marks cannot be changed unless the result is re-opened on the Results page.</div>@endif
    <div class="space-y-4" x-data="liveRefresh">
        @foreach ($attempt->attemptQuestions as $aq)
            @php($q = $aq->question)
            @php($needs = $aq->awarded_marks === null)
            @continue($onlyPending && ! $needs)
            <div id="q{{ $aq->position }}" @class(['card', 'border-amber-300' => $needs])>
                <div class="card-header">
                    <span class="font-display font-semibold">Question {{ $aq->position }} <span class="text-xs font-normal text-slate-500">· {{ \App\Models\Question::TYPES[$q->type] }} · max {{ $F::marks($aq->marks) }}</span></span>
                    @if ($needs)<span class="badge-amber">Needs marks</span>@elseif ($aq->isUnsavedReview())<span class="badge-blue">Not saved · 0 / {{ $F::marks($aq->marks) }}</span>@else<span class="badge-green">{{ $F::marks($aq->awarded_marks) }} / {{ $F::marks($aq->marks) }}</span>@endif
                </div>
                <div class="card-body grid gap-6 lg:grid-cols-2">
                    <div class="space-y-3">
                        <div class="prose-exam text-ink" dir="auto">@rich($q->body)</div>
                        @if ($q->isObjective())
                            @php($sel = array_map('intval', $aq->selected_option_ids ?? []))
                            <ul class="space-y-1 text-sm">
                                @foreach (collect($aq->option_order ?: $q->options->pluck('id'))->map(fn ($id) => $q->options->firstWhere('id', $id))->filter()->values() as $i => $o)
                                    <li @class(['rounded border px-2 py-1', 'border-brand bg-brand-tint' => in_array($o->id, $sel, true), 'border-line' => ! in_array($o->id, $sel, true)])>{{ chr(65 + $i) }}. <span dir="auto" class="prose-exam inline-block align-top">@rich($o->body)</span>@if (in_array($o->id, $sel, true)) <strong>← selected</strong>@endif @if ($o->is_correct) <span class="text-emerald-700">(key)</span>@endif</li>
                                @endforeach
                            </ul>
                        @else
                            <div class="prose-exam rounded-lg border border-line bg-slate-50 p-3 text-sm" dir="auto">{!! $aq->answer_text ? \App\Support\RichText::clean($aq->answer_text) : e('No answer given.') !!}</div>
                            @if ($aq->answer_text)<p class="text-xs text-slate-500">{{ str_word_count(\App\Support\RichText::toText($aq->answer_text)) }} words</p>@endif
                        @endif
                    </div>
                    <div class="space-y-3 text-sm">
                        @foreach (['Expected answer' => [$q->expected_answer, false], 'Model answer' => [$q->model_answer, true], 'Marking scheme' => [$q->marking_scheme, true], 'Evaluation criteria' => [$q->evaluation_criteria, false]] as $label => [$txt, $rich])
                            @if ($txt)<div><p class="label">{{ $label }}</p>@if ($rich)<div class="prose-exam text-slate-700" dir="auto">@rich($txt)</div>@else<p class="whitespace-pre-line text-slate-700" dir="auto">{{ $txt }}</p>@endif</div>@endif
                        @endforeach
                        @if (! $locked && $aq->isScorable())
                            @php($suggestion = $aq->aiSuggestion?->matches($aq) ? $aq->aiSuggestion : null)
                            <div id="suggestion-{{ $aq->id }}" class="space-y-3" data-live @if ($suggestion?->isRunning() && ! $suggestion->isStalled()) data-running @endif>
                                @include('evaluation.partials.suggestion')
                                {{-- Belongs to the marks form; kept here so that it arrives together with the suggestion. --}}
                                @if ($suggestion?->status === \App\Models\AiMarkSuggestion::STATUS_READY)<input type="hidden" form="mark-{{ $aq->id }}" name="suggestion_id" value="{{ $suggestion->id }}">@endif
                            </div>
                            <form id="mark-{{ $aq->id }}" method="POST" action="{{ route('evaluation.mark', $aq) }}" class="space-y-2 rounded-lg bg-slate-50 p-3">
                                @csrf @method('PUT')
                                <div class="flex items-end gap-2">
                                    <x-input name="marks" type="number" step="0.25" min="0" :max="(float) $aq->marks" label="Marks" :value="$aq->awarded_marks !== null ? $aq->awarded_marks + 0 : ''" :required="true" class="w-32" :id="'marks-'.$aq->id" />
                                    @unless ($q->allow_partial_marks || $q->isObjective())<span class="pb-2 text-xs text-slate-500">0 or {{ $F::marks($aq->marks) }} only</span>@endunless
                                </div>
                                <x-textarea name="comment" label="Comment (visible to the candidate on a reviewed answer sheet)" :value="$aq->examiner_comment" rows="2" />
                                <button class="btn-primary btn-sm">Save marks</button>
                            </form>
                        @elseif ($aq->isUnsavedReview())
                            <p class="rounded-lg bg-sky-50 p-3 text-sky-900">Left <strong>marked for review</strong> and never saved by the candidate – not scored (0), as the examination rules state.</p>
                        @elseif (! $aq->isAnswered())
                            <p class="text-slate-500">Not answered – scored 0 automatically.</p>
                        @endif
                        @if ($aq->evaluations->isNotEmpty())
                            <details class="text-xs text-slate-600"><summary class="cursor-pointer">History ({{ $aq->evaluations->count() }})</summary>
                                <ul class="mt-1 space-y-1">@foreach ($aq->evaluations as $ev)<li>@dt($ev->created_at) · {{ $ev->evaluator?->name ?? 'System' }} · {{ $ev->stage }}: {{ $F::marks($ev->previous_marks) }} → {{ $F::marks($ev->awarded_marks) }}{{ $ev->comment ? ' – '.$ev->comment : '' }}</li>@endforeach</ul></details>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</x-layouts.app>
