<?php

namespace Database\Seeders;

use App\Models\Companies\Company;
use App\Models\Geography\City;
use App\Models\JobCategories\JobType;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use App\Support\Settings\SystemSeedCatalog;
use Database\Factories\JobCategories\CatalogOccupation;
use Database\Seeders\Support\InitialAccounts;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class DevelopmentSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $this->callWith(SystemSeeder::class, ['includeTaxonomy' => false]);
        DB::transaction($this->seedFixtures(...), attempts: 3);
        $this->call([
            UsersSeeder::class, HiringScenarioSeeder::class, DevelopmentMediaSeeder::class, CompaniesSeeder::class,
            RecruitmentDocumentsSeeder::class, ModerationSeeder::class,
        ]);
    }

    private function seedFixtures(): void
    {
        $labels = SystemSeedCatalog::references();
        $jobTypes = JobType::query()->whereIn('slug', array_keys($labels['employment_types']))->orderBy('id')->get();
        $occupations = CatalogOccupation::load(['251203', '251208', '251901', '251207', '251111', '351203'])->values();
        $skills = collect(['PHP', 'Laravel', 'Vue.js', 'React', 'JavaScript', 'Node.js', 'Python', 'HTML', 'CSS', 'Tailwind', 'MySQL', 'PostgreSQL', 'Git', 'Docker', 'AWS'])
            ->map(static fn (string $name) => Skill::firstOrCreate(['name' => $name]));

        $cities = City::query()->where('type', 'city')->where('is_active', true)
            ->whereRelation('country', 'code', 'LT')->whereIn('name', ['Vilnius', 'Kaunas', 'Klaipėda', 'Šiauliai', 'Panevėžys'])
            ->orderBy('id')->get()->keyBy('name');
        $headquarters = $cities->get('Vilnius') ?? $cities->firstOrFail();
        $offices = $cities->values();
        $employerCredentials = InitialAccounts::credentials('employer');
        $employer = InitialAccounts::account($employerCredentials['email'], User::factory()->employer()->state($employerCredentials), 'Test Employer');
        $this->company($employer, 'tech-corp', 5, $jobTypes, $occupations, $skills, $headquarters, 'Tech Corp');
        foreach (range(1, 20) as $index) {
            $owner = InitialAccounts::account("owner-{$index}@jobboard.test", User::factory()->employer());
            $this->company($owner, 'company-'.$index, 2 + $index % 5, $jobTypes, $occupations, $skills, $offices[$index % $offices->count()]);
        }

        foreach (range(1, 10) as $index) {
            $candidate = InitialAccounts::account("candidate-{$index}@jobboard.test", User::factory()->seeker());
            if ($candidate->wasRecentlyCreated) {
                $candidate->skills()->attach($skills->slice($index, 2 + $index % 4)->pluck('id'));
            }
        }
        $candidateCredentials = InitialAccounts::credentials('candidate');
        $candidate = InitialAccounts::account($candidateCredentials['email'], User::factory()->seeker()->state($candidateCredentials), 'Test Seeker');
        if ($candidate->wasRecentlyCreated) {
            $candidate->skills()->attach($skills->take(3)->pluck('id'));
        }
    }

    private function company(User $owner, string $slug, int $jobs, Collection $jobTypes, Collection $occupations, Collection $skills, City $city, ?string $name = null): void
    {
        if (! $owner->wasRecentlyCreated || ! $owner->isEmployer()) {
            return;
        }
        $company = Company::query()->where('slug', $slug)->first();
        if ($company && $company->user_id !== $owner->id) {
            return;
        }
        $company ??= Company::factory()->for($owner, 'user')->create([
            ...array_filter(['slug' => $slug, 'name' => $name]), 'description' => null, 'website' => null,
        ]);
        foreach (range(1, $jobs) as $index) {
            $jobSlug = $slug.'-position-'.$index;
            if ($company->jobs()->where('slug', $jobSlug)->exists()) {
                continue;
            }

            if ($occupations->isEmpty()) {
                continue;
            }
            $occupation = $occupations[($index - 1) % $occupations->count()];
            $job = JobListing::factory()->for($company)->forOccupation($occupation, [
                'location' => ['country' => 'LT', 'city_id' => $city->id, 'region_id' => $city->region_id, 'city_name' => $city->name,
                    'latitude' => $city->latitude, 'longitude' => $city->longitude],
                'summary' => 'Join '.$company->name.' to develop and support tools for the recruitment team.',
                'work_format' => 'hybrid', 'application' => ['method' => 'internal'],
                'salary' => ['min' => 1800 + $index * 150, 'max' => 2400 + $index * 200, 'currency' => 'EUR',
                    'period' => 'monthly', 'tax_type' => 'gross', 'visible' => true],
            ])->published()->create([
                'description' => 'Work with the team at '.$company->name.' as '.$occupation->name.'. Plan weekly improvements, share findings with colleagues and review results with your mentor.',
                'country' => 'LT', 'city' => $city->name, 'location' => $city->name.' · LT',
                'salary_range' => null, 'expires_at' => now()->addDays(45),
                'slug' => $jobSlug,
                'job_type_id' => $jobTypes[($index - 1) % $jobTypes->count()]->id,
            ]);
            $job->skills()->attach($skills->slice($index, 1 + $index % 4)->pluck('id'));
        }
    }
}
