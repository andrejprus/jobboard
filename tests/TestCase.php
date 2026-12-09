<?php

namespace Tests;

use App\Models\Geography\City;
use App\Models\Companies\Company;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\Users\User;
use App\Support\Geography\GeographyNames;
use App\Enums\Identity\AdminLevel;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    /**
     * An employer who owns a company (as every registered employer does).
     */
    protected function employer(array $attributes = []): User
    {
        $user = User::factory()->employer()->create($attributes);
        Company::factory()->for($user)->create();

        return $user->load('company');
    }

    /**
     * An employer account without a company profile.
     */
    protected function employerWithoutCompany(array $attributes = []): User
    {
        return User::factory()->employer()->create($attributes);
    }

    protected function seeker(array $attributes = []): User
    {
        return User::factory()->seeker()->create($attributes);
    }

    /**
     * An administrator; owner level unless another admin level is given. Admins have no company and no applications.
     */
    protected function admin(AdminLevel|string $level = AdminLevel::Owner, array $attributes = []): User
    {
        return User::factory()->admin($level)->create($attributes);
    }

    protected function geographicRegion(string $countryCode, string $code, string $name): Region
    {
        $country = Country::query()->where('code', $countryCode)->firstOrFail();

        return $country->regions()->create([
            'code' => $code, 'name' => $name, 'native_name' => $name, 'slug' => Str::slug($name),
            'search_name' => GeographyNames::normalize($name), 'type' => 'region',
        ]);
    }

    protected function geographicCity(Region $region, string $name): City
    {
        return $region->cities()->create([
            'country_id' => $region->country_id, 'name' => $name, 'native_name' => $name, 'slug' => Str::slug($name),
            'search_name' => GeographyNames::normalize($name), 'type' => 'city',
        ]);
    }

    /**
     * Headers that make Sanctum treat the request as coming from the SPA (cookie session).
     *
     * @return array<string, string>
     */
    protected function spaHeaders(): array
    {
        config(['sanctum.stateful' => ['spa.test']]);

        return ['Origin' => 'https://spa.test', 'Referer' => 'https://spa.test/'];
    }

    /**
     * Make the next request start from scratch like a real one: drop the cached guard users
     * and the session attributes held in memory (saved sessions stay in the session handler,
     * so a session cookie sent with withCredentials() still restores its session).
     */
    protected function forgetAuthentication(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['session']->driver()->flush();
    }
}
