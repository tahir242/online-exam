<form method="POST" action="{{ route('admin.settings.update', 'exam') }}" class="card max-w-3xl">
    @csrf @method('PUT')
    <div class="card-body space-y-5">
        <x-input name="heartbeat_seconds" type="number" min="10" max="120" label="Candidate heartbeat interval (seconds)" :value="$v['heartbeat_seconds']" :required="true" help="How often the exam page reports presence and re-syncs the timer. Lower values give fresher monitoring but more server load." />
        <x-textarea name="default_instructions" label="Standard instructions shown before every examination" :value="$v['default_instructions']" rows="7" help="One instruction per line." />
        <x-textarea name="violation_warning_text" label="Warning shown when a candidate leaves the exam window" :value="$v['violation_warning_text']" rows="2" :required="true" />
    </div>
    <div class="flex justify-end border-t border-line px-5 py-4"><button class="btn-primary">Save</button></div>
</form>
