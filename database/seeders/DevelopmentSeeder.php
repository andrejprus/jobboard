<?php

namespace Database\Seeders;

use App\Models\Companies\Company;
use App\Models\JobCategories\JobType;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use App\Support\Settings\SystemSeedCatalog;
use Database\Factories\JobCategories\CatalogOccupation;
use Database\Factories\Users\UserFactory;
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
            DemoUsersSeeder::class, HiringScenarioSeeder::class, DevelopmentMediaSeeder::class, DemoCompaniesSeeder::class,
            RecruitmentDocumentsSeeder::class,
        ]);
    }

    private function seedFixtures(): void
    {
        $labels = SystemSeedCatalog::references();
        $jobTypes = JobType::query()->whereIn('slug', array_keys($labels['employment_types']))->orderBy('id')->get();
        $occupations = CatalogOccupation::load(['251203', '251208', '251901', '251207', '251111', '351203'])->values();
        $skills = collect(['PHP', 'Laravel', 'Vue.js', 'React', 'JavaScript', 'Node.js', 'Python', 'HTML', 'CSS', 'Tailwind', 'MySQL', 'PostgreSQL', 'Git', 'Docker', 'AWS'])
            ->map(static fn (string $name) => Skill::firstOrCreate(['name' => $name]));

        $employerCredentials = config('identity.development_sign_in.employer');
        $employer = $this->demoUser($employerCredentials['email'], User::factory()->employer()->state($employerCredentials), 'Test Employer');
        $this->company($employer, 'tech-corp', 5, $jobTypes, $occupations, $skills, 'Tech Corp');
        foreach (range(1, 20) as $index) {
            $owner = $this->demoUser("owner-{$index}@demo.jobboard.test", User::factory()->employer());
            $this->company($owner, 'demo-company-'.$index, 2 + $index % 5, $jobTypes, $occupations, $skills);
        }

        foreach (range(1, 10) as $index) {
            $candidate = $this->demoUser("candidate-{$index}@demo.jobboard.test", User::factory()->seeker());
            if ($candidate->is_demo && ! $candidate->skills()->exists()) {
                $candidate->skills()->attach($skills->slice($index, 2 + $index % 4)->pluck('id'));
            }
        }
        $candidateCredentials = config('identity.development_sign_in.candidate');
        $candidate = $this->demoUser($candidateCredentials['email'], User::factory()->seeker()->state($candidateCredentials), 'Test Seeker');
        if ($candidate->is_demo && ! $candidate->skills()->exists()) {
            $candidate->skills()->attach($skills->take(3)->pluck('id'));
        }
    }

    private function demoUser(string $email, UserFactory $factory, ?string $name = null): User
    {
        $attributes = array_filter(['email' => $email, 'name' => $name], static fn ($value) => $value !== null);

        return User::unguarded(fn () => User::query()->firstOrCreate(
            ['email' => $email], fn () => $factory->demo()->make($attributes)->getAttributes(),
        ));
    }

    private function company(User $owner, string $slug, int $jobs, Collection $jobTypes, Collection $occupations, Collection $skills, ?string $name = null): void
    {
        if (! $owner->is_demo || ! $owner->isEmployer()) {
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
            $jobSlug = $slug.'-demo-position-'.$index;
            if ($company->jobs()->where('slug', $jobSlug)->exists()) {
                continue;
            }

            if ($occupations->isEmpty()) {
                continue;
            }
            $occupation = $occupations[($index - 1) % $occupations->count()];
            $job = JobListing::factory()->for($company)->forOccupation($occupation)->published()->create([
                'slug' => $jobSlug,
                'job_type_id' => $jobTypes[($index - 1) % $jobTypes->count()]->id,
            ]);
            $job->skills()->attach($skills->slice($index, 1 + $index % 4)->pluck('id'));
        }
    }
}
