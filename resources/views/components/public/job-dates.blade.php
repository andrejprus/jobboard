@props(['postedAt', 'validThrough'])

<dl class="flex flex-wrap gap-x-6 gap-y-2">
    @foreach (['seo.jobs.posted' => $postedAt, 'seo.jobs.deadline' => $validThrough] as $label => $date)
        @if (filled($date))
            <div>
                <dt>
                    <x-lucide-icon name="calendar" size="16" class="me-1 inline-block align-middle" />
                    {{ __($label) }}
                </dt>
                <dd><time datetime="{{ $date }}">{{ \Carbon\CarbonImmutable::parse($date)->locale(app()->getLocale())->isoFormat('LL') }}</time></dd>
            </div>
        @endif
    @endforeach
</dl>
