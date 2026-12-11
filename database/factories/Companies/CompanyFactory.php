<?php

namespace Database\Factories\Companies;

use App\Actions\Companies\ManageCompanyMedia;
use App\Enums\Companies\CompanyLocationType;
use App\Enums\Companies\CompanyMediaType;
use App\Enums\Companies\CompanyProfileVisibility;
use App\Enums\Companies\CompanySize;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Jobs\JobWorkMode;
use App\Models\Companies\Company;
use App\Models\Geography\City;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Database\Factories\CompanyTeams\CompanyMemberFactory;
use Database\Seeders\Support\DemoMediaFiles;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = $this->faker->company();

        return [
            'user_id' => User::factory()->employer(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::random(4),
            'description' => $this->faker->paragraph(),
            'logo' => null,
            'website' => $this->faker->url(),
        ];
    }

    public function minimal(): static
    {
        return $this->state(fn () => ['description' => null, 'website' => null]);
    }

    public function startup(): static
    {
        return $this->has(CompanyProfileFactory::new()->state([
            'employee_count' => 7, 'size' => CompanySize::Micro->value,
        ]), 'publicProfile');
    }

    public function enterprise(): static
    {
        return $this->has(CompanyProfileFactory::new()->state([
            'employee_count' => 2200, 'size' => CompanySize::Enterprise->value,
        ]), 'publicProfile');
    }

    public function remoteFirst(): static
    {
        return $this->has(CompanyProfileFactory::new()->state([
            'work_modes' => [JobWorkMode::Remote->value],
        ]), 'publicProfile');
    }

    public function verified(): static
    {
        return $this->state(fn () => ['verified_at' => now()]);
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['verified_at' => null]);
    }

    public function suspended(): static
    {
        return $this->state(fn () => ['company_status' => CompanyStatus::Suspended]);
    }

    public function withMultipleOffices(): static
    {
        return $this->withOffices(3);
    }

    public function withOffices(int $count): static
    {
        $offices = CompanyOfficeFactory::new()->count($count)->sequence(
            ['is_headquarters' => true, 'location_type' => CompanyLocationType::Headquarters],
            ...array_fill(0, max(0, $count - 1), ['is_headquarters' => false]),
        );

        return $this->has($offices, 'offices');
    }

    public function international(): static
    {
        return $this->afterCreating(function (Company $company): void {
            $headquarters = City::factory()->create();
            $branch = City::factory()->create();
            CompanyOfficeFactory::new()->for($company)->inCity($headquarters)->headquarters()->create();
            CompanyOfficeFactory::new()->for($company)->inCity($branch)->create();
        });
    }

    public function withBenefits(): static
    {
        return $this->has(CompanyCatalogSelectionFactory::new(), 'catalogSelections');
    }

    public function withTechnologies(): static
    {
        return $this->afterCreating(function (Company $company): void {
            $reference = ReferenceEntry::unguarded(function (): ReferenceEntry {
                $category = ReferenceEntry::query()->firstOrCreate(
                    ['kind' => 'technology_categories', 'code' => 'frameworks'], ['name' => 'Software frameworks', 'active' => true],
                );

                return ReferenceEntry::query()->firstOrCreate(
                    ['kind' => 'technologies', 'code' => 'laravel'], ['name' => 'Laravel', 'active' => true, 'parent_id' => $category->getKey()],
                );
            });
            CompanyCatalogSelectionFactory::new()->for($company)->withReference($reference)->create();
        });
    }

    public function withDepartments(): static
    {
        return $this->has(CompanyDepartmentFactory::new()->count(3), 'departments');
    }

    public function withTeam(): static
    {
        return $this->has(CompanyMemberFactory::new()->count(2), 'members');
    }

    public function withActiveJobs(): static
    {
        return $this->has(JobListing::factory()->published()->count(3), 'jobs');
    }

    public function withoutJobs(): static
    {
        return $this->has(JobListing::factory()->count(0), 'jobs');
    }

    public function withDocuments(): static
    {
        return $this->has(CompanyDocumentFactory::new()->published(), 'documents');
    }

    public function withGallery(): static
    {
        return $this->afterCreating(function (Company $company): void {
            $media = app(ManageCompanyMedia::class);
            $owner = $company->user()->firstOrFail();
            foreach (['onboarding', 'design', 'software'] as $scene) {
                $media->upload($company, $owner, CompanyMediaType::Office,
                    DemoMediaFiles::image($scene));
            }
        });
    }

    public function fullyPopulated(): static
    {
        return $this->has(CompanyProfileFactory::new()->withPublicOffice()->state([
            'profile_visibility' => CompanyProfileVisibility::Public,
            'tagline' => 'A complete fictional company profile',
        ]), 'publicProfile')
            ->withMultipleOffices()->withBenefits()->withTechnologies()->withDepartments()->withTeam()->withActiveJobs()->withDocuments()->withGallery();
    }
}
