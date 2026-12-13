@props(['locale', 'title', 'sheet', 'classes' => []])
@use('Illuminate\Support\Facades\File')
@php
    $direction = \App\Services\Localization\ManagedLanguage::direction($locale);
    $styles = File::json(resource_path('views/components/documents/styles.generated.json'), JSON_THROW_ON_ERROR);
@endphp
<!doctype html>
<html lang="{{ str_replace('_', '-', $locale) }}" dir="{{ $direction }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    {{-- Предпросмотр и PDF должны работать без загрузки внешних стилей. --}}
    <style>{{ $styles['base'] }}{{ $styles[$sheet] }}</style>
</head>
<body @class($classes)>
    <main>{{ $slot }}</main>
</body>
</html>
