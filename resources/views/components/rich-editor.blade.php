{{-- Rich-text field (TipTap, see resources/js/editor.js).
     Livewire: <x-rich-editor model="body" />            (bound with $wire.entangle, deferred)
     Form:     <x-rich-editor name="instructions" :value="..." />  (submits a hidden textarea)
     If the editor cannot load, the plain textarea is shown instead so content can still be entered. --}}
@props(['model' => null, 'name' => null, 'value' => null, 'label' => null, 'help' => null, 'toolbar' => 'full',
    'placeholder' => '', 'compact' => false, 'required' => false, 'uploads' => true, 'id' => null])
@php
    $errorKey = $model ?? str_replace(['[', ']'], ['.', ''], (string) $name);
    $id ??= 'rte-'.str_replace(['.', '[', ']'], '-', $errorKey);
    $config = ['toolbar' => $compact ? 'compact' : $toolbar, 'placeholder' => $placeholder,
        'uploadUrl' => $uploads && auth()->user()?->can('papers.manage') ? route('media.upload') : null];
@endphp
<div {{ $attributes->only('class') }}>
    @if ($label)
        <label for="{{ $id }}" class="label" @click="$el.parentElement.querySelector('.rte-content')?.focus()">{{ $label }}@if ($required)<span class="text-red-700"> *</span>@endif</label>
    @endif
    <div @if ($model) wire:ignore @endif
         x-data="richEditor({ @if ($model) model: $wire.entangle(@js($model)), @endif ...@js($config) })"
         class="rich-editor {{ $compact ? 'is-compact' : '' }} @error($errorKey) has-error @enderror">
        <div x-show="loading" class="space-y-2 p-3" aria-hidden="true">
            <div class="skeleton h-7 w-2/3"></div><div class="skeleton {{ $compact ? 'h-8' : 'h-20' }}"></div>
        </div>
        <div x-ref="area" id="{{ $id }}"></div>
        @if ($model)
            <textarea x-show="failed" x-cloak x-model="value" rows="{{ $compact ? 2 : 6 }}" class="input rounded-none border-0"></textarea>
        @else
            <textarea x-ref="input" name="{{ $name }}" x-show="failed" x-cloak rows="{{ $compact ? 2 : 8 }}" class="input rounded-none border-0">{{ old($errorKey, $value) }}</textarea>
        @endif
    </div>
    @if ($help)<p class="help">{{ $help }}</p>@endif
    @error($errorKey)<p class="field-error">{{ $message }}</p>@enderror
</div>
