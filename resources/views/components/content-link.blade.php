@props(['href', 'purpose'])
<a href="{{ $href }}" data-purpose="{{ $purpose }}" {{ $attributes->class('ui-link') }}>{{ $slot }}</a>
