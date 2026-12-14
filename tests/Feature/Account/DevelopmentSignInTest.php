<?php

namespace Tests\Feature\Account;

use Database\Seeders\DevelopmentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DevelopmentSignInTest extends TestCase
{
    use RefreshDatabase;

    public function test_regular_sign_in_works_in_all_cabinets_without_publishing_the_accounts(): void
    {
        $this->withoutVite();
        $this->seed(DevelopmentSeeder::class);

        $accounts = config('identity.development_sign_in');
        $this->assertSame(['admin', 'candidate', 'employer'], array_keys($accounts));
        foreach (['/login', '/'] as $url) {
            $page = $this->get($url)->assertOk()->assertDontSee('development-sign-in')->assertDontSee('preview-sign-in');
            foreach ($accounts as $account) {
                $page->assertDontSee($account['email'])->assertDontSee(json_encode(['password' => $account['password']]), false);
            }
        }

        foreach ($accounts as $cabinet => $credentials) {
            $this->withHeaders($this->spaHeaders())->postJson('/api/v1/auth/login', $credentials)
                ->assertOk()->assertJsonPath('user.cabinet', $cabinet)->assertJsonMissingPath('token');
            $this->forgetAuthentication();
        }
    }

    public function test_production_html_never_exposes_credentials(): void
    {
        $this->withoutVite();
        $this->app['env'] = 'production';

        $this->get('/login')->assertOk()->assertDontSee('development-sign-in')->assertDontSee('admin@example.com');
        $this->get('/')->assertOk()->assertDontSee('development-sign-in');
    }
}
