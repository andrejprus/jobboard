<?php

namespace App\Actions\Candidates;

use App\Actions\Notifications\SendCabinetNotification;
use App\Data\Notifications\NotificationContext;
use App\Enums\Notifications\DigestFrequency;
use App\Enums\Notifications\NotificationCategory;
use App\Models\Companies\Company;
use App\Models\Notifications\SavedSearchDelivery;
use App\Models\Users\User;
use App\Notifications\Candidates\SavedSearchMail;
use App\Queries\Candidates\SavedSearchUpdates;
use App\Services\Localization\ManagedLanguage;
use App\Services\Notifications\NotificationPreferences;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

final readonly class DeliverSavedSearchUpdates
{
    public function __construct(
        private SavedSearchUpdates $updates,
        private SendCabinetNotification $inbox,
        private ManagedLanguage $languages,
    ) {}

    /** @return array{in_app:int,email:int} */
    public function run(User $user, ?Company $company, CarbonImmutable $until, bool $send): array
    {
        $key = SavedSearchDelivery::contextKey($user, $company);
        $history = $user->searchDeliveries->firstWhere('context_key', $key)
            ?? new SavedSearchDelivery(['context_key' => $key, 'user_id' => $user->id, 'company_id' => $company?->id]);
        $preferences = NotificationPreferences::for($user);
        $inApp = $preferences['in_app'][NotificationCategory::SavedSearches->value]
            ? $this->since($history->in_app_until, $until, DigestFrequency::Daily) : null;
        $mail = $user->email_verified_at !== null && filter_var($user->email, FILTER_VALIDATE_EMAIL) !== false
            ? $this->since($history->email_until, $until, DigestFrequency::from($preferences['search_digest'])) : null;

        $hits = [];
        $matches = function (?CarbonImmutable $start) use ($user, $company, $until, &$hits): bool {
            return $start !== null && $start->lt($until)
                && ($hits[$start->getTimestamp()] ??= $this->updates->found($user, $company, $start, $until));
        };
        $notice = $matches($inApp);
        $email = $matches($mail?->max(CarbonImmutable::createFromTimestamp((int) ($user->settings?->data['search_digest_since'] ?? 0))));
        if ($send && ($notice || $email)) {
            $locale = $user->preferred_locale ?? app()->getLocale();
            $translator = $this->languages->translatorFor($locale);
            $labels = [
                'subject' => $translator->get('notifications.search.'.($company ? 'candidates' : 'jobs')),
                'body' => $translator->get('notifications.search.body'),
                'action' => $translator->get('notifications.search.action'),
                'settings' => $translator->get('notifications.search.settings'),
            ];

            if ($notice) {
                DB::transaction(function () use ($user, $history, $company, $labels, $key, $until): void {
                    $this->inbox->handle($user, $labels['subject'], $labels['body'], 'matches/'.$key.'/'.$until->timestamp,
                        context: new NotificationContext(NotificationCategory::SavedSearches, companyId: $company?->id));
                    $history->in_app_until = $until;
                    $history->save();
                });
            }

            if ($email && $this->stillSubscribed($user, $company)) {
                $email = Mail::to($user->email)->send(new SavedSearchMail($labels, $company?->id, $locale)) !== null;
                if ($email) {
                    $history->email_until = $until;
                    $history->save();
                }
            } else {
                $email = false;
            }
        }

        return ['in_app' => (int) $notice, 'email' => (int) $email];
    }

    private function since(?CarbonImmutable $previous, CarbonImmutable $until, DigestFrequency $frequency): ?CarbonImmutable
    {
        if ($frequency === DigestFrequency::Off) {
            return null;
        }

        $start = $frequency === DigestFrequency::Weekly ? $until->subWeek() : $until->subDay();

        return $previous?->gt($start) ? null : ($previous ?? $start);
    }

    private function stillSubscribed(User $user, ?Company $company): bool
    {
        $current = $this->updates->recipients()->whereKey($user->id)->whereNotNull('email_verified_at')
            ->where('email', $user->email)->first();

        return $current !== null && NotificationPreferences::for($current)['search_digest'] === NotificationPreferences::for($user)['search_digest']
            && ($current->settings?->data['search_digest_since'] ?? null) === ($user->settings?->data['search_digest_since'] ?? null)
            && ($company === null || $this->updates->companies($current)->whereKey($company->id)->exists());
    }
}
