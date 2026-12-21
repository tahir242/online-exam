@php
    use App\Models\AiPaperDraft;
    use App\Models\Question;
    use App\Services\Ai\PaperBlueprint;
    use App\Support\Format;
    $details = $draft->parameters['paper'] ?? null;
    $running = $draft->isRunning() && ! $draft->isStalled();
    $open = in_array($draft->status, [AiPaperDraft::STATUS_READY, AiPaperDraft::STATUS_FAILED], true) && $questions->isNotEmpty();
    $missing = $draft->question_count - $questions->count();
@endphp
<x-layouts.app title="Generated questions">
    <x-page-header :title="$running ? 'Generating questions' : ($questions->isEmpty() ? 'No questions generated' : ($open ? 'Review the generated questions' : 'Generated questions'))" :subtitle="$details ? $details['code'].' — '.$details['title'] : $target?->displayCode().' — '.$target?->title"
                   :back="$target ? route('admin.papers.show', $target) : route('admin.papers.index')" :back-label="$target ? 'Back to paper' : 'Papers'">
        <x-slot:meta>
            <div class="mt-2 flex flex-wrap items-center gap-2 text-sm text-slate-500">
                <span class="{{ AiPaperDraft::STATUSES[$draft->status][0] }}">{{ AiPaperDraft::STATUSES[$draft->status][1] }}</span>
                <span>{{ $draft->provider?->name ?? 'Removed provider' }} · {{ $draft->model }}</span>
                @if ($draft->output_tokens)<span>· {{ number_format($draft->input_tokens + $draft->output_tokens) }} tokens</span>@endif
            </div>
        </x-slot:meta>
        <x-slot:actions>
            @unless (in_array($draft->status, [AiPaperDraft::STATUS_APPLIED, AiPaperDraft::STATUS_DISCARDED], true))
                <form method="POST" action="{{ route('admin.papers.ai.destroy', $draft) }}" x-data x-confirm="Discard these generated questions?">@csrf @method('DELETE')<button class="btn-ghost"><x-icon name="trash" class="size-4" /> Discard</button></form>
            @endunless
        </x-slot:actions>
    </x-page-header>

    @if ($running)
        <div class="card card-body items-center space-y-4 py-12 text-center" role="status"
             x-data="{ generated: {{ $questions->count() }}, total: {{ $draft->question_count }}, waited: 0, queued: @js($draft->status === AiPaperDraft::STATUS_QUEUED),
                 async check() {
                     this.waited += 3;
                     try {
                         const r = await fetch(@js(route('admin.papers.ai.status', $draft)), { headers: { Accept: 'application/json' } });
                         if (!r.ok) return;
                         const d = await r.json();
                         this.generated = d.generated; this.queued = d.status === 'queued';
                         if (!d.running) window.location.reload();
                     } catch (e) {}
                 } }" x-init="setInterval(() => check(), 3000)">
            <p class="font-display text-lg font-semibold text-ink"><span x-text="generated">{{ $questions->count() }}</span> of {{ $draft->question_count }} questions</p>
            <div class="mx-auto h-2 w-full max-w-md overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-brand transition-all" :style="`width: ${Math.round(generated / total * 100)}%`"></div></div>
            <p class="text-sm text-slate-600" x-text="queued ? 'Waiting to start…' : 'Questions are written and checked in small groups, so the number moves in steps.'"></p>
            <p class="text-sm text-slate-600">You can leave this page and come back later: Examination papers → Generate with AI → Your recent drafts.</p>
            <p class="text-sm text-amber-800" x-show="queued && waited > 20" x-cloak>The AI service is busy or not running. If it does not start, tell your administrator.</p>
        </div>
    @else
        @if ($draft->error)<div class="mb-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">{{ $draft->error }}</div>@endif
        @if ($draft->canContinue())
            <div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                <p>@if ($questions->isEmpty())Your setup is saved. You can try again without filling it in once more. If this keeps happening, tell your administrator.@else{{ $missing }} of {{ $draft->question_count }} questions could not be generated. Try again for these, or add the others and write the rest yourself.@endif</p>
                <form method="POST" action="{{ route('admin.papers.ai.resume', $draft) }}">@csrf<button class="btn-secondary btn-sm"><x-icon name="refresh" class="size-4" /> {{ $questions->isEmpty() ? 'Try again' : 'Generate the missing questions' }}</button></form>
            </div>
        @endif
        @if ($draft->status === AiPaperDraft::STATUS_APPLIED && $draft->paper)
            <div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900"><p>These questions were added to {{ $draft->paper->displayCode() }}. Changes made there are not shown here.</p><a href="{{ route('admin.papers.show', $draft->paper) }}" class="btn-secondary btn-sm">Open the paper</a></div>
        @endif

        @if ($questions->isNotEmpty())
            <form method="POST" action="{{ route('admin.papers.ai.apply', $draft) }}" class="space-y-6"
                  x-data="{ chosen: @js($questions->reject(fn ($q) => $q['duplicate'])->pluck('slot')->map(fn ($s) => (string) $s)->values()), all: @js($questions->pluck('slot')->map(fn ($s) => (string) $s)->values()), busy: false }" @submit="busy = true">
                @csrf
                @if ($open)
                    <p class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">AI can state wrong facts and mark wrong answers as correct. Read every question and key, and clear the ones you do not want. You can edit the questions after they are added.</p>
                    @error('slots')<p class="field-error">{{ $message }}</p>@enderror
                @endif
                @unless ($canKeys)<p class="text-sm text-slate-500">Answer keys are hidden for your role.</p>@endunless
                @foreach ($questions->groupBy('section') as $index => $items)
                    @php($section = $draft->parameters['sections'][$index])
                    <section class="card">
                        <div class="card-header">
                            <div><h2 class="card-title">{{ $section['title'] ?: 'Without section' }}</h2>@if ($section['instructions'])<p class="text-sm text-slate-600">{{ $section['instructions'] }}</p>@endif</div>
                            <span class="text-xs text-slate-500">{{ $items->count() }} {{ Str::plural('question', $items->count()) }} · {{ Format::marks($items->sum('marks')) }} {{ $items->sum('marks') == 1 ? 'mark' : 'marks' }} @if ($section['pick_count']) · answer {{ $section['pick_count'] }}@endif</span>
                        </div>
                        <ol class="divide-y divide-line">
                            @foreach ($items as $q)
                                <li class="flex gap-4 px-6 py-5">
                                    @if ($open)<input type="checkbox" name="slots[]" value="{{ $q['slot'] }}" x-model="chosen" class="checkbox mt-1" aria-label="Add question {{ $q['slot'] }}">@endif
                                    <div class="min-w-0 flex-1 space-y-3">
                                        <p class="flex flex-wrap items-center gap-2 text-xs text-slate-500"><span class="font-semibold text-ink">Question {{ $q['slot'] }}</span><span>{{ Question::SHORT_TYPES[$q['type']] }} · {{ Format::marks($q['marks']) }} {{ $q['marks'] == 1 ? 'mark' : 'marks' }} @if ($q['negative_marks'])(−{{ Format::marks($q['negative_marks']) }})@endif · {{ PaperBlueprint::DIFFICULTIES[$q['difficulty']] }}{{ $q['topic'] ? ' · '.$q['topic'] : '' }}</span>
                                            @if ($q['duplicate'] && $open)<span class="badge-amber">Already in paper</span>@endif</p>
                                        <div class="prose-exam text-ink" dir="auto">@rich($q['body'])</div>
                                        @if ($q['options'])
                                            <ul class="grid gap-2 text-sm sm:grid-cols-2">
                                                @foreach ($q['options'] as $i => $o)
                                                    <li @class(['flex gap-2 rounded-lg border px-3 py-2', 'border-emerald-200 bg-emerald-50 text-emerald-900' => $canKeys && $o['is_correct'], 'border-line' => ! ($canKeys && $o['is_correct'])])><span>{{ Question::LETTERS[$i] }}.</span><div class="prose-exam prose-exam-inline min-w-0 flex-1" dir="auto">@rich($o['body'])</div>@if ($canKeys && $o['is_correct'])<span class="text-xs font-semibold">Correct</span>@endif</li>
                                                @endforeach
                                            </ul>
                                        @endif
                                        @if ($canKeys)
                                            <dl class="space-y-2 text-sm text-slate-700">
                                                @if ($q['expected_answer'])<div><dt class="label">Expected answer</dt><dd class="whitespace-pre-line" dir="auto">{{ $q['expected_answer'] }}</dd></div>@endif
                                                @foreach (['model_answer' => 'Model answer', 'marking_scheme' => 'Marking scheme', 'explanation' => 'Explanation'] as $field => $label)
                                                    @if ($q[$field])<div><dt class="label">{{ $label }}</dt><dd class="prose-exam prose-exam-sm" dir="auto">@rich($q[$field])</dd></div>@endif
                                                @endforeach
                                                @if ($q['evaluation_criteria'])<div><dt class="label">Evaluation criteria</dt><dd class="whitespace-pre-line" dir="auto">{{ $q['evaluation_criteria'] }}</dd></div>@endif
                                            </dl>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </section>
                @endforeach
                @if ($open)
                    <div class="card card-body sticky bottom-0 z-10 flex flex-wrap items-center justify-between gap-3 py-4 shadow-lg">
                        <div class="min-w-0 flex-1 basis-64 text-sm text-slate-600">
                        <p><span class="num font-semibold" x-text="chosen.length"></span> of {{ $questions->count() }} selected.
                            <button type="button" class="link" x-text="chosen.length === all.length ? 'Clear all' : 'Select all'" @click="chosen = chosen.length === all.length ? [] : [...all]"></button></p>
                        <p class="mt-1" x-show="chosen.length < {{ $draft->question_count }}" @if ($missing <= 0) x-cloak @endif>You planned {{ $draft->question_count }}. Write the others yourself in the paper afterwards.</p>
                        <p class="mt-1 max-sm:hidden">{{ $target ? 'They are added to the draft paper.' : 'A draft paper is created; it still needs review and approval.' }}</p>
                        </div>
                        <button class="btn-primary" :disabled="busy || chosen.length === 0"><span x-show="busy" x-cloak class="spinner"></span> {{ $target ? 'Add to paper' : 'Create draft paper' }}</button>
                    </div>
                @endif
            </form>
        @endif

        <details class="card card-body mt-6 text-sm"><summary class="cursor-pointer font-medium">Instructions given to the AI</summary><p class="mt-3 whitespace-pre-line text-slate-700" dir="auto">{{ $draft->prompt }}</p></details>
    @endif
</x-layouts.app>
