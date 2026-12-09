<?php

namespace App\Actions\Identity;

use App\Actions\CandidateProfiles\CreateCandidateProfile;
use App\Actions\Companies\CreateCompany;
use App\Data\Identity\RegistrationData;
use App\Models\Settings\PlatformSetting;
use App\Models\Users\User;
use App\Services\Identity\AuthenticationAttempts;
use App\Support\Identity\AccountEmail;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class RegisterUser
{
    public function __construct(
        private readonly AuthenticationAttempts $attempts,
        private readonly CreateCandidateProfile $createProfile,
        private readonly CreateCompany $createCompany,
    ) {}

    public function __invoke(#[\SensitiveParameter] RegistrationData $data, ?string $ip): User
    {
        abort_unless(PlatformSetting::get('registration_enabled'), 403, __('jobboard_validation.registration_closed'));
        $this->attempts->take('register', $data->email, $ip, perSource: 12, perAccount: 3);
        $email = AccountEmail::normalize($data->email);

        try {
            return DB::transaction(function () use ($data, $email) {
                if (AccountEmail::query($email)->exists()) {
                    $this->rejectDuplicate();
                }

                $user = new User([
                    'name' => $data->firstName.' '.$data->lastName,
                    'email' => $email,
                    'password' => $data->password,
                    'role' => $data->company === null ? 'seeker' : 'employer',
                ]);
                $user->forceFill([
                    'first_name' => $data->firstName,
                    'last_name' => $data->lastName,
                    'preferred_locale' => $data->locale,
                    'country_code' => strtoupper($data->country),
                    'terms_accepted_at' => now(),
                    'marketing_opt_in' => $data->marketingConsent,
                ])->save();

                if ($data->company === null) {
                    ($this->createProfile)($user, $data->regionId, $data->cityId);
                } else {
                    ($this->createCompany)($user, $data->company);
                }

                DB::afterCommit(static function () use ($user): void {
                    try {
                        event(new Registered($user));
                    } catch (Throwable $failure) {
                        logger()->warning('Registration verification notification failed.', ['type' => $failure::class]);
                    }
                });

                return $user;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            if (AccountEmail::query($email)->exists()) {
                $this->rejectDuplicate();
            }

            throw $exception;
        }
    }

    private function rejectDuplicate(): never
    {
        throw ValidationException::withMessages(['email' => [__('jobboard_validation.duplicate_email')]]);
    }
}
