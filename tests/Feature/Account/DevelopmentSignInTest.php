<?php

namespace Tests\Feature\Account;

use Database\Seeders\DevelopmentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class DevelopmentSignInTest extends TestCase
{
    use RefreshDatabase;

    public function test_credentials_rendered_by_laravel_open_the_three_seeded_cabinets(): void
    {
        $this->withoutVite();
        $this->seed(DevelopmentSeeder::class);

        $accounts = $this->accountsIn($this->get('/login')->assertOk());
        $this->assertSame(['admin', 'candidate', 'employer'], array_keys($accounts));
        $this->assertSame($accounts, $this->accountsIn($this->get('/')->assertOk()));

        foreach ($accounts as $cabinet => $credentials) {
            $this->withHeaders($this->spaHeaders())->postJson('/api/v1/auth/login', $credentials)
                ->assertOk()->assertJsonPath('user.cabinet', $cabinet)->assertJsonMissingPath('token');
            $this->forgetAuthentication();
        }
    }

    public function test_production_html_never_exposes_demo_credentials(): void
    {
        $this->withoutVite();
        $this->app['env'] = 'production';

        $this->get('/login')->assertOk()->assertDontSee('development-sign-in')->assertDontSee('admin@example.com');
        $this->get('/')->assertOk()->assertDontSee('development-sign-in');
    }

    private function accountsIn(TestResponse $response): array
    {
        $this->assertSame(1, preg_match('/<script id="development-sign-in" type="application\/json">(.*)<\/script>/u', $response->getContent(), $matches));

        return json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
    }
}
