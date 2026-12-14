@props(['name', 'label' => null, 'options' => [], 'value' => null, 'help' => null, 'required' => false, 'placeholder' => null])
@php($errorKey = str_replace(['[', ']'], ['.', ''], $name))
@php($current = (string) old($errorKey, $value))
<x-field :name="$name" :label="$label" :help="$help" :required="$required" :class="$attributes->get('class')" :id="$attributes->get('id', $name)">
    <select name="{{ $name }}" id="{{ $attributes->get('id', $name) }}" @if ($required) required @endif
        {{ $attributes->except(['class', 'id'])->merge(['class' => 'input'.($errors->has($errorKey) ? ' input-error' : '')]) }}>
        @if ($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
        @foreach ($options as $key => $text)
            <option value="{{ $key }}" @selected($current === (string) $key)>{{ $text }}</option>
        @endforeach
    </select>
</x-field>
