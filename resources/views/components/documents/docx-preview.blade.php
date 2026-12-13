@props(['locale', 'title', 'paragraphs'])

<x-documents.layout :locale="$locale" :title="$title" sheet="docx-preview">
    @foreach ($paragraphs as $paragraph)
        <p>{{ $paragraph }}</p>
    @endforeach
</x-documents.layout>
