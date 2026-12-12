<?php

namespace Tests\Feature\Settings;

use App\Models\Audit\AuditLog;
use App\Models\Settings\Theme;
use App\Models\Settings\ThemePublication;
use App\Support\Settings\Theme\ThemePalette;
use Database\Seeders\PlatformThemeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class PlatformThemeTest extends TestCase
{
    use RefreshDatabase;

    private const THEMES = '/api/v1/admin/themes';

    public function test_default_css_and_seed_use_the_existing_light_palette(): void
    {
        $css = $this->get('/theme.css')->assertOk()->assertHeader('Content-Type', 'text/css; charset=UTF-8');
        $this->assertStringContainsString('html[data-theme="light"]', $css->getContent());
        $this->assertStringContainsString('--ui-color-primary: #2563EB', $css->getContent());
        $this->assertStringContainsString('id="platform-theme-stylesheet"', $this->get('/')->assertOk()->getContent());

        $this->seed(PlatformThemeSeeder::class);
        $this->seed(PlatformThemeSeeder::class);
        Sanctum::actingAs($this->admin());
        $theme = $this->getJson(self::THEMES)->assertOk()
            ->assertJsonPath('data.revision', 1)->assertJsonCount(1, 'data.history')
            ->json('data');
        $this->assertSame($theme['publication'], $theme['history'][0]);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T/', $theme['publication']['published_at']);

        $palette = file_get_contents(resource_path('scss/themes/_light.scss'));
        foreach ($theme['tokens'] as $name => $value) {
            $this->assertStringContainsString("--ui-color-{$name}: {$value};", $palette);
        }
        preg_match_all('/--ui-color-([\w-]+): (#[0-9A-F]{6});/', $palette, $colors);
        $this->assertSame(
            array_combine($colors[1], $colors[2]),
            json_decode(file_get_contents(database_path('data/design/light-theme.json')), true, flags: JSON_THROW_ON_ERROR),
        );
        $this->get('/theme.css', ['If-None-Match' => $css->headers->get('ETag')])->assertNotModified();
    }

    public function test_editor_operations_are_restricted_to_administrators(): void
    {
        $this->getJson(self::THEMES)->assertUnauthorized();

        Sanctum::actingAs($this->seeker());
        $this->getJson(self::THEMES)->assertForbidden();
        $this->patchJson(self::THEMES, ['revision' => 1, 'tokens' => []])->assertForbidden();
        $this->postJson(self::THEMES.'/publish', ['revision' => 1])->assertForbidden();
        $this->postJson(self::THEMES.'/restore', ['revision' => 1, 'publication_id' => 1])->assertForbidden();
        $this->get('/theme.css')->assertOk();
    }

    public function test_only_complete_allowlisted_hex_palettes_can_be_saved(): void
    {
        Sanctum::actingAs($this->admin());
        $tokens = $this->getJson(self::THEMES)->assertOk()->json('data.tokens');
        $this->patchJson(self::THEMES, ['revision' => 1, 'tokens' => [...$tokens, 'unknown' => '#FFFFFF']])
            ->assertUnprocessable()->assertJsonValidationErrors(['tokens']);
        $this->patchJson(self::THEMES, ['revision' => 1, 'tokens' => array_diff_key($tokens, ['primary' => true])])
            ->assertUnprocessable()->assertJsonValidationErrors(['tokens.primary']);
        foreach (['#FFF', 'red', '#000000; } body { display:none', '#000000AA', ['#000000'], null] as $invalid) {
            $this->patchJson(self::THEMES, ['revision' => 1, 'tokens' => [...$tokens, 'primary' => $invalid]])
                ->assertUnprocessable()->assertJsonValidationErrors(['tokens.primary']);
        }
        $this->getJson(self::THEMES.'?history_page=0')->assertUnprocessable()->assertJsonValidationErrors(['history_page']);
    }

    public function test_only_allowed_typography_sizes_can_be_saved(): void
    {
        Sanctum::actingAs($this->admin());
        $tokens = $this->getJson(self::THEMES)->assertOk()->json('data.tokens');

        foreach (['page_heading', 'card_heading', 'body_text'] as $field) {
            foreach ([99, 126, 112.5, '120', 'calc(3rem)', [], null] as $invalid) {
                $this->patchJson(self::THEMES, ['revision' => 1, 'tokens' => $tokens, 'typography' => [
                    'page_heading' => 100, 'section_heading' => 100, $field => $invalid,
                ]])->assertUnprocessable()->assertJsonValidationErrors(['typography.'.$field]);
            }
        }

        $this->patchJson(self::THEMES, ['revision' => 1, 'tokens' => $tokens, 'typography' => [
            'page_heading' => 100, 'section_heading' => 100, 'font_family' => 'external',
        ]])->assertUnprocessable()->assertJsonValidationErrors(['typography']);
        $this->patchJson(self::THEMES, ['revision' => 1, 'tokens' => $tokens, 'typography' => ['page_heading' => 100]])
            ->assertUnprocessable()->assertJsonValidationErrors(['typography.section_heading']);
        $this->getJson(self::THEMES)->assertOk()->assertJsonPath('data.revision', 1);
    }

    public function test_typography_is_private_until_publication_and_old_clients_preserve_it(): void
    {
        $this->seed(PlatformThemeSeeder::class);
        $stored = Theme::query()->sole();
        $legacy = array_intersect_key($stored->draft_tokens, array_flip(ThemePalette::EDITABLE));
        $legacyTypography = ['page_heading' => 110, 'section_heading' => 115];
        $stored->update(['draft_tokens' => $legacy]);
        $stored->publications()->update(['tokens' => json_encode([...$legacy, 'typography' => $legacyTypography], JSON_THROW_ON_ERROR)]);
        $initialId = $stored->publications()->sole()->id;

        Sanctum::actingAs($this->admin());
        $defaults = ['page_heading' => 100, 'section_heading' => 100, 'card_heading' => 100, 'body_text' => 100];
        $initialPublication = [...$defaults, ...$legacyTypography];
        $typography = ['page_heading' => 125, 'section_heading' => 118, 'card_heading' => 120, 'body_text' => 115];
        $this->getJson(self::THEMES)->assertOk()
            ->assertJsonPath('data.typography', $defaults)
            ->assertJsonPath('data.publication.typography', $initialPublication);
        $initial = $this->get('/theme.css')->assertOk()->headers->get('ETag');

        $this->patchJson(self::THEMES, ['revision' => 1, 'tokens' => $legacy, 'typography' => $typography])
            ->assertOk()->assertJsonPath('data.typography', $typography)
            ->assertJsonPath('data.publication.typography', $initialPublication);
        $this->get('/theme.css', ['If-None-Match' => $initial])->assertNotModified();

        $updatedHeadings = ['page_heading' => 120, 'section_heading' => 117];
        $typography = [...$typography, ...$updatedHeadings];
        $this->patchJson(self::THEMES, ['revision' => 2, 'tokens' => $legacy, 'typography' => $updatedHeadings])
            ->assertOk()->assertJsonPath('data.typography', $typography);
        $typography['body_text'] = 125;
        $this->patchJson(self::THEMES, ['revision' => 3, 'tokens' => $legacy, 'typography' => [...$updatedHeadings, 'body_text' => 125]])
            ->assertOk()->assertJsonPath('data.typography', $typography);
        $this->patchJson(self::THEMES, ['revision' => 4, 'tokens' => $legacy])
            ->assertOk()->assertJsonPath('data.typography', $typography);

        $this->postJson(self::THEMES.'/publish', ['revision' => 5])->assertOk()
            ->assertJsonPath('data.publication.typography', $typography);
        $this->get('/theme.css', ['If-None-Match' => $initial])->assertOk()
            ->assertSee('--ui-font-page: calc(var(--ui-font-page-default) * 1.20);', false)
            ->assertSee('--ui-font-section: calc(var(--ui-font-section-default) * 1.17);', false)
            ->assertSee('--ui-font-card: calc(var(--ui-font-card-default) * 1.20);', false)
            ->assertSee('--ui-font-body: calc(var(--ui-font-body-default) * 1.25);', false);

        $this->seed(PlatformThemeSeeder::class);
        $this->getJson(self::THEMES)->assertOk()->assertJsonPath('data.publication.typography', $typography);
        $this->postJson(self::THEMES.'/restore', ['revision' => 6, 'publication_id' => $initialId])->assertOk()
            ->assertJsonPath('data.publication.typography', $initialPublication)
            ->assertJsonPath('data.typography', $initialPublication);
        $this->get('/theme.css', ['If-None-Match' => $initial])->assertNotModified();
    }

    public function test_draft_is_private_and_failed_contrast_cannot_change_publication(): void
    {
        Sanctum::actingAs($this->admin());
        $tokens = $this->getJson(self::THEMES)->assertOk()->json('data.tokens');
        $initial = $this->get('/theme.css')->assertOk()->headers->get('ETag');

        $this->patchJson(self::THEMES, [
            'revision' => 1,
            'tokens' => [...$tokens, 'input-border' => '#FFFFFF', 'primary' => '#FFFFFF'],
        ])->assertOk()->assertJsonPath('data.revision', 2);
        $this->postJson(self::THEMES.'/publish', ['revision' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors(['tokens.primary', 'tokens.input-border']);
        $this->getJson(self::THEMES)->assertOk()->assertJsonPath('data.revision', 2)
            ->assertJsonCount(1, 'data.history');
        $this->get('/theme.css', ['If-None-Match' => $initial])->assertNotModified();
    }

    public function test_publish_restore_and_reseed_preserve_history_and_reject_stale_writes(): void
    {
        $this->seed(PlatformThemeSeeder::class);
        $admin = $this->admin();
        Sanctum::actingAs($admin);
        $theme = $this->getJson(self::THEMES)->assertOk()->json('data');
        $tokens = [...$theme['tokens'], 'primary' => '#1d4ed8'];
        $initial = $this->get('/theme.css')->assertOk()->headers->get('ETag');

        $this->patchJson(self::THEMES, ['revision' => 1, 'tokens' => $tokens])
            ->assertOk()->assertJsonPath('data.revision', 2)->assertJsonPath('data.tokens.primary', '#1D4ED8');
        $this->patchJson(self::THEMES, ['revision' => 1, 'tokens' => $theme['tokens']])->assertConflict();
        $this->postJson(self::THEMES.'/publish', ['revision' => 1])->assertConflict();
        $published = $this->postJson(self::THEMES.'/publish', ['revision' => 2])
            ->assertOk()->assertJsonPath('data.revision', 3)->assertJsonCount(2, 'data.history')
            ->json('data.publication.id');
        $this->postJson(self::THEMES.'/publish', ['revision' => 2])->assertConflict();
        $css = $this->get('/theme.css', ['If-None-Match' => $initial])->assertOk();
        $this->assertStringContainsString('--ui-color-primary: #1D4ED8;', $css->getContent());
        $this->assertStringNotContainsString('published_at', $css->getContent());

        $this->seed(PlatformThemeSeeder::class);
        $this->getJson(self::THEMES)->assertOk()->assertJsonPath('data.publication.id', $published)
            ->assertJsonPath('data.tokens.primary', '#1D4ED8')->assertJsonCount(2, 'data.history');
        $this->postJson(self::THEMES.'/restore', ['revision' => 2, 'publication_id' => $theme['publication']['id']])
            ->assertConflict();
        $this->postJson(self::THEMES.'/restore', ['revision' => 3, 'publication_id' => 9999])->assertNotFound();
        $this->postJson(self::THEMES.'/restore', ['revision' => 3, 'publication_id' => $theme['publication']['id']])
            ->assertOk()->assertJsonPath('data.revision', 4)
            ->assertJsonPath('data.publication.restored_from_id', $theme['publication']['id'])
            ->assertJsonPath('data.tokens.primary', '#2563EB')->assertJsonCount(3, 'data.history');
        $restored = $this->get('/theme.css', ['If-None-Match' => $css->headers->get('ETag')])->assertOk();
        $this->assertSame($initial, $restored->headers->get('ETag'));
        $this->assertDatabaseCount(AuditLog::class, 3);
        $this->assertDatabaseHas(AuditLog::class, ['actor_id' => $admin->id, 'action' => 'platform.theme_draft_saved']);
        $this->assertDatabaseHas(AuditLog::class, ['actor_id' => $admin->id, 'action' => 'platform.theme_published']);
        $this->assertDatabaseHas(AuditLog::class, ['actor_id' => $admin->id, 'action' => 'platform.theme_restored']);
    }

    public function test_history_pages_remain_restorable_and_populated_schema_can_roll_back(): void
    {
        $this->seed(PlatformThemeSeeder::class);
        $theme = Theme::query()->sole();
        $initial = $theme->publications()->sole();
        $theme->publications()->createMany(array_fill(0, 12, [
            'tokens' => $initial->tokens,
            'published_at' => now(),
        ]));

        Sanctum::actingAs($this->admin());
        $latest = $this->getJson(self::THEMES)->assertOk()
            ->assertJsonPath('data.history_has_next', true)->assertJsonCount(12, 'data.history')
            ->json('data.publication.id');
        $this->getJson(self::THEMES.'?history_page=2')->assertOk()->assertJsonCount(1, 'data.history')
            ->assertJsonPath('data.publication.id', $latest)->assertJsonPath('data.history_has_next', false)
            ->assertJsonPath('data.history.0.id', $initial->id);
        $this->postJson(self::THEMES.'/restore', ['revision' => 1, 'publication_id' => $initial->id])
            ->assertOk()->assertJsonPath('data.publication.restored_from_id', $initial->id);

        $migration = require database_path('migrations/2026_12_24_031100_create_platform_theme_tables.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable((new Theme)->getTable()));
        $this->assertFalse(Schema::hasTable((new ThemePublication)->getTable()));
        $migration->up();
        $this->get('/theme.css')->assertOk();
    }
}
