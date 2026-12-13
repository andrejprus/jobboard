@props(['jobs', 'linkTo'])

<x-section :title="__('seo.pages.jobs_title')">
    <ul class="space-y-2">
        @foreach ($jobs as $listing)
            <li>
                <x-content-link purpose="record" class="font-semibold" :href="$linkTo(route('web.jobs.show', ['slug' => $listing->slug], absolute: false))">{{ $listing->title }}</x-content-link>
                @if ($listing->company?->name)
                    <p>{{ $listing->company->name }}{{ $listing->city ? ' · '.$listing->city : '' }}</p>
                @endif
            </li>
        @endforeach
    </ul>
</x-section>
