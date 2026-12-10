<?php

namespace Tests\Feature\Content;

use App\Enums\Identity\AdminLevel;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PlatformContentRevisionTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = '/api/v1/admin/content/privacy/lt';

    private const PUBLIC = '/api/v1/public/content/privacy?locale=lt';

    public function test_content_revisions_are_private_until_manually_approved_and_can_be_restored(): void
    {
        $this->actingAs($this->admin());
        $this->putJson(self::ADMIN, ['title' => 'Privatumas', 'body' => 'Paskelbta', 'published' => true])->assertOk();
        $this->getJson(self::ADMIN.'/revisions')->assertOk()->assertJsonPath('data.0.version', 1);

        $draft = ['title' => 'Privatumas', 'body' => 'Taisoma', 'expected_revision' => 1];
        $this->putJson(self::ADMIN.'/draft', $draft)->assertCreated()->assertJsonPath('data.status', 'draft');
        $this->putJson(self::ADMIN.'/draft', $draft)->assertConflict();
        $this->getJson(self::PUBLIC)->assertOk()->assertJsonPath('data.body', 'Paskelbta');
        $this->postJson(self::ADMIN.'/revisions/publish', ['expected_revision' => 2])->assertConflict();
        $this->postJson(self::ADMIN.'/revisions/review', ['expected_revision' => 2])->assertCreated();
        $this->postJson(self::ADMIN.'/revisions/approve', ['expected_revision' => 3])->assertCreated();
        $this->postJson(self::ADMIN.'/revisions/publish', ['expected_revision' => 4])->assertCreated()->assertJsonPath('data.version', 5);
        $this->getJson(self::PUBLIC)->assertOk()->assertJsonPath('data.body', 'Taisoma');

        $this->postJson(self::ADMIN.'/revisions/restore', ['expected_revision' => 5, 'restore_revision' => 1])
            ->assertCreated()->assertJsonPath('data.body', 'Paskelbta')->assertJsonPath('data.status', 'draft');
        $this->getJson(self::PUBLIC)->assertOk()->assertJsonPath('data.body', 'Taisoma');
        $this->getJson(self::ADMIN.'/revisions')->assertOk()->assertJsonCount(6, 'data');
    }

    public function test_new_content_requires_authorized_review_and_unpublished_content_is_hidden(): void
    {
        $this->actingAs($this->admin(AdminLevel::Moderator));
        $this->putJson(self::ADMIN.'/draft', ['title' => 'Privatumas', 'body' => 'Naujas', 'expected_revision' => 0])->assertCreated();
        $this->getJson(self::PUBLIC)->assertNotFound();
        $this->postJson(self::ADMIN.'/revisions/approve', ['expected_revision' => 1])->assertForbidden();
        $this->putJson(self::ADMIN, ['title' => 'Privatumas', 'body' => 'Naujas', 'published' => true])->assertForbidden();

        $this->actingAs(User::factory()->create());
        $this->getJson(self::ADMIN.'/revisions')->assertForbidden();
    }

    public function test_public_content_prefers_a_configured_fallback_until_the_requested_locale_is_published(): void
    {
        $this->actingAs($this->admin());
        $this->putJson('/api/v1/admin/languages/lt', [
            'name' => 'Lietuvių', 'active' => true, 'fallback_locale' => 'lv',
        ])->assertOk();
        $this->putJson('/api/v1/admin/content/privacy/en', ['title' => 'Privacy', 'body' => 'English', 'published' => true])->assertOk();
        $this->putJson('/api/v1/admin/content/privacy/lv', ['title' => 'Privātums', 'body' => 'Latviski', 'published' => true])->assertOk();
        $this->putJson(self::ADMIN.'/draft', ['title' => 'Privatumas', 'body' => 'Lietuviškai', 'expected_revision' => 0])->assertCreated();

        $this->getJson(self::PUBLIC)->assertOk()->assertJsonPath('data.locale', 'lv')->assertJsonPath('data.body', 'Latviski');
    }
}
