@props(['message', 'title'])

@php($position = '<strong>'.e($title).'</strong>')
<p>{!! str_replace(':position', $position, e($message)) !!}</p>
