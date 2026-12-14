<form method="POST" action="{{ $action }}" class="space-y-4">
    @csrf
    @if ($section) @method('PUT') @endif
    <x-input name="title" label="Title" :value="$section?->title" required maxlength="255" placeholder="e.g. Section A – Multiple choice" :id="'section-title-'.($section?->id ?? 'new')" />
    <x-textarea name="instructions" label="Instructions for candidates" :value="$section?->instructions" rows="2" :id="'section-instr-'.($section?->id ?? 'new')" />
    <div class="grid gap-4 sm:grid-cols-2">
        <x-input name="pick_count" label="Questions to answer" type="number" min="1" :value="$section?->pick_count" :id="'section-pick-'.($section?->id ?? 'new')"
                 help="Leave empty if every question must be answered. Otherwise each candidate receives this many, chosen at random." />
        <x-input name="total_marks" label="Declared marks" type="number" step="0.25" min="0" :value="$section?->total_marks" :id="'section-marks-'.($section?->id ?? 'new')"
                 help="Optional. Checked against the questions before approval." />
    </div>
    <div class="flex justify-end gap-2">
        <button type="button" class="btn-secondary" @click="show = false">Cancel</button>
        <button class="btn-primary"><x-icon name="check" class="size-4" /> {{ $section ? 'Save section' : 'Add section' }}</button>
    </div>
</form>
