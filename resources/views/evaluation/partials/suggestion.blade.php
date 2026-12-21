{{-- AI suggestion for one answer. It only fills in the marks field; the examiner saves the marks. --}}
@php($S = \App\Models\AiMarkSuggestion::class)
@if ($suggestion && $suggestion->isRunning() && ! $suggestion->isStalled())
    <p class="flex items-center gap-2 rounded-lg border border-line bg-white p-3 text-slate-600" role="status"><span class="spinner shrink-0"></span> Marks are being suggested and will appear here. You can mark this answer without waiting.</p>
@elseif ($suggestion?->status === $S::STATUS_READY)
    @php($unsupported = $S::unsupported($suggestion->criteria ?? [], collect($suggestion->criteria)->sum('awarded')) || (! $suggestion->criteria && $suggestion->suggested_marks > 0))
    @php($low = $suggestion->confidence < $S::LOW_CONFIDENCE)
    <section class="space-y-3 rounded-lg border border-sky-200 bg-sky-50 p-3" aria-label="AI suggestion for question {{ $aq->position }}">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="font-semibold text-ink">AI suggestion: {{ $F::marks($suggestion->suggested_marks) }} / {{ $F::marks($aq->marks) }}</p>
            <span class="{{ $low ? 'badge-amber' : 'badge-blue' }}">Confidence {{ round($suggestion->confidence * 100) }}%{{ $low ? ' – check closely' : '' }}</span>
        </div>
        @if (\App\Services\Ai\MarkingAssistant::hasUnseenMedia($aq))<p class="text-amber-900">The question or answer has a picture or attachment that the AI could not see.</p>@endif
        @if ($unsupported)<p class="font-medium text-red-800" role="alert">Some of these marks are not backed by words from the answer. Mark this answer yourself.</p>@endif
        <p class="whitespace-pre-line text-slate-700" dir="auto">{{ $suggestion->rationale }}</p>
        @if ($suggestion->criteria)
            <table class="w-full text-xs">
                <caption class="sr-only">Suggested marks by criterion</caption>
                <thead><tr class="text-left text-slate-500"><th scope="col" class="py-1 font-medium">Criterion</th><th scope="col" class="py-1 text-right font-medium">Marks</th></tr></thead>
                <tbody>
                @foreach ($suggestion->criteria as $c)
                    <tr class="border-t border-sky-200 align-top">
                        <td class="py-1 pr-3" dir="auto">{{ $c['criterion'] }}@if ($c['comment'])<span class="block text-slate-600">{{ $c['comment'] }}</span>@endif
                            @if ($c['evidence'] ?? null)<q class="block text-slate-600">{{ $c['evidence'] }}</q>@elseif ($c['awarded'] > 0)<span class="block text-red-800">Not found in the answer</span>@endif</td>
                        <td class="num py-1 text-right whitespace-nowrap">{{ $c['awarded'] === null ? '–' : $F::marks($c['awarded']) }}@if ($c['available'] !== null) / {{ $F::marks($c['available']) }}@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
        <div class="flex flex-wrap items-center gap-2">
            @unless ($unsupported)<button type="button" class="btn-secondary btn-sm" x-data
                    @click="const marks = document.getElementById('marks-{{ $aq->id }}'); marks.value = '{{ $suggestion->suggested_marks + 0 }}'; marks.focus()">Use these marks</button>@endunless
            <form method="POST" action="{{ route('evaluation.suggestions.dismiss', $suggestion) }}">@csrf<button class="btn-ghost btn-sm">Dismiss</button></form>
            <span class="text-xs text-slate-500">Not scored until you save. {{ $suggestion->provider?->name }} · {{ $suggestion->model }}</span>
        </div>
    </section>
@else
    @if ($suggestion?->status === $S::STATUS_FAILED)<p class="rounded-lg border border-red-200 bg-red-50 p-3 text-red-800">No marks could be suggested: {{ $suggestion->error }}</p>@endif
    @if ($suggestion && in_array($suggestion->status, [$S::STATUS_ACCEPTED, $S::STATUS_CHANGED], true))
        <p class="text-xs text-slate-500">AI suggested {{ $F::marks($suggestion->suggested_marks) }}; the examiner {{ $suggestion->status === $S::STATUS_ACCEPTED ? 'saved the same marks' : 'saved different marks' }}.</p>
    @endif
    @if ($aiMarking && $assistant->blockedReason($aq) === null)
        <form method="POST" action="{{ route('evaluation.suggest.answer', $aq) }}">@csrf<button class="btn-secondary btn-sm"><x-icon name="sparkles" class="size-4" /> {{ $suggestion ? 'Suggest marks again' : 'Suggest marks' }}</button></form>
    @endif
@endif
