@php($F = \App\Support\Format::class)
@php($labels = \App\Models\ExamAttempt::RESULT_STATUSES)
<x-layouts.app :title="'Result – '.$attempt->user->name">
    <a href="{{ route('results.exam', $attempt->exam) }}" class="mb-1 inline-flex items-center gap-1 text-sm text-slate-600 hover:text-ink"><x-icon name="arrow-left" class="size-4" /> {{ $attempt->exam->title }}</a>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">{{ $attempt->user->name }} <span class="text-base font-normal text-slate-500">{{ $attempt->user->username }}</span></h1>
            <p class="muted">{{ $labels[$attempt->result_status] }} · score {{ $F::marks($attempt->score) }} / {{ $F::marks($attempt->max_score) }} ({{ $F::marks($attempt->percentage) }}%)
                @if ($attempt->passed !== null) · <span class="{{ $attempt->passed ? 'text-emerald-700' : 'text-red-700' }} font-semibold">{{ $attempt->passed ? 'Pass' : 'Fail' }}</span>@endif</p>
            @if ($attempt->result_note)<p class="text-sm text-slate-600">Note: {{ $attempt->result_note }}</p>@endif
        </div>
        <div class="flex flex-wrap gap-2">
            @can('monitor', $attempt)<a href="{{ route('monitoring.attempt', $attempt) }}" class="btn-secondary">Activity log</a>@endcan
            @can('evaluation.perform')<a href="{{ route('evaluation.attempt', $attempt) }}" class="btn-secondary">Marking</a>@endcan
            <button type="button" onclick="window.print()" class="btn-secondary">Print</button>
        </div>
    </div>
    <form method="POST" action="{{ route('results.action', $attempt) }}" class="card card-body no-print mb-6 flex flex-wrap items-end gap-3">
        @csrf
        <x-input name="note" label="Note (optional)" maxlength="500" class="min-w-64 flex-1" />
        {{-- Only actions that would succeed; the reason is shown for ones that apply to this status but are blocked. --}}
        @php($resultService = app(\App\Services\Exam\ResultService::class))
        @php($blocked = [])
        @foreach (\App\Services\Exam\ResultService::TRANSITIONS as $action => [$from, $to, $perm])
            @if (in_array($attempt->result_status, $from, true) && auth()->user()->can($perm))
                @if ($reason = $resultService->blockedReason($attempt, $action))
                    @php($blocked[$reason][] = ['verify' => 'Verify', 'approve' => 'Approve', 'publish' => 'Publish', 'withhold' => 'Withhold', 'reopen' => 'Re-open'][$action])
                @else
                    <button name="action" value="{{ $action }}" class="{{ $action === 'publish' ? 'btn-success' : ($action === 'withhold' ? 'btn-danger' : 'btn-secondary') }}" x-data x-confirm="{{ ucfirst($action) }} this result?">{{ ['verify' => 'Verify', 'approve' => 'Approve', 'publish' => 'Publish', 'withhold' => 'Withhold', 'reopen' => 'Re-open for changes'][$action] }}</button>
                @endif
            @endif
        @endforeach
        @foreach ($blocked as $reason => $labels)
            <p class="w-full text-sm text-slate-600" data-testid="blocked-action"><span class="font-medium">{{ implode(', ', $labels) }} not available:</span> {{ $reason }}</p>
        @endforeach
    </form>
    <div class="mb-6 grid gap-4 sm:grid-cols-4">
        <x-stat label="Correct" :value="$attempt->correct_count ?? 0" tone="green" icon="check" />
        <x-stat label="Incorrect" :value="$attempt->incorrect_count ?? 0" tone="red" icon="x" />
        <x-stat label="Not answered" :value="$attempt->unanswered_count ?? 0" tone="gray" icon="inbox" />
        <x-stat label="Violations" :value="$attempt->violation_count" tone="amber" icon="warning" :hint="$attempt->submit_reason ? 'submission: '.(\App\Models\ExamAttempt::SUBMIT_REASONS[$attempt->submit_reason] ?? str_replace('_', ' ', $attempt->submit_reason)) : null" />
    </div>
    @include('results.answers', ['showKey' => true])
</x-layouts.app>
