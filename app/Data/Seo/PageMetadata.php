<?php

namespace App\Data\Seo;

use App\Services\Seo\SeoService;
use App\Services\Seo\Social\SocialCard;

final readonly class PageMetadata
{
    /**
     * @param  array<string, string>  $alternates
     * @param  array<string, mixed>  $schema
     */
    public function __construct(
        public string $title,
        public string $description,
        public ?string $canonical,
        public ?string $robots,
        public array $alternates,
        public string $socialTitle,
        public string $socialDescription,
        public string $socialImage,
        public string $socialLocale,
        public string $socialType,
        public string $twitterTitle,
        public string $twitterDescription,
        public string $twitterImage,
        public bool $structuredDataEnabled,
        public array $schema,
        public bool $sitemapEligible,
        public ?SocialCard $socialCard = null,
    ) {}

    public function toView(): array
    {
        return [
            'pageTitle' => $this->title,
            'pageDescription' => $this->description,
            'canonicalUrl' => $this->canonical,
            'alternateLocales' => $this->alternates,
            'noIndex' => str_contains($this->robots ?? '', 'noindex'),
            'robotsDirective' => $this->robots,
            'seoMetadata' => $this,
            'knownImageSize' => $this->socialCard !== null || str_ends_with($this->socialImage, SeoService::SHARE_IMAGE),
        ];
    }
}
