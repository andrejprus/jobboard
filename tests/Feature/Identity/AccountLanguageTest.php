<?php

namespace Tests\Feature\Identity;

use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AccountLanguageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_browser_session_can_save_its_active_locale(): void
    {
        $actor = $this->employer(['preferred_locale' => 'en']);
        $other = $this->seeker(['preferred_locale' => 'en']);
        $url = '/api/v1/auth/preferences/language';

        $this->patchJson($url, ['preferred_locale' => 'de'])->assertUnauthorized();
        $this->actingAs($actor, 'web')->withSession(['locale-test' => true]);
        $this->patchJson($url, [], $this->spaHeaders())->assertUnprocessable()
            ->assertJsonValidationErrors('preferred_locale');
        foreach ([null, '', [], str_repeat('a', 100)] as $invalid) {
            $this->patchJson($url, ['preferred_locale' => $invalid], $this->spaHeaders())
                ->assertUnprocessable()->assertJsonValidationErrors('preferred_locale');
        }
        $this->patchJson($url, ['preferred_locale' => 'not-enabled'], $this->spaHeaders())
            ->assertUnprocessable()->assertJsonValidationErrors('preferred_locale');
        $this->patchJson($url, ['preferred_locale' => 'de', 'user_id' => $other->id], $this->spaHeaders())->assertNoContent();

        $this->assertSame('de', User::query()->findOrFail($actor->id)->preferred_locale);
        $this->assertSame('en', User::query()->findOrFail($other->id)->preferred_locale);
    }
}
