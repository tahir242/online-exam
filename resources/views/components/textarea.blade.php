@props(['name', 'label' => null, 'value' => null, 'help' => null, 'required' => false, 'rows' => 4])
@php($errorKey = str_replace(['[', ']'], ['.', ''], $name))
<x-field :name="$name" :label="$label" :help="$help" :required="$required" :class="$attributes->get('class')" :id="$attributes->get('id', $name)">
    <textarea name="{{ $name }}" id="{{ $attributes->get('id', $name) }}" rows="{{ $rows }}" @if ($required) required @endif
        {{ $attributes->except(['class', 'id'])->merge(['class' => 'input'.($errors->has($errorKey) ? ' input-error' : '')]) }}>{{ old($errorKey, $value) }}</textarea>
</x-field>
