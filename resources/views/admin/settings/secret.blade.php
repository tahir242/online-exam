{{-- Write-only secret input: the stored value is never rendered. --}}
<x-field :name="$name" :label="$label">
    <input type="password" name="{{ $name }}" id="{{ $name }}" class="input" autocomplete="new-password" placeholder="{{ $isSet ? '•••••••• (stored – leave blank to keep)' : 'Not set' }}">
    @if ($isSet)<label class="mt-1 inline-flex items-center gap-1.5 text-xs text-slate-600"><input type="checkbox" name="{{ $clear }}" value="1" class="checkbox"> Remove the stored value</label>@endif
</x-field>
