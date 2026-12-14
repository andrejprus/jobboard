<?php

namespace App\Actions\Identity;

use App\Actions\CandidateProfiles\CreateCandidateProfile;
use App\Actions\Companies\CreateCompany;
use App\Data\Identity\RegistrationData;
use App\Data\Identity\RegistrationResult;
use App\Enums\Identity\AuthenticationAttempt;
use App\Enums\Identity\UserRole;
use App\Exceptions\ApiProblem;
use App\Models\Settings\PlatformSetting;
use App\Models\Users\User;
use App\Queries\ContentManagement\PlatformContent;
use App\Services\Identity\AuthenticationAttempts;
use App\Support\Identity\AccountEmail;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Throwable;

final class RegisterUser
{
    public function __construct(
        private readonly AuthenticationAttempts $attempts,
        private readonly CreateCandidateProfile $createProfile,
        private readonly CreateCompany $createCompany,
        private readonly PlatformContent $content,
    ) {}

    public function __invoke(#[\SensitiveParameter] RegistrationData $data, ?string $ip): RegistrationResult
    {
        ApiProblem::unless(PlatformSetting::get('registration_enabled'), 403, 'jobboard_validation.registration_closed');
        $this->attempts->take(AuthenticationAttempt::Register, $data->email, $ip);
        $email = AccountEmail::normalize($data->email);
        $passwordHash = Hash::make($data->password);

        try {
            return DB::transaction(function () use ($data, $email, $passwordHash): RegistrationResult {
                if (AccountEmail::query($email)->exists()) {
                    $this->rejectDuplicate();
                }

                if ($data->requiresTermsVersion || $data->termsVersion !== null) {
                    $terms = $this->content->findPublished('terms', $data->locale);
                    if ($terms === null || $data->termsVersion !== $terms->version) {
                        throw ValidationException::withMessages([
                            'terms_accepted' => [__('jobboard_validation.terms_version_changed')],
                        ]);
                    }
                }

                $user = new User([
                    'name' => $data->firstName.' '.$data->lastName,
                    'email' => $email,
                    'password' => $passwordHash,
                    'role' => $data->company === null ? UserRole::Seeker : UserRole::Employer,
                ]);
                $user->forceFill([
                    'first_name' => $data->firstName,
                    'last_name' => $data->lastName,
                    'preferred_locale' => $data->locale,
                    'country_code' => $data->country,
                    'terms_accepted_at' => now(),
                    'terms_version' => $data->termsVersion,
                    'marketing_opt_in' => $data->marketingConsent,
                ])->save();

                if ($data->company === null) {
                    ($this->createProfile)($user, $data->regionId, $data->cityId);
                } else {
                    ($this->createCompany)($user, $data->company);
                }

                $result = new RegistrationResult($user);
                DB::afterCommit(static function () use ($result): void {
                    try {
                        event(new Registered($result->user));
                    } catch (Throwable $failure) {
                        $result->verificationFailed = true;
                        logger()->warning('Registration verification notification failed.', ['type' => $failure::class]);
                    }
                });

                return $result;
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
