<x-layouts.app :title="$paper->exists ? 'Paper settings' : 'New paper'">
    <x-page-header :title="$paper->exists ? 'Paper settings' : 'Create a paper'"
                   :subtitle="$paper->exists ? $paper->displayCode().' — '.$paper->title : 'Step 1 of 2: describe the paper. You add the questions on the next page.'"
                   :back="$paper->exists ? route('admin.papers.show', $paper) : route('admin.papers.index')" :back-label="$paper->exists ? 'Back to paper' : 'Papers'" />

    <form method="POST" action="{{ $paper->exists ? route('admin.papers.update', $paper) : route('admin.papers.store') }}" class="grid gap-6 lg:grid-cols-3">
        @csrf
        @if ($paper->exists) @method('PUT') @endif

        <div class="space-y-6 lg:col-span-2">
            <div class="card card-body space-y-5">
                <h2 class="card-title">About the paper</h2>
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-input name="title" label="Title" :value="$paper->title" required maxlength="255" class="sm:col-span-2" placeholder="e.g. Pharmacology – Mid-term" autofocus />
                    @if ($paper->exists)
                        <div>
                            <p class="label">Code</p>
                            <p class="input bg-slate-50 font-mono text-slate-600">{{ $paper->code }} · v{{ $paper->version }}</p>
                            <p class="help">Fixed. Shared by all versions.</p>
                        </div>
                    @else
                        <x-input name="code" label="Code" :value="$paper->code" required maxlength="40" class="font-mono" placeholder="PHARM-MID" help="Unique. Letters, numbers, . _ -" />
                    @endif
                </div>
                <x-select name="course_id" label="Course" :options="$courses" :value="$paper->course_id" placeholder="Not linked to a course" />
                <x-textarea name="description" label="Internal description" :value="$paper->description" rows="2" help="For staff only — e.g. the syllabus covered. Candidates do not see it." />
                <x-rich-editor name="instructions" :value="$paper->instructions" label="Instructions for candidates" toolbar="compact" :uploads="false"
                               help="Shown on the start page of the examination and at the top of the printed paper." />
            </div>
        </div>

        <div class="space-y-6">
            <div class="card card-body space-y-4">
                <h2 class="card-title">Timing and marks</h2>
                <x-input name="duration_minutes" label="Duration (minutes)" type="number" min="1" max="1440" :value="$paper->duration_minutes" required />
                <x-input name="total_marks" label="Total marks" type="number" step="0.25" min="0.5" :value="$paper->total_marks !== null ? (float) $paper->total_marks : null" required
                         help="Checked against the questions before the paper can be approved." />
                <x-input name="questions_per_candidate" label="Questions per candidate" type="number" min="1" :value="$paper->questions_per_candidate"
                         help="Leave empty to give every candidate all questions. Set a number to draw that many at random (all questions must then carry equal marks)." />
            </div>
            <div class="card card-body space-y-3">
                <h2 class="card-title">Order</h2>
                <x-checkbox name="shuffle_questions" label="Shuffle question order" :checked="$paper->shuffle_questions" help="Each candidate gets a different order (within sections)." />
                <x-checkbox name="shuffle_options" label="Shuffle MCQ options" :checked="$paper->shuffle_options" />
            </div>
            <div class="flex gap-2">
                <button class="btn-primary flex-1"><x-icon name="check" class="size-4" /> {{ $paper->exists ? 'Save settings' : 'Create and add questions' }}</button>
                <a href="{{ $paper->exists ? route('admin.papers.show', $paper) : route('admin.papers.index') }}" class="btn-secondary">Cancel</a>
            </div>
        </div>
    </form>
</x-layouts.app>
