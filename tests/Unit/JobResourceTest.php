<?php

namespace Tests\Unit;

use App\Http\Resources\Jobs\JobPublicResource;
use App\Models\Companies\Company;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class JobResourceTest extends TestCase
{
    private function job(): JobListing
    {
        return (new JobListing)->forceFill([
            'id' => 7,
            'title' => 'Backend Engineer',
            'slug' => 'backend-engineer-abc123',
            'description' => 'APIs',
            'country' => null,
            'city' => null,
            'currency' => null,
            'location' => 'Remote',
            'salary_range' => '$100k',
            'screening_questions' => [],
            'screening_key' => null,
            'status' => 'active',
            'category_id' => 3,
            'job_type_id' => 4,
            'created_at' => Carbon::parse('2026-03-08 12:00:00'),
        ])
            ->setRelation('company', (new Company)->forceFill([
                'id' => 9, 'name' => 'Acme', 'slug' => 'acme', 'logo' => null, 'website' => 'https://acme.test', 'description' => 'Rockets',
            ]))
            ->setRelation('category', (new Category)->forceFill(['id' => 3, 'name' => 'Engineering']))
            ->setRelation('jobType', (new JobType)->forceFill(['id' => 4, 'name' => 'Full-time']));
    }

    public function test_it_exposes_ids_company_details_and_both_dates(): void
    {
        $data = (new JobPublicResource($this->job()))->resolve(new Request);

        $this->assertSame([
            'id' => 7,
            'title' => 'Backend Engineer',
            'slug' => 'backend-engineer-abc123',
            'description' => 'APIs',
            'country' => null,
            'city' => null,
            'currency' => null,
            'location' => 'Remote',
            'salary_range' => '$100k',
            'screening_questions' => [],
            'screening_key' => null,
            'status' => 'active',
            'created_at' => '2026-03-08T12:00:00+00:00',
            'posted_at' => '2026-03-08T12:00:00+00:00',
            'company' => ['id' => 9, 'name' => 'Acme', 'slug' => 'acme', 'logo' => null, 'website' => 'https://acme.test', 'description' => 'Rockets'],
            'category' => 'Engineering',
            'category_id' => 3,
            'type' => 'Full-time',
            'job_type_id' => 4,
        ], $data);
    }

    public function test_serialization_uses_preloaded_relations_without_issuing_queries(): void
    {
        $job = $this->job()->unsetRelations();
        DB::enableQueryLog();
        try {
            $data = (new JobPublicResource($job))->resolve(new Request);

            $this->assertArrayNotHasKey('company', $data);
            $this->assertArrayNotHasKey('form', $data);
            $this->assertArrayNotHasKey('skills', $data);
            $this->assertSame([], DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_skills_are_included_as_id_and_name_only_when_loaded(): void
    {
        $job = $this->job()->setRelation('skills', new Collection([
            (new Skill)->forceFill(['id' => 1, 'name' => 'PHP', 'created_at' => now()]),
            (new Skill)->forceFill(['id' => 2, 'name' => 'Vue']),
        ]));

        $data = (new JobPublicResource($job))->resolve(new Request);

        $this->assertSame([['id' => 1, 'name' => 'PHP'], ['id' => 2, 'name' => 'Vue']], $data['skills']);
    }
}
