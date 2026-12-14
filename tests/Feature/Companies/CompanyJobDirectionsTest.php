<?php

namespace Tests\Feature\Companies;

use App\Actions\JobCategories\ImportLpkCatalog;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Services\JobCategories\LpkDataset;
use Database\Factories\JobCategories\CatalogOccupation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CompanyJobDirectionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_visible_openings_are_counted_once_per_direction_across_all_pages_and_can_be_filtered(): void
    {
        $dataset = LpkDataset::read(['lt', 'en', 'fr']);
        app(ImportLpkCatalog::class)->run($dataset);
        $company = Company::factory()->create();
        CompanyProfile::factory()->for($company)->create(['industry' => 'Consulting']);
        $dev = CatalogOccupation::find('251203');
        $other = CatalogOccupation::find('011001');
        $ids = [$dev->ids['category_id'], $other->ids['category_id']];
        $job = JobListing::factory()->for($company)->published()->forOccupation($dev, [
            'additional_category_ids' => [...$ids, (string) $ids[1]],
        ])->create();
        JobListing::factory()->count(10)->for($company)->published()->forOccupation($dev)->create();
        JobListing::factory()->for($company)->draft()->forOccupation($other)->create();
        JobListing::factory()->for($company)->published()->forOccupation($other)->create(['expires_at' => now()->subMinute()]);
        JobListing::factory()->published()->forOccupation($other)->create();

        $api = '/api/v1/public/companies';
        $path = $api.'/'.$company->slug;
        $label = $dataset->rows['categories']['technology']['labels']['fr'];
        $result = $this->getJson($path.'?page=2', ['Accept-Language' => 'fr'])->assertOk()
            ->assertJsonPath('data.jobs_count', 11)->assertJsonCount(1, 'data.jobs')->assertJsonCount(2, 'data.job_directions');
        $directions = collect($result->json('data.job_directions'))->keyBy('id');
        $this->assertSame(11, $directions[$ids[0]]['jobs_count']);
        $this->assertSame($label, $directions[$ids[0]]['name']);
        $this->assertSame(1, $directions[$ids[1]]['jobs_count']);
        $this->get(route('web.public.company', ['slug' => $company->slug, 'lang' => 'fr'], false), ['Accept-Language' => 'fr'])
            ->assertOk()->assertSee($label.' (11)');
        $this->getJson($api.'?id='.$company->id.'&category_id='.$ids[1])->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($api.'?id='.$company->id.'&category_id='.$ids[1].'&profession_id='.$dev->ids['profession_id'])
            ->assertUnprocessable()->assertJsonValidationErrors('profession_id');
        $this->getJson('/api/v1/public/jobs?company_id='.$company->id.'&category_id='.$ids[1])
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $job->id);

        $details = $job->jobFormDetails;
        $details->update(['data' => $dev->ids]);
        $this->getJson($path)->assertOk()->assertJsonCount(1, 'data.job_directions');
        $details->update(['data' => [...$dev->ids, 'additional_category_ids' => [$ids[1]]]]);
        ReferenceEntry::query()->where('kind', 'categories')->where('native_id', $ids[1])->update(['active' => false]);
        $this->getJson($path)->assertOk()->assertJsonCount(1, 'data.job_directions');
        $this->assertSame(1, $details->additionalCategories()->count());
    }
}
