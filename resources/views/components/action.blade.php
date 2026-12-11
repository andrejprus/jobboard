@props(['href' => null, 'icon', 'rel' => null, 'variant' => 'standard'])
@php($classes = $variant === 'recovery' ? 'recovery-action' : 'ui-button')
@if ($href !== null)
    <a @if ($rel !== null)rel="{{ $rel }}"@endif href="{{ $href }}" {{ $attributes->class($classes) }}>
        <x-tabler-icon :name="$icon" class="recovery-icon" />{{ $slot }}
    </a>
@else
    <button type="button" {{ $attributes->class($classes) }}>
        <x-tabler-icon :name="$icon" class="recovery-icon" />{{ $slot }}
    </button>
@endif
