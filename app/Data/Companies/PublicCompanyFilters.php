<?php

namespace App\Data\Companies;

final readonly class PublicCompanyFilters
{
    public const SORTS = ['relevance', 'company_name', 'newest_companies', 'oldest_companies',
        'active_jobs_count', 'employees_count', 'recently_updated'];

    public const REFERENCE_LISTS = [
        'industry_ids' => 'industries',
        'business_model_ids' => 'business_models',
        'benefit_ids' => 'benefits',
        'technology_ids' => 'technologies',
        'culture_ids' => 'culture_attributes',
        'facility_ids' => 'workplace_facilities',
        'certification_ids' => 'company_certification_types',
    ];

    public const CAREER_FLAGS = [
        'internships_available', 'apprenticeships_available', 'junior_positions_available',
        'mentorship_available', 'internal_training_available', 'international_transfer_available',
    ];

    public function __construct(
        public ?string $search,
        public ?int $id,
        public ?string $countryCode,
        public ?int $industryId,
        public ?string $size,
        public bool $verifiedOnly,
        public bool $hiringOnly,
        public array $criteria = [],
    ) {}
}
