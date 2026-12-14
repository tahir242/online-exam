@props(['name', 'label', 'checked' => false, 'help' => null, 'value' => '1'])
@php($errorKey = str_replace(['[', ']'], ['.', ''], $name))
<div {{ $attributes->only('class') }}>
    <label class="inline-flex cursor-pointer items-start gap-2 text-sm text-slate-700">
        @if ($value === '1')<input type="hidden" name="{{ $name }}" value="0">@endif
        <input type="checkbox" name="{{ $name }}" value="{{ $value }}" class="checkbox mt-0.5" @checked(old($errorKey, $checked)) {{ $attributes->except('class') }}>
        <span>{{ $label }}@if ($help)<span class="block text-xs text-slate-500">{{ $help }}</span>@endif</span>
    </label>
    @error($errorKey)<p class="field-error">{{ $message }}</p>@enderror
</div>
