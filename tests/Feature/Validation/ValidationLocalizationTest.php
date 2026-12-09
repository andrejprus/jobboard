<?php

namespace Tests\Feature\Validation;

use App\Rules\Jobs\JobFormValidation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class ValidationLocalizationTest extends TestCase
{
    use RefreshDatabase;

    private const LOCALES = ['lt', 'ru', 'pl', 'lv', 'et', 'uk', 'de', 'fr', 'es', 'it', 'pt'];

    public function test_supported_catalogs_have_all_translations_and_preserve_parameters(): void
    {
        foreach (['validation', 'jobboard_validation', 'geography', 'admin_validation', 'recruitment_validation', 'career_validation', 'identity', 'jobboard_messages'] as $name) {
            $english = Arr::dot(require lang_path("en/{$name}.php"));
            foreach (self::LOCALES as $locale) {
                $local = Arr::dot(require lang_path("{$locale}/{$name}.php"));
                $this->assertSame(array_keys($english), array_keys($local), "{$locale}/{$name} keys");
                foreach ($english as $key => $message) {
                    if (! is_string($message)) {
                        continue;
                    }
                    $this->assertTrue(is_string($local[$key]) && trim($local[$key]) !== '', "{$locale}/{$name}.{$key}");
                    if ($name !== 'validation' || ! str_starts_with($key, 'attributes.')) {
                        $this->assertSame($this->parameters($message), $this->parameters($local[$key]), "{$locale}/{$name}.{$key}");
                    }
                }
            }
        }
    }

    public function test_managed_locale_applies_to_the_real_422_payload(): void
    {
        $response = $this->getJson('/api/v1/countries?per_page=51', ['Accept-Language' => 'lt'])
            ->assertUnprocessable()->assertHeader('Content-Language', 'lt')->assertJsonValidationErrors('per_page');

        $error = mb_strtolower($response->json('errors.per_page.0'));
        $this->assertStringContainsString('puslapio dydis', $error);
        $this->assertStringContainsString('50', $error);
        $this->assertStringNotContainsString(':attribute', $error);
    }

    public function test_account_recovery_response_uses_the_negotiated_language(): void
    {
        $this->postJson('/api/v1/account/forgot-password', ['email' => 'missing@example.com'], ['Accept-Language' => 'ru'])
            ->assertOk()->assertHeader('Content-Language', 'ru')
            ->assertExactJson(['message' => 'Если аккаунт с таким адресом существует, мы отправим ссылку для сброса пароля.']);
    }

    public function test_job_draft_uses_localized_field_names_in_nested_errors(): void
    {
        app()->setLocale('lt');

        try {
            JobFormValidation::draft(['summary' => str_repeat('x', 501)]);
            $this->fail('The draft accepted a summary above the character limit.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('santrauka', mb_strtolower($exception->errors()['form.summary'][0]));
        }
    }

    private function parameters(string $value): array
    {
        preg_match_all('/(?<![\pL\pN]):([a-z][a-z0-9_]*)/iu', $value, $matches);
        $keys = array_values(array_unique(array_map(strtolower(...), $matches[1])));
        sort($keys);

        return $keys;
    }
}
