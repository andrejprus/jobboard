<?php

namespace Tests\Feature\EnumModernization;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class EnumCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_catalog_exposes_only_allowed_groups_and_machine_values(): void
    {
        $this->getJson('/api/v1/public/enums')
            ->assertOk()
            ->assertJsonFragment(['group' => 'resume_template'])
            ->assertJsonMissing(['group' => 'admin_level']);

        $this->getJson('/api/v1/public/enums/admin_level')->assertNotFound();

        $this->getJson('/api/v1/public/enums/resume_visibility')
            ->assertOk()
            ->assertJsonPath('data.group', 'resume_visibility')
            ->assertJsonPath('data.options.1.value', 'applications_only')
            ->assertJsonMissing(['value' => 'shared'])
            ->assertJsonMissing(['value' => 'applications']);
    }

    public function test_conditional_representations_vary_by_locale_and_media_type(): void
    {
        $url = '/api/v1/public/enums/resume_visibility';
        $english = $this->getJson($url, ['Accept-Language' => 'en'])
            ->assertOk()
            ->assertHeader('Content-Language', 'en')
            ->assertJsonPath('data.options.0.label', 'Private');

        $etag = $english->headers->get('ETag');
        $this->assertNotNull($etag);
        $this->assertStringContainsString('Accept-Language', implode(', ', $english->headers->all('Vary')));
        $this->getJson($url, ['Accept-Language' => 'en', 'If-None-Match' => $etag])->assertNoContent(304);
        $this->getJson($url, ['Accept-Language' => 'ru', 'If-None-Match' => $etag])
            ->assertOk()
            ->assertHeader('Content-Language', 'ru')
            ->assertJsonPath('data.options.0.label', 'Приватное');
        $this->get($url, ['Accept' => 'application/vnd.jobboard.v1+json', 'Accept-Language' => 'en', 'If-None-Match' => $etag])
            ->assertOk();
    }

    public function test_localization_route_serves_only_the_requested_catalog(): void
    {
        $this->getJson('/api/v1/public/translations/lt?groups%5B%5D=enums')
            ->assertOk()
            ->assertJsonPath('data.groups.0', 'enums')
            ->assertJsonStructure(['data' => ['entries' => ['enums.resume_template.classic']]])
            ->assertJsonMissingPath('data.entries.common.ui.cancel');
    }
}
