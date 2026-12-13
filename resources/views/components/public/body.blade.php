@props(['content'])

@if (!empty($content['closed']))
    <p>{{ __('seo.pages.job_closed') }}</p>
@endif
@if (!empty($content['salary']))
    <p><strong>{{ __('seo.jobs.salary') }}</strong> {{ $content['salary'] }}</p>
@endif
@if (!empty($content['locations']))
    <div class="ui-section-flow">
        @if (!empty($content['remote']))
            <h2 class="text-section-heading">{{ __('seo.jobs.remote_countries') }}</h2>
        @endif
        <ul class="space-y-2">
            @foreach ($content['locations'] as $location)
                <li>{{ $location }}</li>
            @endforeach
        </ul>
    </div>
@endif
@if (!empty($content['bodyHtml']))
    <div class="rich-text min-w-0" @if(isset($content['language'])) lang="{{ $content['language'] }}" @endif>{!! $content['bodyHtml'] !!}</div>
@elseif (!empty($content['body']))
    <div class="min-w-0 whitespace-pre-line wrap-anywhere" @if(isset($content['language'])) lang="{{ $content['language'] }}" @endif>{{ $content['body'] }}</div>
@endif
@isset($content['employer'])
    <x-public.company :employer="$content['employer']" />
@endisset
@foreach (($content['faqGroups'] ?? []) as $group)
    <x-section :title="$group['title']">
        @foreach ($group['questions'] as $row)
            <h3 class="font-semibold wrap-anywhere">{{ $row['question'] }}</h3>
            <p class="whitespace-pre-line wrap-anywhere">{{ $row['answer'] }}</p>
        @endforeach
    </x-section>
@endforeach
@foreach (($content['sections'] ?? []) as $section)
    <x-section :title="$section['label']">
        <ul class="list-disc space-y-1 ps-5">
            @foreach ($section['items'] as $item)
                <li class="whitespace-pre-line wrap-anywhere">{{ $item }}</li>
            @endforeach
        </ul>
    </x-section>
@endforeach
