<?php

namespace App\Services\Seo\Social;

final readonly class SocialCard
{
    public const WIDTH = 1200;

    public const HEIGHT = 630;

    public const VERSION = 2;

    public string $alt;

    /** @param  'job'|'company'|'taxonomy'|'geography'  $template */
    public function __construct(
        public string $path,
        public string $locale,
        public string $template,
        public string $brand,
        public string $section,
        public string $heading,
        public string $subtitle,
        public string $salary,
    ) {
        $this->alt = implode(' · ', array_filter([$heading, $subtitle, $salary]));
    }

    public function fingerprint(): string
    {
        return hash('sha256', json_encode([self::VERSION, $this], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /** @return 'job'|'company'|'taxonomy'|'geography'|null */
    public static function templateFor(string $path): ?string
    {
        return match (true) {
            preg_match('~\A/jobs/[a-zA-Z0-9][a-zA-Z0-9-]{0,299}\z~D', $path) && $path !== '/jobs/create' => 'job',
            preg_match('~\A/companies/[a-zA-Z0-9][a-zA-Z0-9-]{0,299}\z~D', $path) === 1 => 'company',
            preg_match('~\A/job-categories(?:/(?:categories|subcategories|professions|positions|skills)/[1-9][0-9]{0,18})?\z~D', $path) === 1 => 'taxonomy',
            preg_match('~\A/job-locations(?:/(?:countries|regions|cities)/[1-9][0-9]{0,18})?\z~D', $path) === 1 => 'geography',
            default => null,
        };
    }
}
