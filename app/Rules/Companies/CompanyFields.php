<?php

namespace App\Rules\Companies;

use App\Enums\Companies\CompanySize;
use App\Models\Companies\CompanyProfile;
use App\Models\JobCategories\ReferenceEntry;
use App\Rules\Fields;
use App\Rules\ValidPhoneNumber;
use App\Services\ContentManagement\RichTextDocument;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\FluentRule;

final class CompanyFields
{
    private const ALIASES = [
        'website_url' => 'website',
        'career_page_url' => 'careers_url',
        'cover_image' => 'cover_url',
        'summary' => 'short_description',
        'address' => 'office_address',
        'employees_count' => 'employee_count',
        'company_history' => 'history',
        'company_history_document' => 'history_document',
        'company_culture' => 'culture',
        'company_culture_document' => 'culture_document',
        'working_environment' => 'work_conditions',
        'working_environment_document' => 'work_conditions_document',
        'additional_social_links' => 'social_links',
    ];

    public static function canonical(array $data): array
    {
        foreach (self::ALIASES as $alias => $field) {
            if (array_key_exists($alias, $data)) {
                $data[$field] = $data[$alias];
                unset($data[$alias]);
            }
        }

        return $data;
    }

    public static function country(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[A-Z]{2}$/Di', $value) === 1 ? strtoupper($value) : null;
    }

    public static function rules(bool $create): array
    {
        return [
            'name' => Fields::text(200)->min(2)->required()->when(! $create, fn ($rule) => $rule->sometimes()),
            'description' => Fields::text(CompanyProfile::DESCRIPTION_LIMIT)->nullable(),
            'website' => Fields::safeUrl(255)->nullable(),
            'logo' => Fields::safeUrl(255)->nullable(),
        ];
    }

    public static function profileRules(bool $create, ?string $country, ?CompanyProfile $current = null): array
    {
        $site = static fn (string ...$hosts) => Fields::safeUrl(255)->nullable()->rule(
            static function (string $attribute, mixed $value, \Closure $fail) use ($hosts): void {
                $host = strtolower(parse_url(is_string($value) ? $value : '', PHP_URL_HOST) ?: '');
                foreach ($hosts as $allowed) {
                    if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                        return;
                    }
                }
                $fail('validation.url')->translate();
            },
        );
        $rules = [
            ...self::rules($create),
            ...CompanyManagementRules::profile(),
            'short_description' => Fields::text(500)->nullable(),
            'legal_name' => Fields::text(250)->nullable(),
            ...CompanyJurisdiction::rules($country),
            'country' => Fields::text(100)->nullable(),
            'country_code' => Fields::countryCode()->nullable(),
            'region_id' => Fields::id()->nullable(),
            'city_id' => Fields::id()->nullable(),
            'legal_address' => Fields::text(255)->nullable(),
            'office_address' => Fields::text(255)->nullable(),
            'public_address' => Fields::text(255)->nullable(),
            'office_latitude' => FluentRule::numeric()->nullable()->between(-90, 90),
            'office_longitude' => FluentRule::numeric()->nullable()->between(-180, 180),
            'office_hours' => Fields::text(255)->nullable(),
            'arrival_instructions' => Fields::text(2000)->nullable(),
            'accessibility_info' => Fields::text(2000)->nullable(),
            'products_services' => Fields::text(5000)->nullable(),
            'careers_url' => Fields::safeUrl(255)->nullable(),
            'industry' => Fields::text(255)->nullable(),
            'industry_id' => Fields::id()->nullable()->rule(Rule::exists(ReferenceEntry::class, 'id')->where('kind', 'industries')
                ->where(fn ($query) => $query->where('active', true)->orWhere('id', $current?->industry_id))),
            'size' => Fields::text(100)->nullable(),
            'company_size' => Fields::text(20)->nullable()->rule(Rule::enum(CompanySize::class)),
            'employee_count' => FluentRule::integer()->nullable()->between(0, 100000000),
            'founded_year' => FluentRule::integer()->nullable()->between(1000, now()->year),
            'phone' => Fields::text(100)->nullable()->rule(new ValidPhoneNumber($country)),
            'email' => Fields::email()->nullable(),
            'public_phone' => Fields::text(100)->nullable()->rule(new ValidPhoneNumber($country)),
            'public_email' => Fields::email()->nullable(),
            'linkedin_url' => $site('linkedin.com'),
            'facebook_url' => $site('facebook.com'),
            'social_links' => FluentRule::array()->nullable(),
            'social_links.*' => Fields::safeUrl(255)->required(),
            'company_languages' => FluentRule::array()->nullable(),
            'company_languages.*' => Fields::text(32)->required()->rule('distinct')
                ->rule(Rule::exists(ReferenceEntry::class, 'code')->where('kind', 'languages')->where(
                    fn ($query) => $query->where('active', true)->orWhereIn('code', $current->company_languages ?? []),
                )),
            'cover_url' => Fields::safeUrl(255)->nullable(),
            'office_photos' => FluentRule::array()->nullable(),
            'office_photos.*' => Fields::safeUrl(255)->required(),
        ];

        foreach (CompanyProfile::DOCUMENT_FIELDS as $documentKey) {
            $field = Str::beforeLast($documentKey, '_document');
            $rules[$field] = Fields::text(self::narrativeLimit($field))->nullable();
            $rules[$documentKey] = FluentRule::array(['type', 'content'])->nullable();
        }

        return $rules;
    }

    public static function documents(array $data): array
    {
        if (array_key_exists('company_size', $data)) {
            $data['size'] = $data['company_size'];
            unset($data['company_size']);
        }

        foreach (CompanyProfile::DOCUMENT_FIELDS as $documentKey) {
            $field = Str::beforeLast($documentKey, '_document');
            if (isset($data[$documentKey])) {
                $document = RichTextDocument::document($data[$documentKey], $documentKey, self::narrativeLimit($field));
                $text = trim(RichTextDocument::plain($document));
                $data[$field] = $text === '' ? null : $text;
                $data[$documentKey] = $data[$field] === null ? null : $document;
            } elseif (array_key_exists($field, $data)) {
                $data[$documentKey] = null;
            }
        }

        return $data;
    }

    private static function narrativeLimit(string $field): int
    {
        return $field === 'description' ? CompanyProfile::DESCRIPTION_LIMIT : 10000;
    }
}
