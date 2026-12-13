@props(['locale', 'title', 'name', 'headline', 'occupations', 'sections', 'template', 'pdf'])

<x-documents.layout :locale="$locale" :title="$title" sheet="resume" :classes="[$template->value, 'pdf' => $pdf]">
    <header>
        <h1>{{ $name }}</h1>
        <p>{{ $headline }}</p>
        @foreach ($occupations as $line)
            <p>{{ $line }}</p>
        @endforeach
    </header>
    @foreach ($sections as $section)
        <section>
            <h2>{{ $section['label'] }}</h2>
            @isset($section['formatted'])
                {{ $section['formatted'] }}
            @else
                <p>{{ $section['text'] }}</p>
            @endisset
        </section>
    @endforeach
</x-documents.layout>
