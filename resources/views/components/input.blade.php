@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'help' => null, 'required' => false])
@php($errorKey = str_replace(['[', ']'], ['.', ''], $name))
<x-field :name="$name" :label="$label" :help="$help" :required="$required" :class="$attributes->get('class')" :id="$attributes->get('id', $name)">
    <input type="{{ $type }}" name="{{ $name }}" id="{{ $attributes->get('id', $name) }}"
           @if ($type !== 'password') value="{{ old($errorKey, $value) }}" @endif
           @if ($required) required @endif
           {{ $attributes->except(['class', 'id'])->merge(['class' => 'input'.($errors->has($errorKey) ? ' input-error' : '')]) }}>
</x-field>
