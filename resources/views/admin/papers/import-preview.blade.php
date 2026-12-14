@php
    use App\Models\Question;
    use App\Support\Format;
    $questions = collect($data['questions'] ?? []);
    $errors_ = collect($data['errors'] ?? []);
    $duplicates = $questions->whereNotNull('duplicate');
    $result = $data['result'] ?? null;
    $canKeys = auth()->user()->can('papers.keys');
    $done = $transfer->status === 'completed';
@endphp
<x-layouts.app title="Import preview">
    <x-page-header :title="$done ? 'Import complete' : 'Check the import'" :subtitle="$transfer->original_name"
                   :back="$target ? route('admin.papers.show', $target) : route('admin.papers.import')" :back-label="$target ? 'Back to paper' : 'Import'" />

    @if ($done && $result)
        <div class="card mb-6 overflow-hidden">
            <div class="flex flex-col items-center gap-3 bg-emerald-50/60 px-6 py-8 text-center">
                <svg class="check-draw size-14 text-emerald-600" viewBox="0 0 52 52" fill="none" stroke="currentColor" stroke-width="3" aria-hidden="true">
                    <circle cx="26" cy="26" r="24" stroke-opacity=".25" /><path d="M15 27l7 7 15-16" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
                <p class="font-display text-lg font-semibold text-ink">{{ $result['imported'] }} question(s) imported{{ $target ? ' into '.$target->code.' v'.$target->version : '' }}</p>
                <dl class="flex flex-wrap justify-center gap-x-6 gap-y-1 text-sm text-slate-600">
                    @if ($result['removed'])<div><dt class="inline">Replaced:</dt> <dd class="inline font-semibold">{{ $result['removed'] }} previous question(s)</dd></div>@endif
                    @if ($result['skipped'])<div><dt class="inline">Skipped duplicates:</dt> <dd class="inline font-semibold">{{ $result['skipped'] }}</dd></div>@endif
                    @if ($result['created_sections'])<div><dt class="inline">New sections:</dt> <dd class="inline font-semibold">{{ $result['created_sections'] }}</dd></div>@endif
                    <div><dt class="inline">Completed:</dt> <dd class="inline">{{ Format::dateTime($transfer->completed_at) }}</dd></div>
                </dl>
                @if ($target)<a href="{{ route('admin.papers.show', $target) }}" class="btn-primary mt-2">Open the paper <x-icon name="arrow-right" class="size-4" /></a>@endif
            </div>
        </div>
    @elseif ($transfer->status === 'failed')
        <div class="mb-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">{{ $transfer->error }}</div>
    @endif

    @unless ($done)
        <div class="mb-6 grid gap-4 sm:grid-cols-4">
            <x-stat label="Questions" :value="$questions->count()" icon="document" />
            <x-stat label="Marks" :value="Format::marks($data['question_marks'] ?? 0)" icon="chart" tone="blue" />
            <x-stat label="Errors" :value="$errors_->count()" icon="warning" :tone="$errors_->isEmpty() ? 'green' : 'red'" />
            <x-stat label="Duplicates" :value="$duplicates->count()" icon="copy" :tone="$duplicates->isEmpty() ? 'gray' : 'amber'" />
        </div>
    @endunless

    @if ($errors_->isNotEmpty())
        <div class="card mb-6 border-red-200">
            <div class="card-header bg-red-50/60">
                <h2 class="card-title text-red-800">{{ $errors_->count() }} problem(s) — nothing can be imported until they are fixed</h2>
                <a href="{{ route('admin.papers.import', array_filter(['paper' => $target?->id])) }}" class="btn-secondary btn-sm"><x-icon name="upload" class="size-4" /> Upload corrected file</a>
            </div>
            <div class="table-wrap max-h-96 overflow-y-auto">
                <table class="table">
                    <thead><tr><th>Sheet</th><th>Row</th><th>Problem</th></tr></thead>
                    <tbody>
                    @foreach ($errors_ as $e)
                        <tr><td>{{ $e['sheet'] }}</td><td class="num">{{ $e['line'] ?? '—' }}</td><td class="text-red-800">{{ $e['message'] }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if (! $target && ! empty($data['paper']) && ! $done)
        <div class="card mb-6">
            <div class="card-header"><h2 class="card-title">New paper</h2><span class="badge-gray">Created as draft</span></div>
            <dl class="card-body grid gap-x-6 gap-y-2 text-sm sm:grid-cols-3">
                <div><dt class="text-slate-500">Title</dt><dd class="font-medium">{{ $data['paper']['title'] ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">Code</dt><dd class="font-mono">{{ $data['paper']['code'] ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">Course</dt><dd>{{ $data['paper']['course_code'] ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">Duration</dt><dd>{{ ($data['paper']['duration_minutes'] ?? '') !== '' ? Format::duration((int) $data['paper']['duration_minutes']) : '60 min (default)' }}</dd></div>
                <div><dt class="text-slate-500">Total marks</dt><dd>{{ ($data['paper']['total_marks'] ?? '') !== '' ? $data['paper']['total_marks'] : Format::marks($data['question_marks'] ?? 0).' (sum of questions)' }}</dd></div>
                <div><dt class="text-slate-500">Sections</dt><dd>{{ count($data['sections'] ?? []) ?: 'None' }}</dd></div>
            </dl>
        </div>
    @endif

    @if ($questions->isNotEmpty() && ! $done)
        <div class="card mb-6">
            <div class="card-header">
                <h2 class="card-title">Questions in the file</h2>
                @unless ($canKeys)<span class="text-xs text-slate-500">Answer keys are hidden for your role.</span>@endunless
            </div>
            <div class="table-wrap max-h-[32rem] overflow-y-auto">
                <table class="table">
                    <thead class="sticky top-0 z-10"><tr><th>Row</th><th>Type</th><th>Question</th><th class="text-right">Marks</th><th>Section</th><th>Answer</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($questions as $q)
                        <tr class="{{ ! $q['valid'] ? 'bg-red-50/60' : ($q['duplicate'] ? 'bg-amber-50/60' : '') }}">
                            <td class="num text-slate-500">{{ $q['line'] }}</td>
                            <td class="whitespace-nowrap">{{ Question::SHORT_TYPES[$q['type']] ?? '?' }}</td>
                            <td class="max-w-md"><p class="line-clamp-2">{{ str(html_entity_decode(strip_tags((string) $q['body'])))->squish()->limit(200) }}</p>
                                @if ($q['options'])<p class="mt-0.5 text-xs text-slate-500">{{ count($q['options']) }} options</p>@endif</td>
                            <td class="num text-right">{{ $q['marks'] !== null ? Format::marks($q['marks']) : '—' }}</td>
                            <td class="text-xs">{{ $q['section'] ? (($data['sections'][$q['section']]['title'] ?? $q['section'])) : '—' }}</td>
                            <td class="text-xs">
                                @if (! $canKeys)<span class="text-slate-400">hidden</span>
                                @elseif ($q['options'])
                                    {{ collect($q['options'])->values()->filter(fn ($o) => $o['is_correct'])->keys()->map(fn ($i) => Question::LETTERS[$i])->join(', ') ?: '—' }}
                                @else
                                    {{ $q['expected_answer'] || $q['model_answer'] || $q['marking_scheme'] ? 'Provided' : '—' }}
                                @endif
                            </td>
                            <td class="text-right">
                                @if (! $q['valid'])<span class="badge-red">Error</span>
                                @elseif ($q['duplicate'] === 'paper')<span class="badge-amber" title="The paper already has a question with the same text">Already in paper</span>
                                @elseif ($q['duplicate'] === 'file')<span class="badge-amber" title="Repeated earlier in this file">Repeated</span>
                                @else<span class="badge-green">OK</span>@endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($transfer->status === 'previewed' && $errors_->isEmpty())
        <form method="POST" action="{{ route('admin.papers.import.process', $transfer) }}" class="card card-body space-y-5"
              x-data="{ mode: '{{ old('mode', 'append') }}', busy: false }" @submit="busy = true">
            @csrf
            <h2 class="card-title">Confirm</h2>
            @if ($target)
                <fieldset>
                    <legend class="label">The paper already has {{ $existingCount }} question(s). What should happen to them?</legend>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label class="flex cursor-pointer gap-3 rounded-xl border p-3 text-sm" :class="mode === 'append' ? 'border-brand bg-brand-tint' : 'border-line'">
                            <input type="radio" name="mode" value="append" x-model="mode" class="mt-0.5"> <span><strong>Keep them</strong> and add the imported questions after them.</span>
                        </label>
                        <label class="flex cursor-pointer gap-3 rounded-xl border p-3 text-sm" :class="mode === 'replace' ? 'border-red-400 bg-red-50' : 'border-line'">
                            <input type="radio" name="mode" value="replace" x-model="mode" class="mt-0.5" @disabled($existingCount === 0)> <span><strong>Replace them.</strong> All {{ $existingCount }} existing question(s) are deleted.</span>
                        </label>
                    </div>
                    <label x-show="mode === 'replace'" x-cloak class="mt-3 flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-900">
                        <input type="checkbox" name="confirm_replace" value="1" class="checkbox mt-0.5"> I understand that the existing questions of this paper will be permanently replaced.
                    </label>
                    @error('confirm_replace')<p class="field-error">{{ $message }}</p>@enderror
                </fieldset>
            @endif
            @if ($duplicates->isNotEmpty())
                <fieldset>
                    <legend class="label">{{ $duplicates->count() }} question(s) look like duplicates (same type and text).</legend>
                    <div class="flex flex-wrap gap-4 text-sm">
                        <label class="flex items-center gap-2"><input type="radio" name="duplicates" value="skip" checked> Skip them</label>
                        <label class="flex items-center gap-2"><input type="radio" name="duplicates" value="import"> Import them anyway</label>
                    </div>
                </fieldset>
            @endif
            <div class="flex flex-wrap items-center justify-end gap-2 border-t border-line pt-4">
                <a href="{{ route('admin.papers.import', array_filter(['paper' => $target?->id])) }}" class="btn-secondary">Upload a different file</a>
                <button class="btn-primary" :disabled="busy"><span x-show="busy" class="spinner"></span> {{ $target ? 'Import questions' : 'Create paper' }}</button>
            </div>
        </form>
    @endif
</x-layouts.app>
