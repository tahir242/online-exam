@props(['name', 'label' => null, 'help' => null, 'required' => false])
@php($errorKey = str_replace(['[', ']'], ['.', ''], $name))
<div {{ $attributes->only('class') }}>
    @if ($label)
        <label for="{{ $attributes->get('id', $name) }}" class="label">{{ $label }}@if ($required)<span class="text-red-700"> *</span>@endif</label>
    @endif
    {{ $slot }}
    @if ($help)<p class="help">{{ $help }}</p>@endif
    @error($errorKey)<p class="field-error">{{ $message }}</p>@enderror
</div>
