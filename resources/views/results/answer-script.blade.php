{{-- Shared answer sheet. $showKey: reveal correct options (staff, or students after publication when review is allowed). --}}
<x-dynamic-component :component="'layouts.'.($layout ?? 'app')" title="Answer sheet">
    <div class="no-print mb-4 flex flex-wrap items-center justify-between gap-2">
        <div>
            <h1 class="page-title">Answer sheet</h1>
            <p class="muted">{{ $attempt->exam->title }} · {{ $attempt->user->name }} ({{ $attempt->user->username }})</p>
        </div>
        <button type="button" onclick="window.print()" class="btn-secondary"><x-icon name="download" class="size-4" /> Print</button>
    </div>
    @include('results.answers')
</x-dynamic-component>
