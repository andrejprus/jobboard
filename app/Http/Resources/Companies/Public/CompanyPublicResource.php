<?php

namespace App\Http\Resources\Companies\Public;

use App\Enums\Companies\CompanySize;
use App\Http\Resources\Jobs\JobListResource;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Services\Companies\CompanyMedia;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;

/** @mixin Company */
class CompanyPublicResource extends CompanyListResource
{
    public function __construct(Company $company, private readonly ?LengthAwarePaginator $jobsPage = null)
    {
        parent::__construct($company);
    }

    public function toArray(Request $request): array
    {
        $profile = $this->relationLoaded('publicProfile') ? $this->publicProfile : null;

        return [
            ...parent::toArray($request),
            'demonstration' => $this->whenLoaded('user', fn ($user) => (bool) $user->is_demo),
            'description_document' => $this->whenNotNull($profile instanceof CompanyProfile ? $profile->descriptionDocumentMatching($this->description) : null),
            'profile' => $this->whenLoaded('publicProfile', fn () => $profile instanceof CompanyProfile ? $this->narrativeProfile($profile) : null),
            'jobs' => $this->jobs(),
        ];
    }

    protected function jobs(): AnonymousResourceCollection
    {
        return JobListResource::collection($this->whenLoaded('jobs'));
    }

    public function with(Request $request): array
    {
        if ($this->jobsPage === null) {
            return [];
        }

        return ['meta' => ['jobs' => [
            'current_page' => $this->jobsPage->currentPage(),
            'last_page' => $this->jobsPage->lastPage(),
            'per_page' => $this->jobsPage->perPage(),
            'total' => $this->jobsPage->total(),
        ]]];
    }

    private function narrativeProfile(CompanyProfile $profile): array
    {
        return [
            ...$profile->only([
                'industry', 'size', 'employee_count', 'founded_year', 'social_links', 'cover_url', 'office_photos',
                'history', 'mission', 'culture', 'work_conditions', 'benefits', 'development', 'hiring_process',
                'short_description', 'industry_id', 'country_code', 'public_address', 'public_email', 'public_phone',
                'linkedin_url', 'facebook_url', 'company_languages', ...CompanyProfile::PUBLIC_DETAIL_FIELDS,
            ]),
            'industry' => $this->localizedName($profile, 'industry') ?? $profile->industry,
            ...($this->jobsPage === null ? [] : [
                'company_size' => CompanySize::code($profile->size),
                'location' => [
                    'country' => $this->localizedName($profile, 'country'),
                    'region' => $this->localizedName($profile, 'region'),
                    'city' => $this->localizedName($profile, 'city'),
                ],
            ]),
            'company_languages' => $profile->company_languages ?? [],
            'social_links' => $profile->social_links ?? [],
            'postal_code' => filled($profile->public_address) ? $profile->postal_code : null,
            'company_history' => $profile->history,
            'office_photos' => CompanyMedia::officePhotos($profile),
            ...array_filter($profile->only(CompanyProfile::NARRATIVE_DOCUMENTS)),
        ];
    }

    private function localizedName(CompanyProfile $profile, string $field): ?string
    {
        $relation = $field.'Reference';
        $entry = $profile->relationLoaded($relation) ? $profile->getRelation($relation) : null;

        return $entry === null ? null : ReferenceCatalog::label($entry, app()->getLocale(), config('app.fallback_locale'));
    }
}
