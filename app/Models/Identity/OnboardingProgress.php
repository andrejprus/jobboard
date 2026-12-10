<?php

namespace App\Models\Identity;

use App\Enums\Identity\OnboardingStep;
use App\Models\Companies\Company;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $version
 * @property OnboardingStep|null $current_step
 * @property list<string> $skipped_steps
 * @property Carbon|null $privacy_reviewed_at
 * @property Carbon|null $finished_at
 */
final class OnboardingProgress extends Model
{
    protected $table = 'onboarding_progress';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'current_step' => OnboardingStep::class,
            'skipped_steps' => 'array',
            'privacy_reviewed_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return Builder<self> */
    public static function forWorkspace(User $user, ?Company $company): Builder
    {
        return self::query()->where('user_id', $user->id)->where('workspace', self::workspace($company));
    }

    public static function workspace(?Company $company): string
    {
        return $company === null ? 'candidate' : 'company:'.$company->id;
    }
}
