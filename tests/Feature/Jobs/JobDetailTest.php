<?php

namespace Tests\Feature\Jobs;

use App\Models\JobCategories\Category;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class JobDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_similar_jobs_use_public_category_or_shared_skills_and_are_bounded(): void
    {
        $source = JobListing::factory()->create();
        $skill = Skill::factory()->create();
        $source->skills()->attach($skill);
        $same = JobListing::factory()->count(5)->create(['category_id' => $source->category_id]);
        $shared = JobListing::factory()->create([
            'category_id' => Category::factory(), 'description' => str_repeat('Relevant role. ', 100),
        ]);
        $shared->skills()->attach($skill);
        $hidden = JobListing::factory()->create(['category_id' => $source->category_id, 'moderation_status' => 'hidden']);
        $unrelated = JobListing::factory()->create();
        $closed = JobListing::factory()->create(['category_id' => $source->category_id, 'status' => 'closed']);

        $response = $this->getJson('/api/v1/public/jobs/'.$source->slug.'/similar')->assertOk()->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.id', $shared->id)
            ->assertJsonMissingPath('data.0.screening_questions')
            ->assertJsonMissingPath('data.0.form');
        $this->assertSame(1000, strlen($response->json('data.0.description')));
        $ids = array_column($response->json('data'), 'id');
        $this->assertCount(3, array_intersect($ids, $same->modelKeys()));
        $this->assertSame([], array_intersect($ids, [$source->id, $hidden->id, $unrelated->id, $closed->id]));
        $this->getJson('/api/v1/public/jobs/'.$hidden->slug.'/similar')->assertNotFound();
    }

    public function test_public_actions_use_lifecycle_and_contact_projection(): void
    {
        $job = JobListing::factory()->create();
        $details = $job->jobFormDetails()->create(['data' => [
            'contact' => ['visibility' => 'private', 'email' => 'private@example.test'],
        ]]);
        $url = '/api/v1/public/jobs/'.$job->slug;
        $this->getJson($url)->assertOk()->assertJsonPath('data.is_public', true)
            ->assertJsonPath('data.accepts_applications', true)->assertJsonPath('data.form.contact', null);
        $details->update(['data' => ['contact' => ['visibility' => 'public', 'email' => 'work@example.test']]]);
        $job->update(['status' => 'closed']);
        $this->getJson($url)->assertOk()->assertJsonPath('data.is_public', true)
            ->assertJsonPath('data.accepts_applications', false)->assertJsonPath('data.form.contact.email', 'work@example.test');
    }

    public function test_an_active_public_vacancy_stops_accepting_applications_after_its_own_deadline(): void
    {
        $this->freezeTime();
        $job = JobListing::factory()->create();
        $details = $job->jobFormDetails()->create(['data' => [
            'conditions' => ['application_deadline' => today()->toDateString()],
            'contact' => ['visibility' => 'private', 'name' => 'Private contact', 'phone' => '+37060000000'],
        ]]);
        $url = '/api/v1/public/jobs/'.$job->slug;

        $this->getJson($url)->assertOk()->assertJsonPath('data.accepts_applications', true)->assertJsonPath('data.form.contact', null);

        $details->update(['data' => [
            ...$details->data,
            'conditions' => ['application_deadline' => today()->subDay()->toDateString()],
        ]]);
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.is_public', true)
            ->assertJsonPath('data.accepts_applications', false)->assertJsonPath('data.form.contact', null);
    }

    public function test_detail_exposes_public_verification_without_company_review_metadata(): void
    {
        $job = JobListing::factory()->create();
        $url = '/api/v1/public/jobs/'.$job->slug;
        $this->getJson($url)->assertOk()->assertJsonPath('data.company.verified', false);

        $job->company->forceFill(['verified_at' => now()])->save();
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.company.verified', true)
            ->assertJsonMissingPath('data.company.verified_at')
            ->assertJsonMissingPath('data.company.public_profile');
    }

    public function test_negotiable_salary_reaches_the_card_only_when_public(): void
    {
        $job = JobListing::factory()->create(['title' => 'Negotiable role', 'salary_range' => null]);
        $details = $job->jobFormDetails()->create(['data' => [
            'salary' => ['visible' => true, 'negotiable' => true],
        ]]);
        $url = '/api/v1/public/jobs?q=Negotiable+role';
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.0.card.salary_negotiable', true)
            ->assertJsonPath('data.0.card.salary', null);

        $details->update(['data' => ['salary' => ['visible' => false, 'negotiable' => true, 'min' => '1234', 'currency' => 'EUR']]]);
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.0.card.salary_negotiable', false)
            ->assertJsonPath('data.0.card.salary', null);
        $this->getJson('/api/v1/public/jobs/'.$job->slug)->assertOk()
            ->assertJsonPath('data.form.salary', null);
    }

    public function test_public_screening_projection_preserves_legacy_strings_and_excludes_internal_metadata(): void
    {
        $question = [
            'id' => 'experience', 'label' => 'Years of experience?', 'type' => 'number',
            'required' => true, 'min' => 1, 'max' => 25,
        ];
        $choice = [
            'id' => 2, 'label' => 'Preferred location?', 'type' => 'single',
            'required' => false, 'choices' => ['Office', 'Remote'],
        ];
        $job = JobListing::factory()->create([
            'title' => 'Screening projection fixture',
            'screening_questions' => [
                'When can you start?',
                [...$question, 'internal_note' => 'Synthetic hiring note', 'max_length' => 30],
                [...$choice, 'id' => ['internal' => 'Synthetic identifier'], 'choices' => [
                    'Office', ['internal' => 'Synthetic choice metadata'], 'Remote',
                ]],
            ],
        ]);
        $legacy = ['When can you start?', $question, $choice];
        $structured = [
            ['id' => 0, 'label' => 'When can you start?', 'type' => 'textarea', 'required' => false, 'max_length' => 2000],
            $question,
            $choice,
        ];
        $detailUrls = ['/api/v1/public/jobs/'.$job->slug, '/api/jobs/'.$job->slug];
        $listUrl = '/api/v1/public/jobs?q=Screening+projection+fixture';

        $this->getJson($listUrl)->assertOk()
            ->assertJsonPath('data.0.screening_questions', $legacy)
            ->assertJsonPath('data.0.screening_key', $job->screeningKey());
        foreach ($detailUrls as $url) {
            $this->getJson($url)->assertOk()
                ->assertJsonPath('data.screening_questions', $legacy)
                ->assertJsonPath('data.screening_key', $job->screeningKey());
        }

        $job->jobFormDetails()->create(['data' => ['language' => 'en']]);
        $this->getJson($listUrl)->assertOk()->assertJsonPath('data.0.screening_questions', $legacy);
        foreach ($detailUrls as $url) {
            $this->getJson($url)->assertOk()
                ->assertJsonPath('data.screening_questions', $structured)
                ->assertJsonPath('data.screening_key', $job->screeningKey());
        }
    }
}
