<x-layouts.app title="Import paper">
    <x-page-header :title="$target ? 'Import questions into '.$target->code.' v'.$target->version : 'Import a paper from Excel'"
                   :subtitle="$target ? $target->title : 'Create a complete paper — details, sections and questions — from one workbook.'"
                   :back="$target ? route('admin.papers.show', $target) : route('admin.papers.index')" :back-label="$target ? 'Back to paper' : 'Papers'" />

    <ol class="mb-6 grid gap-3 text-sm sm:grid-cols-4" aria-label="Import steps">
        @foreach (['Download the template', 'Fill in the questions', 'Upload and check', 'Confirm the import'] as $i => $step)
            <li class="flex items-center gap-3 rounded-xl border px-4 py-3 {{ $i === 2 ? 'border-brand bg-brand-tint text-brand-dark' : 'border-line bg-white text-slate-600' }}">
                <span class="grid size-7 shrink-0 place-items-center rounded-full text-xs font-semibold {{ $i === 2 ? 'bg-brand text-white' : 'bg-slate-100' }}">{{ $i + 1 }}</span>{{ $step }}
            </li>
        @endforeach
    </ol>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <form method="POST" action="{{ route('admin.papers.import.upload') }}" enctype="multipart/form-data" class="card card-body space-y-5"
                  x-data="{ name: '', over: false, busy: false }" @submit="busy = true">
                @csrf
                @if ($target)<input type="hidden" name="paper_id" value="{{ $target->id }}">@endif
                <label class="flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed px-6 py-10 text-center transition"
                       :class="over ? 'border-brand bg-brand-tint' : 'border-slate-300 hover:border-brand/50 hover:bg-slate-50'"
                       @dragover.prevent="over = true" @dragleave.prevent="over = false"
                       @drop.prevent="over = false; $refs.file.files = $event.dataTransfer.files; name = $refs.file.files[0]?.name ?? ''">
                    <span class="grid size-12 place-items-center rounded-2xl bg-brand-tint text-brand"><x-icon name="upload" class="size-6" /></span>
                    <span class="mt-3 font-display font-semibold text-ink" x-text="name || 'Choose the completed workbook'"></span>
                    <span class="mt-1 text-sm text-slate-500" x-show="!name">or drag it here · .xlsx, up to 10 MB</span>
                    <input x-ref="file" type="file" name="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required class="sr-only" @change="name = $event.target.files[0]?.name ?? ''">
                </label>
                @error('file')<p class="field-error">{{ $message }}</p>@enderror
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm text-slate-500">Nothing is saved yet. You will see a preview and any errors first.</p>
                    <button class="btn-primary" :disabled="!name || busy">
                        <span x-show="busy" class="spinner"></span><x-icon x-show="!busy" name="search" class="size-4" /> Upload and check
                    </button>
                </div>
            </form>

            @if ($recent->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Your recent imports</h2></div>
                    <ul class="divide-y divide-line text-sm">
                        @foreach ($recent as $t)
                            <li class="flex items-center justify-between gap-3 px-6 py-3">
                                <a href="{{ route('admin.papers.import.preview', $t) }}" class="min-w-0 truncate font-medium text-ink hover:text-brand">{{ $t->original_name }}</a>
                                <span class="flex shrink-0 items-center gap-3 text-xs text-slate-500">
                                    {{ \App\Support\Format::dateTime($t->created_at) }}
                                    <span class="{{ ['completed' => 'badge-green', 'failed' => 'badge-red', 'previewed' => 'badge-amber'][$t->status] ?? 'badge-gray' }}">{{ ['previewed' => 'Awaiting confirmation'][$t->status] ?? ucfirst($t->status) }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>

        <aside class="space-y-6">
            <div class="card card-body space-y-3">
                <h2 class="card-title">1. Start from the template</h2>
                <p class="text-sm text-slate-600">The workbook has four sheets: <strong>Paper</strong> (details), <strong>Sections</strong>, <strong>Questions</strong> and a <strong>Guide</strong> explaining every column.</p>
                <a href="{{ route('admin.papers.import.template') }}" class="btn-secondary w-full"><x-icon name="download" class="size-4" /> Download template</a>
            </div>
            <div class="card card-body text-sm text-slate-600">
                <h2 class="card-title mb-2">Good to know</h2>
                <ul class="list-disc space-y-1.5 pl-5">
                    <li>Types: <em>MCQ</em>, <em>MCQ multiple</em>, <em>Short</em>, <em>Long</em>.</li>
                    <li>Options A–D are the usual set; columns E–J are there for extra options.</li>
                    <li>Correct answer as letters, e.g. <code>B</code> or <code>A, C</code>.</li>
                    @if ($target)
                        <li>The paper details sheet is ignored — questions are added to this paper.</li>
                        <li>You choose how to treat questions that already exist in the paper before anything is saved.</li>
                    @else
                        <li>The paper is created as a draft. Review it, then submit it for approval as usual.</li>
                    @endif
                    <li>Exporting a paper as <em>Complete paper</em> produces a file in the same format.</li>
                </ul>
            </div>
        </aside>
    </div>
</x-layouts.app>
