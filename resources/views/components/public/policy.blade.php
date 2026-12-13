@props(['content', 'lang'])
@php($policy = $content['policy'])

<main id="public-page-content" class="ui-container policy-page py-8" data-size="page" data-padded="true" aria-labelledby="legal-document-title">
    <header class="policy-banner">
        <div class="policy-title">
            <span class="policy-mark"><x-lucide-icon :name="$policy['icon']" class="size-8" /></span>
            <h1 class="ui-heading" id="legal-document-title" data-size="xl" lang="{{ $content['language'] }}">{{ $content['title'] }}</h1>
        </div>
        <x-action icon="mail" data-variant="secondary" :href="route('web.public.contact', ['category' => $policy['category'], ...$lang], false)">
            {{ $policy['contact'] }}
        </x-action>
    </header>
    <div class="policy-layout">
        <div class="policy-reader">
            @isset($policy['notice'])
                <p class="mb-4">{{ $policy['notice'] }}</p>
            @endisset
            <x-public.body :content="$content" />
        </div>
        <nav class="policy-directory" aria-labelledby="policy-collection">
            <h2 class="ui-heading policy-caption" id="policy-collection" data-size="sm">
                <x-lucide-icon name="document" class="recovery-icon" />{{ $policy['collection'] }}
            </h2>
            @foreach ($policy['directory'] as $slug => $item)
                <x-action :icon="$item['icon']" data-variant="ghost" :aria-current="$slug === $policy['slug'] ? 'page' : null"
                    :href="route('web.public.policy', ['policy' => $slug, ...$lang], false)">
                    <span>{{ $item['title'] }}</span>
                </x-action>
            @endforeach
        </nav>
    </div>
</main>
