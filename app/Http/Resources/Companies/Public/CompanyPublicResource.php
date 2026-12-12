<?php

namespace App\Http\Resources\Companies\Public;

use App\Enums\Companies\CompanySize;
use App\Http\Resources\Jobs\JobListResource;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Services\Companies\CompanyMedia;
use App\Services\Companies\PublicCompanyContent;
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
        $description = PublicCompanyContent::description($this->resource);

        return [
            ...parent::toArray($request),
            'demonstration' => $this->whenLoaded('user', fn ($user) => (bool) $user->is_demo),
            'description_document' => $this->whenNotNull($description === null ? null : $profile?->descriptionDocumentMatching($description)),
            'profile' => $this->whenLoaded('publicProfile', fn () => $profile instanceof CompanyProfile ? $this->narrativeProfile($profile) : null),
            'sections' => $this->when($this->jobsPage !== null && $profile !== null, fn () => new CompanyPublicSectionsResource($this->resource)),
            'job_directions' => $this->whenLoaded('jobDirections'),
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
        $business = $profile->discloses('business_information');
        $counts = $profile->discloses('employees_count');
        $contact = $profile->discloses('company_contact_details');
        $location = $profile->discloses('headquarters_address');
        $media = $profile->discloses('media_gallery');
        $locale = app()->getLocale();
        $narratives = [];
        foreach (['history', 'mission', 'culture', 'work_conditions', 'benefits', 'development', 'hiring_process',
            'short_description', ...CompanyProfile::MANAGEMENT_NARRATIVES] as $key) {
            $allowed = match ($key) {
                'hiring_process' => $profile->discloses('hiring_process'),
                'compensation_description' => $profile->discloses('salary_policy'),
                default => $business,
            };
            $original = $profile->getAttribute($key);
            $narratives[$key] = $allowed ? $profile->translated($key, $locale, $original) : null;
            $document = $key.'_document';
            if ($allowed && $narratives[$key] === $original && in_array($document, CompanyProfile::NARRATIVE_DOCUMENTS, true)
                && $profile->getAttribute($document) !== null) {
                $narratives[$document] = $profile->getAttribute($document);
            }
        }

        return [
            ...$narratives,
            'industry' => $business ? (PublicCompanyContent::relationLabel($profile, 'industryReference') ?? $profile->industry) : null,
            'industry_id' => $business ? $profile->industry_id : null,
            'size' => $counts ? $profile->size : null,
            'employee_count' => $counts ? $profile->employee_count : null,
            'founded_year' => $business ? $profile->founded_year : null,
            'cover_url' => $media && CompanyMedia::isPublic($profile, basename($profile->cover_url ?? '')) ? $profile->cover_url : null,
            'gallery' => $this->when($this->jobsPage !== null, fn () => $media ? CompanyMedia::publicGallery($profile, $locale) : []),
            'office_photos' => $media ? CompanyMedia::officePhotos($profile) : [],
            'country_code' => $location ? $profile->country_code : null,
            'public_address' => $location ? $profile->public_address : null,
            'postal_code' => $location && filled($profile->public_address) ? $profile->postal_code : null,
            'office_latitude' => $location ? $profile->office_latitude : null,
            'office_longitude' => $location ? $profile->office_longitude : null,
            'office_hours' => $location ? $profile->office_hours : null,
            'arrival_instructions' => $location ? $profile->arrival_instructions : null,
            'accessibility_info' => $location ? $profile->accessibility_info : null,
            'products_services' => $business ? $profile->translated('products_services', $locale, $profile->products_services) : null,
            'public_email' => $contact ? $profile->public_email : null,
            'public_phone' => $contact ? $profile->public_phone : null,
            'careers_url' => $contact ? $profile->careers_url : null,
            'linkedin_url' => $contact ? $profile->linkedin_url : null,
            'facebook_url' => $contact ? $profile->facebook_url : null,
            'social_links' => $contact ? $profile->social_links ?? [] : [],
            'company_languages' => $business ? $profile->company_languages ?? [] : [],
            'company_history' => $narratives['history'],
            ...($this->jobsPage === null ? [] : [
                'tagline' => $business ? $profile->translated('tagline', $locale, $profile->tagline) : null,
                'short_name' => $business ? $profile->short_name : null,
                'company_type' => $business ? $profile->company_type?->value : null,
                'ownership_type' => $business ? PublicCompanyContent::relationLabel($profile, 'ownershipType') : null,
                'company_size' => $counts ? CompanySize::code($profile->size) : null,
                'size_group' => $counts ? $profile->sizeGroup()?->value : null,
                'location' => [
                    'country' => $location ? PublicCompanyContent::relationLabel($profile, 'countryReference') : null,
                    'region' => $location ? PublicCompanyContent::relationLabel($profile, 'regionReference') : null,
                    'city' => $location ? PublicCompanyContent::relationLabel($profile, 'cityReference') : null,
                ],
            ]),
        ];
    }
}
