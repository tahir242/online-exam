@php use App\Support\Format; @endphp
<x-layouts.guest title="Verify a result">
    <h1 class="page-title">Verify a result</h1>
    <p class="mt-1 text-sm text-slate-500">Enter the verification code printed on the result card.</p>
    <form method="GET" class="mt-6 flex gap-2">
        <label for="code" class="sr-only">Verification code</label>
        <input id="code" name="code" value="{{ $code }}" class="input font-mono tracking-widest uppercase" placeholder="XXXX-XXXX-XXXX" maxlength="20" autocomplete="off" required autofocus>
        <button class="btn-primary">Check</button>
    </form>

    @if ($searched)
        @if ($attempt)
            <div class="mt-6 overflow-hidden rounded-card border border-emerald-200 bg-white shadow-card animate-pop">
                <div class="flex items-center gap-3 bg-emerald-50 px-5 py-3 text-emerald-800">
                    <x-icon name="badge-check" class="size-6" /><p class="font-semibold">Genuine published result</p>
                </div>
                <dl class="divide-y divide-line text-sm">
                    @foreach (['Candidate' => $attempt->user?->name, 'Registration no.' => $attempt->user?->profile?->registration_no,
                        'Examination' => $attempt->exam?->title, 'Date' => Format::date($attempt->exam?->starts_at),
                        'Score' => Format::marks($attempt->score).' / '.Format::marks($attempt->max_score).' ('.Format::marks($attempt->percentage).'%)',
                        'Outcome' => $attempt->passed === null ? '—' : ($attempt->passed ? 'Pass' : 'Not passed'),
                        'Published' => Format::date($attempt->published_at)] as $k => $v)
                        @if ($v)<div class="flex justify-between gap-3 px-5 py-2.5"><dt class="text-slate-500">{{ $k }}</dt><dd class="text-right font-medium">{{ $v }}</dd></div>@endif
                    @endforeach
                </dl>
            </div>
        @else
            <div class="mt-6 flex gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">
                <x-icon name="warning" class="size-5 shrink-0" />
                <p>No published result has this code. Check the code; if it is correct, contact the examination office.</p>
            </div>
        @endif
    @endif
    <p class="mt-8 text-center text-sm"><a href="{{ route('login') }}" class="link">Sign in</a></p>
</x-layouts.guest>
