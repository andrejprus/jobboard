<?php

namespace Tests\Feature\Validation;

use App\Enums\Identity\AdminLevel;
use App\Models\AtsPipeline\RecruitmentStageDefinition;
use App\Models\Localization\ManagedLocale;
use App\Models\Localization\TranslatorGrant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class RequestListsTest extends TestCase
{
    use RefreshDatabase;

    public function test_locale_set_must_be_present_valid_and_distinct(): void
    {
        Sanctum::actingAs($this->admin());
        $translator = $this->admin(AdminLevel::Translator);
        $url = route('audience.admin.translation-grants.update', ['user' => $translator], false);
        $base = ['domains' => ['dictionaries']];
        $codes = ManagedLocale::query()->orderBy('code')->pluck('code')->all();
        $this->assertNotEmpty($codes);
        $this->putJson($url, $base)->assertUnprocessable()->assertJsonValidationErrors('locales');
        $this->putJson($url, $base + ['locales' => [$codes[0], $codes[0]]])
            ->assertUnprocessable()->assertJsonValidationErrors('locales.0');
        $this->putJson($url, $base + ['locales' => ['missing-locale']])
            ->assertUnprocessable()->assertJsonValidationErrors('locales');
        $this->putJson($url, $base + ['locales' => [['bad']]])
            ->assertUnprocessable()->assertJsonValidationErrors('locales.0');
        $this->assertFalse(TranslatorGrant::query()->whereKey($translator)->exists());
        $this->putJson($url, $base + ['locales' => $codes])->assertOk()->assertJsonPath('data.locales', $codes);
        $this->assertSame($codes, TranslatorGrant::query()->findOrFail($translator->id)->locales);
        $this->putJson($url, $base + ['locales' => []])->assertOk();
        $this->assertSame([], TranslatorGrant::query()->findOrFail($translator->id)->locales);
    }

    public function test_timeline_selection_preserves_id_validation_and_missing_owner_status(): void
    {
        Sanctum::actingAs($this->seeker());
        $url = route('audience.candidate.profile.experience.order', absolute: false);
        $this->putJson($url, ['ids' => [1]])->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->putJson($url, ['ids' => [1, '1']])->assertUnprocessable()->assertJsonValidationErrors('ids.1');
        $this->putJson($url, ['ids' => [0, 'abc']])->assertUnprocessable()->assertJsonValidationErrors(['ids.0', 'ids.1']);
        $this->putJson($url, ['ids' => range(1, 200)])->assertNotFound();
    }

    public function test_stage_details_are_validated_before_the_database_write(): void
    {
        $employer = $this->employer();
        Sanctum::actingAs($employer);
        $url = route('audience.employer.pipeline.stages.update', absolute: false);
        $entries = RecruitmentStageDefinition::query()->whereBelongsTo($employer->company);
        $before = $entries->count();
        $this->putJson($url, ['stages' => [
            'a' => ['key' => 'sent', 'name' => 'Sent', 'public_status' => 'pending'],
            'b' => ['key' => 'sent', 'name' => str_repeat('x', 61), 'public_status' => 'invalid'],
        ]])->assertUnprocessable()->assertJsonValidationErrors(['stages.b.key', 'stages.b.name', 'stages.b.public_status']);
        $this->assertSame($before, $entries->count());
    }
}
