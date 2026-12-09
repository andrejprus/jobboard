<?php

namespace App\Support\Account;

use App\Models\User;
use App\Support\Candidates\ProfileTaxonomy;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AccountRegistration
{
    public function create(#[\SensitiveParameter] array $data, bool $employer): User
    {
        $email = AccountEmail::normalize($data['email']);

        try {
            return DB::transaction(function () use ($data, $email, $employer) {
                $user = new User([
                    'name' => $data['first_name'].' '.$data['last_name'],
                    'email' => $email,
                    'password' => $data['password'],
                    'role' => $employer ? 'employer' : 'seeker',
                ]);
                $user->forceFill([
                    'first_name' => $data['first_name'],
                    'last_name' => $data['last_name'],
                    'preferred_locale' => $data['preferred_locale'],
                    'country_code' => Str::upper($data['country_code']),
                    'terms_accepted_at' => now(),
                    'marketing_opt_in' => (bool) ($data['marketing_consent'] ?? false),
                ])->save();

                if ($employer) {
                    $company = $user->company()->create([
                        'name' => $data['company_name'],
                        'slug' => Str::slug($data['company_name']).'-'.Str::lower(Str::random(10)),
                    ]);
                    $company->publicProfile()->create([
                        'legal_name' => $data['company_name'],
                        'registration_number' => $data['company_registration_number'] ?? null,
                        'country' => Str::upper($data['company_country']),
                        'country_code' => $data['company_country'],
                        'region_id' => $data['company_region_id'] ?? null,
                        'city_id' => $data['company_city_id'] ?? null,
                        'phone' => $data['phone'],
                        'email' => $data['work_email'] ?? null,
                    ]);
                } else {
                    $identity = [
                        'first_name' => $data['first_name'],
                        'last_name' => $data['last_name'],
                        'country_code' => $data['country_code'],
                        'region_id' => $data['region_id'] ?? null,
                        'city_id' => $data['city_id'] ?? null,
                        'locale' => $data['preferred_locale'],
                    ];
                    $user->careerProfile()->create(['data' => ProfileTaxonomy::withLocation($identity, $identity)]);
                }

                return $user;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            if (AccountEmail::query($email)->exists()) {
                throw ValidationException::withMessages(['email' => ['An account already uses this email address.']]);
            }

            throw $exception;
        }
    }
}
