<?php

namespace Database\Seeders;

use App\Enums\Companies\CompanyLocationType;
use App\Enums\Companies\CompanyProfileVisibility;
use App\Enums\Companies\CompanySize;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Companies\CompanyType;
use App\Enums\CompanyTeams\TeamMemberRole;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyOffice;
use App\Models\Geography\City;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Users\User;
use App\Services\JobCategories\ReferenceCatalog;
use Database\Seeders\Support\CompanyFiles;
use Database\Seeders\Support\CompanyRecruitment;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

final class CompaniesSeeder extends Seeder
{
    private const PREFIXES = [
        'Amber Strand', 'Baltic Quay', 'Cedar Bridge', 'Dune Track', 'East Fen', 'Fjord Gate',
        'Granite Reach', 'Harbour Hill', 'Iron Birch', 'Juniper Bay', 'Kestrel Valley', 'Linden Dock',
        'Meadow Rail', 'North Elm', 'Oak Reach', 'Pine Loop', 'Quartz Meadow', 'River Signal',
        'Silver Reed', 'Tall Birch', 'Union Weald', 'Vale Spring', 'White Fern', 'Yew Forest',
        'Azure Inlet', 'Blue Moor', 'Copper Heath', 'Field Passage', 'Green Ridge', 'Loam Trail',
    ];

    private const CITIES = [
        ['LT', 'Vilnius', 'Europe/Vilnius'], ['LT', 'Kaunas', 'Europe/Vilnius'], ['LT', 'Klaipėda', 'Europe/Vilnius'],
        ['LV', 'Rīga', 'Europe/Riga'], ['EE', 'Tallinn', 'Europe/Tallinn'], ['PL', 'Warszawa', 'Europe/Warsaw'],
        ['DE', 'Berlin', 'Europe/Berlin'], ['FI', 'Helsinki', 'Europe/Helsinki'], ['SE', 'Stockholm', 'Europe/Stockholm'],
        ['NL', 'Amsterdam', 'Europe/Amsterdam'], ['LT', 'Šiauliai', 'Europe/Vilnius'], ['LT', 'Panevėžys', 'Europe/Vilnius'],
    ];

    private const CONTACTS = ['general_email' => 'hello', 'hr_email' => 'people', 'recruitment_email' => 'careers', 'support_email' => 'help'];

    public function run(CompanyRecruitment $recruitment, CompanyFiles $files): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $this->call(TablerAvatarsSeeder::class);
        $references = ReferenceEntry::query()->whereIn('kind', [
            'industries', 'legal_forms', 'ownership_types', 'business_models', 'benefits', 'technologies', 'culture_attributes',
            'social_platforms', 'workplace_facilities', 'hiring_stage_templates',
        ])->where('active', true)->get()->groupBy('kind')->map(fn ($rows) => $rows->keyBy('code'));
        $cities = $this->cities();
        if ($cities->isEmpty()) {
            throw new RuntimeException('Run the system geography seeder before loading companies.');
        }
        $sectorData = require database_path('data/company-management/sectors.php');
        $accountIds = [];
        $count = 0;
        foreach ($sectorData as $industry => $sector) {
            for ($position = 0; $position < $sector[0]; $position++, $count++) {
                $referenceIndustry = $industry === 'technology' ? 'software-development' : $industry;
                $showcase = $count === 0;
                $name = $showcase ? 'Baltic Digital Systems' : self::PREFIXES[$position].' '.$sector[1];
                $slug = Str::slug($name);
                $location = $cities->get($count % $cities->count());
                $company = DB::transaction(function () use ($slug, $name, $referenceIndustry, $sector, $references, $cities, $count, $showcase) {
                    $owner = $this->owner($slug, $name);

                    return $owner ? $this->company(
                        $owner, $name, $slug, $referenceIndustry, $sector, $references, $cities, $count, $showcase,
                    ) : null;
                }, attempts: 3);
                if ($company === null) {
                    continue;
                }

                $recruitment->populate($company, $sector, $location, $count, $showcase);
                $files->populate($company, $industry, $sector, $count, $showcase);
                array_push($accountIds, $company->user_id, ...$company->members()->pluck('user_id')->all(), ...$company->applications()->pluck('user_id')->all());
            }
        }

