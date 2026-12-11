<?php

namespace Database\Seeders;

use App\Models\Companies\Company;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $referenceLabels = require database_path('data/localization/search-filter-labels.php');
        $jobTypes = collect($referenceLabels['employment_types'])->map(fn (array $entry, string $code) => JobType::create([
            'name' => $entry['name'],
            'slug' => $code,
        ]));
        $categories = collect($referenceLabels['categories'])->map(fn (array $entry, string $code) => Category::create([
            'name' => $entry['name'],
            'slug' => $code,
        ]));
        foreach (['employment_types' => $jobTypes, 'categories' => $categories] as $kind => $entries) {
            DB::table('reference_entries')->insertOrIgnore($entries->map(fn (Category|JobType $entry): array => [
                'kind' => $kind,
                'native_id' => $entry->id,
                'code' => $entry->slug,
                'name' => $entry->name,
                'labels' => json_encode($referenceLabels[$kind][$entry->slug]['labels'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'created_at' => $entry->created_at,
                'updated_at' => $entry->updated_at,
            ])->all());
        }

        // 3. Test employer with a company
        $employer = User::factory()->employer()->create([
            'name' => 'Test Employer',
            'email' => 'employer@example.com',
            'password' => 'password',
        ]);

        $company = Company::factory()->create([
            'user_id' => $employer->id,
            'name' => 'Tech Corp',
            'slug' => 'tech-corp',
        ]);

        // 4. 20 more companies, each owned by its own employer (see CompanyFactory), with jobs
        foreach (Company::factory(20)->create() as $comp) {
            JobListing::factory(rand(2, 6))->create([
                'company_id' => $comp->id,
                'category_id' => $categories->random()->id,
                'job_type_id' => $jobTypes->random()->id,
            ]);
        }

        // Jobs for the test company
        JobListing::factory(5)->create([
            'company_id' => $company->id,
            'category_id' => $categories->random()->id,
            'job_type_id' => $jobTypes->random()->id,
        ]);

        // 5. Skills
        $skillNames = ['PHP', 'Laravel', 'Vue.js', 'React', 'JavaScript', 'HTML', 'CSS', 'Tailwind', 'MySQL', 'Node.js', 'Python', 'Django', 'Git', 'Docker', 'AWS'];
        $skills = collect($skillNames)->map(fn (string $name) => Skill::create(['name' => $name]));

        // 6. Seekers with skills
        foreach (User::factory(10)->seeker()->create() as $seeker) {
            $seeker->skills()->attach($skills->random(rand(2, 5))->pluck('id'));
        }

        // Test seeker
        $testSeeker = User::factory()->seeker()->create([
            'name' => 'Test Seeker',
            'email' => 'seeker@example.com',
            'password' => 'password',
        ]);
        $testSeeker->skills()->attach($skills->whereIn('name', ['PHP', 'Laravel', 'Vue.js'])->pluck('id'));

        // 7. Attach skills to jobs
        foreach (JobListing::all() as $job) {
            $job->skills()->attach($skills->random(rand(1, 4))->pluck('id'));
        }

        $this->call([AdminSeeder::class, GeographySeeder::class, PlatformUiSettingsSeeder::class]);
        $this->call(RegistrationTermsSeeder::class);
    }
}
