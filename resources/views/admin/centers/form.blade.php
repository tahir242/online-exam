{{-- Centre form, used for create and edit. --}}
<form method="POST" action="{{ $center->exists ? route('admin.centers.update', $center) : route('admin.centers.store') }}" class="space-y-4">
    @csrf @if ($center->exists) @method('PUT') @endif
    <div class="grid grid-cols-3 gap-3">
        <x-input name="code" label="Code" :value="$center->code" required maxlength="30" class="font-mono" :id="'c-code-'.$center->id" />
        <x-input name="name" label="Name" :value="$center->name" required maxlength="150" class="col-span-2" :id="'c-name-'.$center->id" />
    </div>
    <div class="grid grid-cols-3 gap-3">
        <x-input name="address" label="Address" :value="$center->address" maxlength="255" class="col-span-2" :id="'c-addr-'.$center->id" />
        <x-input name="city" label="City" :value="$center->city" maxlength="100" :id="'c-city-'.$center->id" />
    </div>
    <div class="grid gap-3 sm:grid-cols-3">
        <x-input name="contact_name" label="Contact person" :value="$center->contact_name" maxlength="150" :id="'c-cn-'.$center->id" />
        <x-input name="contact_phone" label="Phone" :value="$center->contact_phone" maxlength="30" :id="'c-cp-'.$center->id" />
        <x-input name="contact_email" label="Email" type="email" :value="$center->contact_email" maxlength="190" :id="'c-ce-'.$center->id" />
    </div>
    <x-textarea name="notes" label="Notes" :value="$center->notes" rows="2" help="Directions, access arrangements, facilities." :id="'c-notes-'.$center->id" />
    <x-checkbox name="is_active" label="Active — can host new examinations" :checked="$center->exists ? $center->is_active : true" :id="'c-act-'.$center->id" />
    <div class="flex justify-end gap-2">
        <button type="button" class="btn-secondary" @click="show = false">Cancel</button>
        <button class="btn-primary"><x-icon name="check" class="size-4" /> {{ $center->exists ? 'Save centre' : 'Create centre' }}</button>
    </div>
</form>
