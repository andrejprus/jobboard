<?php

namespace Database\Seeders\Support;

use App\Models\Companies\Company;
use App\Models\Users\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class LegacyCompanyFixtures
{
    public static function recognize(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        foreach (['employer' => 'Test Employer', 'candidate' => 'Test Seeker'] as $cabinet => $name) {
            $credentials = config("identity.development_sign_in.{$cabinet}");
            $user = User::query()->accountAvailable()->where('is_demo', false)
                ->where('email', $credentials['email'])->where('name', $name)
                ->when($cabinet === 'employer', fn ($query) => $query->whereRelation('company', 'slug', 'tech-corp'))->first();
            if ($user?->cabinet() === $cabinet && Hash::check($credentials['password'], $user->getAuthPassword())) {
                $user->update(['is_demo' => true]);
            }
        }

        // The original local seeder created this cohort together with Tech Corp, before is_demo existed.
        $batch = Company::query()->where('slug', 'tech-corp')->whereHas('user', fn ($query) => $query
            ->employers()->where('is_demo', true)->where('email', config('identity.development_sign_in.employer.email')))
            ->value('created_at');
        if (! $batch) {
            return;
        }

        $companies = Company::query()->where('created_at', $batch)->whereHas('user', fn ($query) => $query
            ->employers()->accountAvailable()->where('is_demo', false)->where('created_at', $batch)->where('email_verified_at', $batch))
            ->has('jobs', '>=', 2)->has('jobs', '<=', 6)
            ->whereDoesntHave('jobs', fn ($query) => $query->where('created_at', '!=', $batch))->with('user')->lazyById(50);
        foreach ($companies as $company) {
            $owner = $company->user;
            if (preg_match('/^'.preg_quote(Str::slug($company->name), '/').'-[A-Za-z0-9]{4}$/D', $company->slug)
                && in_array(Str::afterLast($owner->email, '@'), ['example.com', 'example.net', 'example.org'], true)
                && ! Company::query()->where('user_id', $owner->id)->whereKeyNot($company->id)->exists()
                && Hash::check('password', $owner->getAuthPassword())) {
                $owner->update(['is_demo' => true]);
            }
        }
    }
}
