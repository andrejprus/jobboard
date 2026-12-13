@props(['items', 'label' => null])
@if ($items !== [])
    <nav class="ui-breadcrumbs" aria-label="{{ $label ?? __('seo.pages.breadcrumbs') }}">
        <ol role="list">
            @foreach ($items as $item)
                <li>
                    @unless ($loop->first)
                        <x-lucide-icon name="chevron-right" :size="16" class="ui-breadcrumb-separator rtl:rotate-180" />
                    @endunless
                    @if ($loop->last)
                        <span aria-current="page">{{ $item['title'] }}</span>
                    @elseif (isset($item['url']))
                        <x-content-link purpose="breadcrumb" data-variant="muted" :href="$item['url']">
                            @if ($loop->first && $item['title'] === __('seo.pages.home_link'))
                                <x-lucide-icon name="home" :size="16" />
                            @endif
                            {{ $item['title'] }}
                        </x-content-link>
                    @else
                        <span>{{ $item['title'] }}</span>
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
@endif
