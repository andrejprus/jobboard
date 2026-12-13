@props(['title', 'description' => null, 'canonicalUrl' => null, 'seoMetadata' => null, 'jobPosting' => null, 'alternateLocales' => [], 'robots' => null])

{{-- При переходах Vue заменяет метаданные от title до site-identity. --}}
<title>{{ $title }}</title>
@if (!empty($description))
    <meta name="description" content="{{ $description }}" />
@endif
@if (!empty($canonicalUrl))
    <link rel="canonical" href="{{ $canonicalUrl }}" />
    <meta property="og:type" content="{{ $seoMetadata->socialType }}" />
    <meta property="og:title" content="{{ $seoMetadata->socialTitle }}" />
    <meta property="og:description" content="{{ $seoMetadata->socialDescription }}" />
    <meta property="og:url" content="{{ $canonicalUrl }}" />
    <meta property="og:site_name" content="{{ config('app.name') }}" />
    <meta property="og:locale" content="{{ $seoMetadata->socialLocale }}" />
    <meta property="og:image" content="{{ $seoMetadata->socialImage }}" />
    @if ($seoMetadata->socialCard || str_ends_with($seoMetadata->socialImage, \App\Services\Seo\SeoService::SHARE_IMAGE))
        <meta property="og:image:width" content="1200" />
        <meta property="og:image:height" content="630" />
    @endif
    @if ($seoMetadata->socialCard)
        <meta property="og:image:alt" content="{{ $seoMetadata->socialCard->alt }}" />
    @endif
    <meta name="twitter:card" content="summary_large_image" />
    <meta name="twitter:title" content="{{ $seoMetadata->twitterTitle }}" />
    <meta name="twitter:description" content="{{ $seoMetadata->twitterDescription }}" />
    <meta name="twitter:image" content="{{ $seoMetadata->twitterImage }}" />
    @if ($seoMetadata->socialCard && $seoMetadata->twitterImage === $seoMetadata->socialImage)
        <meta name="twitter:image:alt" content="{{ $seoMetadata->socialCard->alt }}" />
    @endif
@endif
@if (!empty($jobPosting) && $seoMetadata->structuredDataEnabled)
    <script type="application/ld+json">@json($jobPosting)</script>
@endif
@if (!empty($seoMetadata->schema))
    <script type="application/ld+json">@json($seoMetadata->schema)</script>
@endif
@foreach ($alternateLocales as $locale => $url)
    <link rel="alternate" hreflang="{{ $locale }}" href="{{ $url }}" />
@endforeach
@if (!empty($robots))
    <meta name="robots" content="{{ $robots }}" />
@endif
<meta id="site-identity" name="application-name" content="{{ config('app.name') }}" />
