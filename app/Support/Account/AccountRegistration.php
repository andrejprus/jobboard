<?php

namespace App\Support\Account;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AccountRegistration
{
    public function create(array $data, bool $employer): User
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
                    'marketing_opt_in' => (bool) ($data['marketing_opt_in'] ?? false),
                ])->save();

                if ($employer) {
                    $company = $user->company()->create([
                        'name' => $data['company_name'],
                        'slug' => Str::slug($data['company_name']).'-'.Str::lower(Str::random(10)),
                    ]);
                    $company->publicProfile()->create([
                        'legal_name' => $data['company_name'],
                        'registration_number' => $data['registration_number'],
                        'country' => Str::upper($data['company_country_code']),
                        'phone' => $data['phone'],
                        'email' => $email,
                    ]);
                } else {
                    $user->careerProfile()->create(['data' => [
                        'first_name' => $data['first_name'],
                        'last_name' => $data['last_name'],
                        'country' => Str::upper($data['country_code']),
                        'locale' => $data['preferred_locale'],
                    ]]);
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
