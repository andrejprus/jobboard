<?php

namespace App\Http\Requests\Seo;

use App\Enums\Seo\SeoRedirectStatus;
use App\Enums\Seo\SeoTemplateType;
use App\Models\Localization\ManagedLocale;
use App\Queries\Seo\PublishedLandingJobs;
use App\Rules\Fields;
use App\Services\Seo\SeoConfiguration;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class SeoDocumentRequest extends FormRequest
{
    use HasFluentRules;

    private const PROTECTED = [
        'admin', 'api', 'candidate', 'employer', 'account', 'app', 'login', 'logout', 'register', 'sanctum',
        'forgot-password', 'reset-password', 'verify-email', 'email', 'two-factor', 'up',
        'robots.txt', 'sitemap.xml', 'sitemaps', 'manifest.webmanifest', 'service-worker.js', 'build', 'storage',
    ];

    public function rules(): array
    {
        $section = $this->route('section');
        $locale = Fields::text(42)->bail()->required()->rule('regex:'.Fields::LOCALE_PATTERN)
            ->rule(Rule::exists(ManagedLocale::class, 'code')->where('active', true));
        $version = $this->route('id') ? ['version' => Fields::id()->required()] : [];
        $meta = [
            'title' => Fields::text(180)->nullable(),
            'description' => Fields::text(400)->nullable(),
            'robots' => Fields::text(32)->nullable()->rule(Rule::in(['noindex,follow', 'noindex,nofollow'])),
            'og_title' => Fields::text(180)->nullable(),
            'og_description' => Fields::text(400)->nullable(),
            'og_image_path' => Fields::text(500)->nullable()->rule(self::imagePath(...)),
        ];

        return [...$version, ...match ($section) {
            'settings' => [
                'locale' => $locale,
                'site_name' => Fields::text(100)->nullable(),
                'title_suffix' => Fields::text(100)->nullable(),
                'description' => Fields::text(400)->nullable(),
                'og_image_path' => $meta['og_image_path'],
                ...array_fill_keys(SeoConfiguration::SETTINGS_FLAGS, ['sometimes', 'boolean:strict']),
            ],
            'templates' => [
                'locale' => $locale,
                'type' => Fields::text(32)->required()->rule(Rule::in(SeoTemplateType::values())),
                ...$meta,
            ],
            'metadata' => [
                'locale' => $locale,
                'path' => Fields::text(500)->required()->rule(self::publicPath(...)),
                'canonical_path' => Fields::text(500)->nullable()->rule(self::publicPath(...)),
                ...$meta,
                'twitter_title' => Fields::text(180)->nullable(),
                'twitter_description' => Fields::text(400)->nullable(),
                'twitter_image' => Fields::text(500)->nullable()->rule(self::imagePath(...)),
                'sitemap_enabled' => ['sometimes', 'boolean:strict'],
            ],
            'landings' => [
                'locale' => $locale,
                'slug' => Fields::text(120)->required()->rule('regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D'),
                'title' => Fields::text(120)->required(),
                'summary' => Fields::text(300)->required(),
                'body' => Fields::text(12000)->required(),
                'search_path' => Fields::text(500)->required()->rule(self::searchPath(...)),
                'indexable' => ['required', 'boolean:strict'],
            ],
            'redirects' => [
                'source_path' => Fields::text(500)->required()->rule(self::publicPath(...)),
                'target_path' => Fields::text(500)->required()->rule(self::publicPath(...)),
                'status' => FluentRule::integer()->required()->rule(Rule::in(SeoRedirectStatus::values())),
                'enabled' => ['required', 'boolean:strict'],
            ],
            default => [],
        }, ...($this->routeIs('audience.admin.seo.preview') ? $this->contextRules() : [])];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->route('section') !== 'templates') {
                return;
            }
            foreach (['title', 'description', 'og_title', 'og_description'] as $field) {
                $value = $this->input($field);
                if (! is_string($value)) {
                    continue;
                }
                preg_match_all('/\{([a-z_]+)\}/D', $value, $tokens);
                $remaining = preg_replace('/\{[a-z_]+\}/D', '', $value);
                if (array_diff($tokens[1], SeoConfiguration::TOKENS) || strpbrk($remaining, '{}') !== false) {
                    $validator->errors()->add($field, __('seo_admin.errors.token'));
                }
            }
        }];
    }

    public function attributes(): array
    {
        $fields = [
            ...SeoConfiguration::SETTINGS_FIELDS, ...SeoConfiguration::METADATA_FIELDS,
            'locale', 'type', 'path', 'slug', 'summary', 'body', 'search_path', 'indexable', 'source_path', 'target_path', 'status', 'enabled',
        ];

        return array_combine($fields, array_map(static fn (string $field) => __('seo_admin.fields.'.$field), $fields));
    }

    private function contextRules(): array
    {
        $rules = ['context' => FluentRule::array(SeoConfiguration::TOKENS)->sometimes()->max(count(SeoConfiguration::TOKENS))];
        foreach (SeoConfiguration::TOKENS as $token) {
            $rules['context.'.$token] = Fields::text(400)->nullable();
        }

        return $rules;
    }

    private static function plainPath(mixed $value): bool
    {
        return is_string($value) && preg_match('~^/(?:[A-Za-z0-9_-][A-Za-z0-9_.-]*(?:/[A-Za-z0-9_-][A-Za-z0-9_.-]*)*)?$~D', $value) === 1;
    }

    private static function publicPath(string $field, mixed $value, Closure $fail): void
    {
        if (! self::plainPath($value) || in_array(strtolower(explode('/', $value)[1]), self::PROTECTED, true)
            || preg_match('~^/jobs/(?:create|[^/]+/match)(?:/|$)~iD', $value)) {
            $fail('seo_admin.errors.path')->translate();
        }
    }

    private static function imagePath(string $field, mixed $value, Closure $fail): void
    {
        if (! self::plainPath($value) || preg_match('~\.(?:png|webp|jpe?g|avif)$~iD', $value) !== 1
            || in_array(strtolower(explode('/', $value)[1]), ['api', 'admin', 'account', 'candidate', 'employer', 'sanctum'], true)) {
            $fail('seo_admin.errors.image_path')->translate();
        }
    }

    private static function searchPath(string $field, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! PublishedLandingJobs::acceptsSearchPath($value)) {
            $fail('seo_admin.errors.search_path')->translate();
        }
    }
}
