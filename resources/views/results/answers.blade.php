    <div class="space-y-4">
        @foreach ($attempt->attemptQuestions->sortBy('position') as $aq)
            @php($q = $aq->question)
            @php($selected = array_map('intval', $aq->selected_option_ids ?? []))
            @php($order = $aq->option_order ?: $q->options->pluck('id')->all())
            @php($options = collect($order)->map(fn ($id) => $q->options->firstWhere('id', $id))->filter()->values())
            <div class="card break-inside-avoid">
                <div class="card-header">
                    <span class="font-display font-semibold">Question {{ $aq->position }}</span>
                    <span class="flex items-center gap-2 text-sm">
                        @if ($aq->isUnsavedReview())<span class="badge-blue">Marked for review, not saved – not scored</span>
                        @elseif ($aq->awarded_marks === null && $aq->isAnswered())<span class="badge-amber">Awaiting marking</span>
                        @elseif ($aq->is_correct === true)<span class="badge-green">Correct</span>
                        @elseif ($aq->is_correct === false)<span class="badge-red">Incorrect</span>
                        @elseif (! $aq->isAnswered())<span class="badge-gray">Not answered</span>@endif
                        <span class="num font-semibold">{{ $aq->awarded_marks === null ? '—' : \App\Support\Format::marks($aq->awarded_marks) }} / {{ \App\Support\Format::marks($aq->marks) }}</span>
                    </span>
                </div>
                <div class="card-body space-y-3">
                    <div class="prose-exam text-ink" dir="auto">@rich($q->body)</div>
                    @if ($q->isObjective())
                        <ul class="space-y-1.5">
                            @foreach ($options as $i => $opt)
                                @php($chosen = in_array($opt->id, $selected, true))
                                @php($right = $showKey && $opt->is_correct)
                                <li @class(['flex items-start gap-3 rounded-lg border px-3 py-2 text-sm',
                                    'border-emerald-300 bg-emerald-50' => $right,
                                    'border-red-300 bg-red-50' => $chosen && $showKey && ! $opt->is_correct,
                                    'border-brand/40 bg-brand-tint' => $chosen && ! $showKey,
                                    'border-line' => ! $chosen && ! $right])>
                                    <span class="font-semibold">{{ chr(65 + $i) }}.</span>
                                    <span class="prose-exam flex-1" dir="auto">@rich($opt->body)</span>
                                    @if ($chosen)<span class="text-xs font-semibold text-slate-600">Selected</span>@endif
                                    @if ($right)<span class="text-xs font-semibold text-emerald-700">Correct answer</span>@endif
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <div class="prose-exam rounded-lg border border-line bg-slate-50 p-3 text-sm" dir="auto">{!! $aq->answer_text ? \App\Support\RichText::clean($aq->answer_text) : e('No answer given.') !!}</div>
                        @if ($showKey && $q->expected_answer)
                            <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm"><p class="text-xs font-semibold text-emerald-800">Model answer</p><p class="whitespace-pre-line" dir="auto">{{ $q->expected_answer }}</p>@if ($q->model_answer)<div class="prose-exam mt-2" dir="auto">@rich($q->model_answer)</div>@endif</div>
                        @endif
                    @endif
                    @if ($aq->examiner_comment)<p class="text-sm text-slate-600"><span class="font-semibold">Examiner comment:</span> {{ $aq->examiner_comment }}</p>@endif
                    @if ($showKey && $q->explanation)<p class="text-sm text-slate-600"><span class="font-semibold">Explanation:</span></p><div class="prose-exam text-sm text-slate-600" dir="auto">@rich($q->explanation)</div>@endif
                </div>
            </div>
        @endforeach
    </div>
