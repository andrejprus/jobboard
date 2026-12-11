<?php

namespace App\Services\Companies;

use App\Models\Companies\Company;
use App\Rules\SafeUrl;
use App\Services\Localization\ManagedLanguage;

/** Public contact and workplace details included in the initial HTML. */
final readonly class PublicCompanyContent
{
    public function __construct(private ManagedLanguage $languages) {}

    public function present(Company $company): array
    {
        $profile = $company->publicProfile;
        $labels = $this->languages->pageLabels('company');
        $label = static fn (string $key): string => $labels[$key] ?? $key;

        $details = [];
        foreach (['products_services', 'mission', 'culture', 'work_conditions', 'benefits', 'development', 'hiring_process',
            'office_hours', 'arrival_instructions', 'accessibility_info'] as $field) {
            if (filled($profile?->{$field})) {
                $details[] = ['label' => $label('company.public.field.'.$field), 'value' => $profile->{$field}];
            }
        }
        if (filled($profile?->history) && filled($company->description)) {
            $details[] = ['label' => $label('company.public.field.history'), 'value' => $profile->history];
        }

        $links = [];
        foreach (['company.public.website' => $company->website, 'company.public.field.careers_url' => $profile?->careers_url,
            'company.public.linkedin' => $profile?->linkedin_url, 'company.public.facebook' => $profile?->facebook_url] as $key => $url) {
            if (SafeUrl::allows($url)) {
                $links[$url] = $label($key);
            }
        }
        foreach ($profile->social_links ?? [] as $url) {
            if (SafeUrl::allows($url)) {
                $links[$url] ??= parse_url($url, PHP_URL_HOST);
            }
        }
        if (filter_var($profile?->public_email, FILTER_VALIDATE_EMAIL)) {
            $links['mailto:'.$profile->public_email] = $profile->public_email;
        }
        if (is_string($profile?->public_phone) && preg_match('/^\+?[\d ().-]{5,35}$/D', $profile->public_phone)) {
            $links['tel:'.preg_replace('/[^+0-9]/', '', $profile->public_phone)] = $profile->public_phone;
        }
        if ($profile?->office_latitude !== null && $profile->office_longitude !== null
            && abs($profile->office_latitude) <= 90 && abs($profile->office_longitude) <= 180) {
            $lat = $profile->office_latitude;
            $lon = $profile->office_longitude;
            $links["https://www.openstreetmap.org/?mlat={$lat}&mlon={$lon}#map=17/{$lat}/{$lon}"] = $label('company.public.openMap');
        }

        return [
            'title' => $label('company.public.contact'),
            'address' => filled($profile?->public_address) ? trim($profile->public_address.' '.$profile->postal_code) : null,
            'details' => $details,
            'links' => $links,
        ];
    }
}
