{{-- Course / session / group / date selection used by individual and bulk enrollment. --}}
<div class="grid gap-3 sm:grid-cols-2">
    <x-select name="course_id" label="Course" :options="$courses" :value="request('course')" placeholder="Choose a course" required :id="$prefix.'-course'" />
    <x-select name="academic_session_id" label="Session" :options="$sessions" :value="request('session', $current?->id)" placeholder="Choose a session" required :id="$prefix.'-session'" />
    <x-select name="student_group_id" label="Group" :options="$groups" :value="request('group')" placeholder="No group" :id="$prefix.'-group'" />
    <x-input name="enrolled_on" label="Enrolled on" type="date" :value="now()->toDateString()" :id="$prefix.'-date'" />
</div>
