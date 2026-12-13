<?php

namespace Tests\Feature\Jobs;

use App\Actions\JobCategories\ImportLpkCatalog;
use App\Enums\Resumes\ResumeTemplate;
use App\Http\Resources\Resumes\Candidate\ResumeResource;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Resumes\Resume;
use App\Models\Resumes\ResumeVersion;
use App\Models\Users\CandidatePrivacyRequest;
use App\Queries\Resumes\CandidateResumes;
use App\Services\JobCategories\LpkDataset;
use App\Services\Resumes\ResumeDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class LpkResumeTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/candidate/resumes';

    private const DOCUMENT = ['template' => 'modern', 'content' => ['name' => 'Aistė', 'headline' => 'Personal title & original text']];

    private const METADATA = ['title' => 'My CV', 'language' => 'lt'];

    private const DEVELOPER = ['category_key' => 'technology', 'subcategory_code' => '2512', 'profession_code' => '251203'];

    private function install(): LpkDataset
    {
        Storage::fake('local');
        $dataset = LpkDataset::read(['lt', 'en', 'ru']);
        app(ImportLpkCatalog::class)->run($dataset);
        Sanctum::actingAs($this->seeker());

        return $dataset;
    }

    public function test_builder_restores_inferred_codes_and_uses_the_version_language_in_html_and_pdf(): void
    {
        $dataset = $this->install();
        $draft = self::DOCUMENT + ['language' => 'lt', 'profession_code' => '251203'];
        $resume = $this->postJson(self::API, self::METADATA + $draft, ['Accept-Language' => 'en'])
            ->assertCreated()->assertJson(['data' => ['versions' => [self::DEVELOPER + ['occupation_label' => 'Software developer']]]])
            ->assertJsonMissingPath('data.versions.0.content.profession_code')->json('data');
        $url = self::API.'/'.$resume['id'];
        $this->getJson(self::API, ['Accept-Language' => 'ru'])->assertOk()
            ->assertJsonPath('data.0.versions.0.occupation_label', $dataset->rows['professions']['251203']['labels']['ru']);
        $this->patchJson($url, ['language' => 'en'])->assertOk();
        $this->postJson($url.'/copy')->assertCreated()->assertJson(['data' => ['versions' => [self::DEVELOPER]]]);
        $this->postJson($url.'/versions', self::DOCUMENT + ['subcategory_code' => '2240'])
            ->assertCreated()->assertJsonPath('data.versions.0.category_key', 'medical')
            ->assertJsonPath('data.versions.0.profession_code', null)->assertJsonPath('data.versions.0.subcategory_code', '2240')
            ->assertJsonPath('data.versions.1.profession_code', '251203');

        $version = $resume['versions'][0];
        $html = $this->get($version['preview_url'])->assertOk()->streamedContent();
        self::assertStringContainsString('Personal title &amp; original text', $html);
        self::assertStringContainsString('Programinės įrangos kūrėjas', $html);
        self::assertStringNotContainsString('251203', $html);
        self::assertStringNotContainsString('2512 · ', $html);
        self::assertStringNotContainsString('Software developer', $html);
        $this->assertOccupationPdf($this->get($version['pdf_url'])->assertDownload('resume.pdf')->getContent(),
            'Programinės įrangos kūrėjas', ['251203', '2512 · ']);
        $this->assertOccupationPdf($this->postJson(self::API.'/preview', $draft)->assertOk()->getContent(),
            'Programinės įrangos kūrėjas', ['251203', '2512 · ']);

        $military = $this->postJson($url.'/versions', self::DOCUMENT + ['profession_code' => '011001'])
            ->assertCreated()->assertJsonPath('data.versions.0.category_key', 'military')
            ->assertJsonPath('data.versions.0.subcategory_code', '0110')->assertJsonPath('data.versions.0.profession_code', '011001')
            ->json('data.versions.0');
        $pdf = $this->get($military['pdf_url'])->assertOk()->getContent();
        $this->assertOccupationPdf($pdf, $dataset->rows['professions']['011001']['labels']['en'], ['011001', '0110 · ']);
        self::assertStringContainsString($dataset->rows['professions']['011001']['labels']['en'],
            $this->get($military['preview_url'])->assertOk()->streamedContent());
        Sanctum::actingAs($this->seeker());
        $this->postJson($url.'/versions', self::DOCUMENT + self::DEVELOPER)->assertNotFound();
        $this->postJson($url.'/copy')->assertNotFound();
        $this->get($military['pdf_url'])->assertNotFound();
        Sanctum::actingAs($this->employer());
        $this->postJson(self::API, self::METADATA + $draft)->assertForbidden();
    }

    public function test_invalid_inactive_and_injected_branches_are_rejected_before_creating_any_version(): void
    {
        $this->install();
        $bad = ['profession_code' => '251901'] + self::DEVELOPER;
        $payload = self::METADATA + self::DOCUMENT;
        foreach ([
            [$bad, 'profession_code'],
            [['category_key' => 'medical', 'subcategory_code' => '2512'], 'subcategory_code'],
            [['category_key' => 'invalid'], 'category_key'],
            [['profession_code' => '000000'], 'profession_code'],
            [['profession_code' => 251203], 'profession_code'],
            [['subcategory_code' => ['2512']], 'subcategory_code'],
            [['profession_id' => 1], 'profession_id'],
            [['content' => ['name' => 'Candidate', 'profession_code' => '251901']], 'content'],
        ] as [$values, $field]) {
            $this->postJson(self::API, $values + $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->postJson(self::API.'/preview', $bad + $payload, ['Accept-Language' => 'lt'])
            ->assertUnprocessable()->assertJsonPath('errors.profession_code.0', __('jobboard_validation.occupation_branch', [], 'lt'));
        $this->assertDatabaseCount(Resume::class, 0);
        Storage::disk('local')->assertDirectoryEmpty('/');
        $resume = $this->postJson(self::API, $payload + self::DEVELOPER)->assertCreated()->json('data');
        $url = self::API.'/'.$resume['id'];
        $this->patchJson($url, $bad)->assertUnprocessable();
        $this->postJson($url.'/versions', self::DOCUMENT + $bad)->assertUnprocessable();
        ReferenceEntry::query()->fromLpk()->where('code', '2512')->update(['active' => false]);
        $this->postJson(self::API, $payload + self::DEVELOPER)->assertUnprocessable();
        $this->getJson(self::API)->assertOk()->assertJsonPath('data.0.versions.0.profession_code', '251203');
        $this->getJson(self::API)->assertOk()->assertJsonPath('data.0.versions.0.occupation_label', null);
        $this->assertOccupationPdf($this->get($resume['versions'][0]['pdf_url'])->assertOk()->getContent(),
            self::DOCUMENT['content']['name'], ['251203', '2512 · ', 'Programinės įrangos kūrėjas']);
        $this->assertDatabaseCount(ResumeVersion::class, 1);
        self::assertCount(1, Storage::disk('local')->allFiles('resumes'));
    }

    public function test_uploaded_file_remains_private_and_unchanged_while_codes_survive_replay_copy_and_version_changes(): void
    {
        $this->install();
        $bytes = ResumeDocument::toPdf(['name' => 'Unchanged document'], ResumeTemplate::Classic);
        $file = static fn () => ['file' => UploadedFile::fake()->createWithContent('cv.pdf', $bytes)];
        $headers = ['Accept' => 'application/json', 'Idempotency-Key' => 'resume-occupation-test'];
        $this->post(self::API, $file() + self::METADATA + ['profession_code' => '251901'] + self::DEVELOPER, $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('profession_code');
        $resume = $this->post(self::API, $file() + self::METADATA + self::DEVELOPER, $headers)->assertCreated()
            ->assertJsonPath('data.versions.0.content', null)->assertJsonPath('data.versions.0.pdf_url', null)
            ->assertJsonPath('data.versions.0.profession_code', '251203')->json('data');
        $url = self::API.'/'.$resume['id'];
        $this->post(self::API, $file() + self::METADATA + self::DEVELOPER, $headers)->assertCreated()->assertJsonPath('data.id', $resume['id']);
        $this->post(self::API, $file() + self::METADATA + ['subcategory_code' => '2240'], $headers)->assertConflict();
        $this->assertDatabaseCount(Resume::class, 1);
        self::assertSame($bytes, $this->get($resume['versions'][0]['download_url'])->assertDownload('cv.pdf')->streamedContent());
        $this->postJson($url.'/copy')->assertCreated()->assertJsonPath('data.versions.0.content', null)
            ->assertJsonPath('data.versions.0.profession_code', '251203');
        $this->post($url.'/versions', $file(), ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.versions.0.profession_code', '251203');
        $this->postJson($url.'/versions', self::DOCUMENT + ['category_key' => null, 'subcategory_code' => null, 'profession_code' => null])
            ->assertCreated()->assertJsonPath('data.versions.0.profession_code', null)
            ->assertJsonPath('data.versions.1.profession_code', '251203');
    }

    public function test_legacy_documents_and_empty_groups_survive_reimport_without_per_version_queries(): void
    {
        $dataset = $this->install();
        $legacy = $this->postJson(self::API, self::METADATA + self::DOCUMENT)->assertCreated()
            ->assertJsonPath('data.versions.0.content', self::DOCUMENT['content'])->json('data');
        $url = self::API.'/'.$legacy['id'].'/versions';
        $this->postJson($url, self::DOCUMENT + ['category_key' => 'technology'])->assertCreated()->assertJsonPath('data.versions.0.category_key', 'technology');
        $small = $this->listQueryCount();
        foreach (['2240', '4414', '6310', '6320', '6330', '6340', '9624'] as $group) {
            $this->postJson($url, self::DOCUMENT + ['subcategory_code' => $group])->assertCreated()
                ->assertJsonPath('data.versions.0.profession_code', null)
                ->assertJsonPath('data.versions.0.subcategory_code', $group);
        }
        app(ImportLpkCatalog::class)->run($dataset);
        self::assertLessThanOrEqual($small + 1, $this->listQueryCount());
        $this->getJson(self::API)->assertOk()->assertJsonPath('data.0.versions.0.subcategory_code', '9624')
            ->assertJsonPath('data.0.versions.8.content', self::DOCUMENT['content']);
    }

    public function test_account_export_batches_labels_without_queries_in_resources_and_preserves_leading_zeroes(): void
    {
        $dataset = $this->install();
        $selection = ['category_key' => 'military', 'subcategory_code' => '0110', 'profession_code' => '011001'];
        $this->postJson(self::API, self::METADATA + self::DOCUMENT + $selection)->assertCreated();
        $this->postJson(self::API, self::METADATA + self::DOCUMENT + self::DEVELOPER)->assertCreated();
        $loaded = app(CandidateResumes::class)->export(auth()->id(), 1)->all();
        DB::enableQueryLog();
        try {
            DB::flushQueryLog();
            $data = ResumeResource::collection($loaded)->response()->getData(true)['data'];
            self::assertSame([], DB::getQueryLog());
            self::assertSame('Software developer', $data[1]['versions'][0]['occupation_label']);
        } finally {
            DB::disableQueryLog();
        }

        $url = '/api/v1/candidate/privacy/requests';
        $id = $this->postJson($url, ['kind' => 'export'])->assertCreated()->json('data.id');
        CandidatePrivacyRequest::query()->whereKey($id)->update(['status' => 'approved']);
        $export = $this->get("$url/$id/export", ['Accept-Language' => 'lt'])->assertDownload('jobboard-account.json');
        $records = json_decode($export->streamedContent(), true, flags: JSON_THROW_ON_ERROR)['resumes'];
        self::assertCount(2, $records);
        $version = $records[0]['versions'][0];
        self::assertSame($selection, array_intersect_key($version, $selection));
        self::assertSame($dataset->rows['professions']['011001']['labels']['lt'], $version['occupation_label']);
        self::assertSame('Programinės įrangos kūrėjas', $records[1]['versions'][0]['occupation_label']);
        self::assertArrayNotHasKey('path', $version);
    }

    private function listQueryCount(): int
    {
        DB::enableQueryLog();
        try {
            DB::flushQueryLog();
            $this->getJson(self::API)->assertOk()->assertJsonMissingPath('data.0.versions.0.labels');

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
    }

    /** @param list<string> $hidden */
    private function assertOccupationPdf(string $pdf, string $name, array $hidden): void
    {
        self::assertStringStartsWith('%PDF-', $pdf);
        preg_match_all('/\/Filter\s*\/FlateDecode[^>]*>>\s*stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);
        $contents = implode('', array_map(static fn (string $stream) => gzuncompress($stream), $streams[1]));
        self::assertStringContainsString(mb_convert_encoding($name, 'UTF-16BE', 'UTF-8'), $contents, 'Missing PDF text: '.$name);
        foreach ($hidden as $code) {
            self::assertStringNotContainsString(mb_convert_encoding($code, 'UTF-16BE', 'UTF-8'), $contents, 'Unexpected PDF code: '.$code);
        }
    }
}
