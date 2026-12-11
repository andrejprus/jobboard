@props(['href' => null, 'icon', 'variant' => 'standard'])
@php($classes = $variant === 'recovery' ? 'recovery-action' : 'ui-button')
@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>
        <x-tabler-icon :name="$icon" class="recovery-icon" />{{ $slot }}
    </a>
@else
    <button type="button" {{ $attributes->class($classes) }}>
        <x-tabler-icon :name="$icon" class="recovery-icon" />{{ $slot }}
    </button>
@endif
