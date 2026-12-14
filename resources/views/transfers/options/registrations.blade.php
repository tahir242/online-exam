<div class="grid gap-4 sm:grid-cols-2">
    <x-select name="options[exam_id]" label="Examination" :options="$exams" :value="$selectedExam" placeholder="Select…" :required="true" />
    <x-select name="options[existing]" label="Students already registered" :options="['skip' => 'Leave unchanged', 'update' => 'Update seat and room (re-activates cancelled)']" value="skip" :required="true" />
</div>