        $this->callWith(UserAvatarsSeeder::class, ['accountIds' => array_values(array_unique($accountIds))]);
    }

    /** @return Collection<int, City> */
    private function cities(): Collection
    {
        $cities = City::query()->where('type', 'city')->where('is_active', true)
            ->whereIn('name', array_column(self::CITIES, 1))->with('country')->orderByDesc('population')->get();

        return collect(self::CITIES)->map(fn (array $wanted) => $cities
            ->first(fn (City $city) => $city->name === $wanted[1] && $city->country->code === $wanted[0]))->filter()->values();
    }

    private function owner(string $slug, string $companyName): ?User
    {
        $email = Str::limit($slug, 46, '').'@companies.jobboard.test';
        if (Company::query()->where('slug', $slug)->exists()
            || User::query()->where('email', 'like', Str::limit($slug, 46, '').'%@companies.%.jobboard.test')->exists()) {
            return null;
        }
        $owner = $this->account($email, 'Owner · '.$companyName);

        return $owner->wasRecentlyCreated ? $owner : null;
    }

    private function account(string $email, string $name): User
    {
        return User::query()->where('email', $email)->first()
            ?? User::factory()->employer()->create([
                'name' => $name, 'email' => $email, 'password' => Hash::make(Str::random(48), ['rounds' => 4]),
            ]);
    }

    private function company(User $owner, string $name, string $slug, string $industry, array $sector, Collection $references, Collection $cities, int $index, bool $showcase): ?Company
    {
        $bySlug = Company::query()->where('slug', $slug)->first();
        if ($bySlug !== null && $bySlug->user_id !== $owner->id) {
            return null;
        }
        $company = $bySlug ?? Company::unguarded(fn () => $owner->company()->create([
            'name' => $name, 'slug' => $slug, 'website' => url('/companies/'.$slug),
            'created_at' => now()->subMonths(13 + $index % 18),
            'description' => $name.' '.$sector[4].'. The opening descriptions show expected work, collaboration and next steps for candidates.',
            'company_status' => match (true) {
                $index === 197 => CompanyStatus::Draft,
                $index === 198 => CompanyStatus::Inactive,
                $index === 199 => CompanyStatus::Suspended,
                default => CompanyStatus::Active,
            },
        ]));

        if ($index === 195) {
            $company->publicProfile()->firstOrCreate();

            return $company;
        }
        $city = $cities->get($index % $cities->count());
        $employees = $showcase ? 185 : [1, 7, 37, 145, 410, 1800, 6200, 24, 55, 87, 203, 352][$index % 12];
        $mainIndustry = $references->get('industries')?->get($industry);
        $timezone = $this->timezone($city);
        $founded = $showcase ? 2016 : 1998 + $index % 24;
        $mode = $this->workModes($sector[2]);
        $conditions = $mode === ['office'] ? 'Work is carried out at the site. Teams agree shift handovers before publication of a roster.'
            : 'Office attendance and remote eligibility are agreed individually for each advertised role.';
        $company->publicProfile()->firstOrCreate([], [
            'legal_name' => $name,
            'short_name' => $name,
            'tagline' => ucfirst($sector[5]),
            'country_code' => $city->country->code,
            'city_id' => $city->id,
            'region_id' => $city->region_id,
            'industry_id' => $mainIndustry?->id,
            'industry' => $mainIndustry?->name,
            'short_description' => $name.' '.$sector[4].'.',
            'mission' => 'Our mission is to '.$sector[5].'.',
            'vision' => 'Expand in the region through repeatable procedures and transparent customer handovers.',
            'values' => 'Clear ownership, evidence-led decisions and practical support for colleagues.',
            'history' => "Founded in {$founded} in {$city->name}. The first team grew by documenting repeatable service processes.",
            'culture' => 'Teams share decisions in writing and bring process improvements to fortnightly reviews.',
            'work_conditions' => $conditions,
            'products_services' => ucfirst($sector[4]).'.',
            'career_development_description' => 'New starters practise core tasks with a mentor before taking on independent assignments.',
            'public_email' => 'careers@'.$this->domain($slug),
            'public_address' => $city->name,
            'office_latitude' => $city->latitude,
            'office_longitude' => $city->longitude,
            'office_hours' => 'Mon–Fri, 09:00–17:00 by appointment',
            'accessibility_info' => 'Agree any access or interview adaptations with the recruitment coordinator before your visit.',
            'founded_year' => $founded,
            'employee_count' => $employees,
            'size' => CompanySize::forEmployees($employees)?->value,
            'company_type' => match ($industry) {
                'education' => CompanyType::EducationalInstitution,
                'healthcare' => CompanyType::HealthcareInstitution,
                default => $employees === 1 ? CompanyType::SelfEmployed : CompanyType::PrivateCompany,
            },
            'ownership_type_id' => $references->get('ownership_types')?->get('private')?->id,
            'profile_visibility' => $index === 196 ? CompanyProfileVisibility::Private : CompanyProfileVisibility::Public,
            'registration_country_id' => $city->country_id,
            'legal_form_id' => $city->country->code === 'LT' ? $references->get('legal_forms')?->get($employees === 1 ? 'lt-individual-activity' : 'lt-uab')?->id : null,
            'registration_date' => $founded.'-03-16',
            'registration_authority' => $city->country->code === 'LT' && $employees > 1 ? 'Registrų centras' : null,
            'careers_url' => url('/companies/'.$slug).'?tab=jobs',
            'work_modes' => $mode,
            'employment_types' => $showcase ? ['full-time', 'part-time', 'internship'] : ['full-time', $index % 3 === 0 ? 'part-time' : 'contract'],
            'company_languages' => $showcase ? ['lt', 'en', 'pl'] : array_values(array_unique(['en', $city->country->code === 'SE' ? 'sv' : strtolower($city->country->code)])),
            'career' => ['internships_available' => $showcase || $index % 5 === 0, 'junior_positions_available' => $index % 4 === 0,
                'mentorship_available' => $showcase || $index % 3 === 0],
            'compensation' => ['salary_transparency_policy' => $index % 3 === 0 ? 'always_disclosed' : 'disclosed_during_recruitment',
                'salary_payment_frequency' => 'monthly', 'salary_review_frequency' => 'annually'],
            'workplace' => ['schedule_types' => [$mode === ['office'] ? 'shift' : 'flexible'], 'standard_working_hours_per_week' => 40],
            'settings' => ['default_locale' => 'en', 'default_job_publication_duration' => 45, 'default_timezone' => $timezone],
            'translations' => [
                'lt' => [
                    'description' => $name.' veiklą pradėjo '.$founded.' m. Naujus darbuotojus su komandos darbo eiga supažindina mentorius.',
                    'short_description' => $name.'. Pagrindinis biuras – '.$city->name.'.',
                    'vision' => 'Nuosekliai gerinti paslaugas ir aiškiai paaiškinti savo darbo sprendimus.',
                ],
            ],
        ]);
        if ($index >= 195) {
            return $company;
        }

        $office = $this->offices($company, $city, $cities, $sector[2], $references, $employees, $index, $showcase);
        $this->departments($company, $office, $sector[9], $employees, $showcase);
        $this->members($company, $owner, $employees, $showcase);
        $this->contacts($company, $references, $slug);
        $this->selections($company, $references, $sector, $industry, $index, $showcase);
        $this->stages($company, $references, $showcase);

        return $company;
    }

    private function offices(Company $company, City $headquarters, Collection $cities, string $scene, Collection $references, int $employees, int $index, bool $showcase): CompanyOffice
    {
        $count = $showcase ? 3 : ($employees === 1 ? 1 : min($cities->count(), 1 + $index % 5));
        $officeSet = collect([$headquarters]);
        if ($showcase) {
            $officeSet = $cities->whereIn('name', ['Vilnius', 'Kaunas', 'Klaipėda'])->values()->whenEmpty(fn () => collect([$headquarters]));
        } else {
            for ($position = 1; $position < $count; $position++) {
                $officeSet->push($cities->get(($index + $position) % $cities->count()));
            }
        }

        $head = null;
        foreach ($officeSet as $position => $city) {
            $type = $position === 0 ? CompanyLocationType::Headquarters : match ($scene) {
                'logistics' => CompanyLocationType::Warehouse,
                'manufacturing' => CompanyLocationType::Factory,
                'restaurant' => CompanyLocationType::Restaurant,
                'hospitality' => CompanyLocationType::Hotel,
                'retail' => CompanyLocationType::Store,
                'science' => CompanyLocationType::Laboratory,
                default => CompanyLocationType::RegionalOffice,
            };
            $suffix = $position === 0 ? 'Headquarters' : ($showcase ? ($position === 1 ? 'Development Office' : 'Support Office') : str_replace('_', ' ', ucfirst($type->value)));
            $office = $company->offices()->firstOrCreate(['name' => $city->name.' '.$suffix], [
                'location_type' => $type, 'country_id' => $city->country_id, 'region_id' => $city->region_id, 'city_id' => $city->id,
                'latitude' => $city->latitude, 'longitude' => $city->longitude, 'timezone' => $this->timezone($city),
                'opening_hours' => 'Weekdays, appointments coordinated by the local team.',
                'accessibility_description' => 'Contact the local office to arrange a step-free meeting space or a video visit.',
                'facility_ids' => $references->get('workplace_facilities')?->only(['meeting-rooms', 'accessible-entrance', 'quiet-room'])->pluck('id')->values()->all(),
                'employees_count' => max(1, intdiv($employees, max(1, $officeSet->count()))),
                'is_headquarters' => $position === 0, 'is_active' => true, 'is_public' => true,
            ]);
            $head ??= $office;
        }

        return $head;
    }

    private function departments(Company $company, CompanyOffice $office, array $names, int $employees, bool $showcase): void
    {
        if ($showcase) {
            $names = ['Backend Development', 'Frontend Development', 'Quality Assurance', 'Infrastructure', 'Customer Support', 'Marketing', 'Sales', 'Accounting'];
        }
        $top = $company->departments()->firstOrCreate(['name' => 'Management'], [
            'icon' => 'lucide:network', 'location_id' => $office->id, 'is_public' => true, 'sort_order' => 0,
        ]);
        $departments = $employees === 1 ? ['Operations'] : ['Human Resources', ...$names];
        foreach ($departments as $index => $name) {
            $company->departments()->firstOrCreate(['name' => $name], [
                'parent_id' => $top->id, 'description' => $name.' responsibilities and training are tracked within this team.',
                'icon' => 'lucide:user-group', 'sort_order' => ($index + 1) * 10, 'location_id' => $office->id, 'is_public' => true,
            ]);
        }
    }

    private function members(Company $company, User $owner, int $employees, bool $showcase): void
    {
        $company->members()->firstOrCreate(['user_id' => $owner->id], [
            'role' => TeamMemberRole::CompanyOwner, 'position' => 'Managing Director', 'permissions' => [], 'active' => true, 'joined_at' => now()->subYear(),
        ]);
        if ($employees === 1) {
            return;
        }
        $department = $company->departments()->where('name', 'Human Resources')->firstOrFail();
        $roles = $showcase ? [TeamMemberRole::HrManager, TeamMemberRole::Recruiter, TeamMemberRole::HiringManager, TeamMemberRole::Interviewer]
            : [TeamMemberRole::HrManager, TeamMemberRole::Recruiter];
        foreach ($roles as $position => $role) {
            $email = 'team-'.($position + 1).'@'.$this->domain($company->slug);
            $member = $this->account($email, match ($position) {
                0 => 'Mara Vėjūnė', 1 => 'Jonas Žeimys', 2 => 'Ieva Giraitė', default => 'Tomas Meldinis',
            });
            if ($member->wasRecentlyCreated) {
                $company->members()->firstOrCreate(['user_id' => $member->id], [
                    'role' => $role, 'position' => Str::headline($role->value), 'department_id' => $department->id,
                    'permissions' => [], 'active' => true, 'joined_at' => now()->subMonths(7 - $position),
                ]);
            }
        }
    }

    private function contacts(Company $company, Collection $references, string $slug): void
    {
        foreach (self::CONTACTS as $kind => $mailbox) {
            $company->contacts()->firstOrCreate(['kind' => $kind, 'value' => $mailbox.'@'.$this->domain($slug)], [
                'preferred_contact_method' => 'email', 'contact_hours' => '09:00–17:00 local time', 'is_public' => $kind !== 'hr_email',
            ]);
        }
        $linkedin = $references->get('social_platforms')?->get('linkedin');
        if ($linkedin !== null) {
            $company->socialLinks()->firstOrCreate(['platform_id' => $linkedin->id], [
                'url' => 'https://www.linkedin.com/sharing/share-offsite/?url='.rawurlencode(url('/companies/'.$slug)),
                'label' => 'Share this company profile', 'sort_order' => 10, 'is_public' => true,
            ]);
        }
    }

    private function selections(Company $company, Collection $references, array $sector, string $industry, int $index, bool $showcase): void
    {
        $selections = [
            'industries' => $industry === 'software-development' ? ['business-software'] : [],
            'benefits' => $showcase ? $sector[7] : array_slice($sector[7], 0, 3 + $index % 3),
            'technologies' => $showcase ? $sector[6] : array_slice($sector[6], 0, 3 + $index % 4),
            'business_models' => match ($sector[2]) {
                'software' => ['b2b', 'saas'], 'retail', 'restaurant', 'hospitality' => ['b2c', 'retail'],
                'manufacturing' => ['b2b', 'manufacturing'], 'finance', 'design' => ['b2b', 'consulting'],
                default => ['b2b', 'service-company'],
            },
            'culture_attributes' => $showcase ? ['teamwork', 'innovation', 'transparency', 'autonomy', 'continuous-learning']
                : ['teamwork', $index % 2 === 0 ? 'responsibility' : 'transparency', $index % 3 === 0 ? 'mentorship' : 'customer-focus'],
        ];

        foreach ($selections as $kind => $codes) {
            foreach ($codes as $code) {
                $reference = $references->get($kind)?->get($code);
                if ($reference) {
                    $company->catalogSelections()->firstOrCreate(['reference_id' => $reference->id], ['kind' => $kind, 'is_public' => true]);
                }
            }
        }
    }

    private function stages(Company $company, Collection $references, bool $showcase): void
    {
        $template = $references->get('hiring_stage_templates') ?? collect();
        $stages = ['application', 'resume-review', 'recruiter-interview', ...($showcase ? ['technical-interview', 'practical-assignment', 'final-interview'] : []), 'job-offer'];
        foreach ($stages as $position => $code) {
            $reference = $template->get($code);
            if ($reference === null) {
                continue;
            }

            $company->hiringStages()->firstOrCreate(['stage_type_id' => $reference->id], [
                'name' => $reference->name,
                'description' => match ($code) {
                    'application' => 'Submit an application through this listing.',
                    'resume-review' => 'Recruiters check experience against the criteria published in the listing.',
                    'practical-assignment' => 'Try a short role-specific exercise with instructions sent in advance.',
                    'job-offer' => 'The recruiter contacts the candidate to review a written proposal.',
                    default => 'Meet a recruiter or your future colleagues. The invitation includes the agenda.',
                },
                'estimated_duration' => str_contains($code, 'interview') ? 45 : 2,
                'duration_unit' => str_contains($code, 'interview') ? 'minutes' : 'days',
                'is_optional' => $code === 'practical-assignment', 'is_public' => true,
                'translations' => ['lt' => ['name' => ReferenceCatalog::label($reference, 'lt')]],
                'sort_order' => $position * 10,
            ]);
        }
    }

    private function timezone(City $city): string
    {
        return collect(self::CITIES)->first(fn (array $entry) => $entry[0] === $city->country->code)[2] ?? 'UTC';
    }

    private function domain(string $slug): string
    {
        return rtrim(Str::limit($slug, 48, ''), '-').'.example';
    }

    private function workModes(string $scene): array
    {
        return match ($scene) {
            'software', 'design', 'finance', 'education' => ['office', 'hybrid', 'remote'],
            'healthcare', 'logistics', 'retail' => ['office', 'hybrid'],
            default => ['office'],
        };
    }
}
