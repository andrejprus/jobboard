<?php

namespace App\Services\Localization;

use App\Enums\Localization\PublicEnumGroup;
use BackedEnum;
use Illuminate\Support\Arr;
use LogicException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class EnumTranslationRegistry
{
    /** @var array<string, class-string<BackedEnum>> */
    private const array GROUPS = [
        'account_status' => \App\Enums\Users\AccountStatus::class,
        'admin_level' => \App\Enums\Identity\AdminLevel::class,
        'application_method' => \App\Enums\Jobs\ApplicationMethod::class,
        'application_status' => \App\Enums\Applications\ApplicationStatus::class,
        'cabinet' => \App\Enums\Identity\Cabinet::class,
        'candidate_activity_kind' => \App\Enums\Notifications\CandidateActivityKind::class,
        'candidate_admin_status' => \App\Enums\Candidates\CandidateAdminStatus::class,
        'candidate_application_status' => \App\Enums\Applications\CandidateApplicationStatus::class,
        'candidate_search_mode' => \App\Enums\Candidates\CandidateSearchMode::class,
        'company_catalog_sort' => \App\Enums\Companies\CompanyCatalogSort::class,
        'company_invitation_status' => \App\Enums\CompanyTeams\CompanyInvitationStatus::class,
        'company_media_type' => \App\Enums\Companies\CompanyMediaType::class,
        'company_permission' => \App\Enums\CompanyTeams\CompanyPermission::class,
        'company_review_action' => \App\Enums\Companies\CompanyReviewAction::class,
        'company_verification_status' => \App\Enums\Companies\CompanyVerificationStatus::class,
        'contact_message_status' => \App\Enums\ContentManagement\ContactMessageStatus::class,
        'dashboard_period' => \App\Enums\Analytics\DashboardPeriod::class,
        'digest_frequency' => \App\Enums\Notifications\DigestFrequency::class,
        'export_format' => \App\Enums\Reports\ExportFormat::class,
        'interview_format' => \App\Enums\Interviews\InterviewFormat::class,
        'interview_response' => \App\Enums\Interviews\InterviewResponse::class,
        'interview_status' => \App\Enums\Interviews\InterviewStatus::class,
        'job_admin_sort' => \App\Enums\Jobs\JobAdminSort::class,
        'job_command' => \App\Enums\Jobs\JobCommand::class,
        'job_contact_visibility' => \App\Enums\Jobs\JobContactVisibility::class,
        'job_date_filter' => \App\Enums\Jobs\JobDateFilter::class,
        'job_draft_status' => \App\Enums\Jobs\JobDraftStatus::class,
        'job_form_intent' => \App\Enums\Jobs\JobFormIntent::class,
        'job_lifecycle' => \App\Enums\Jobs\JobLifecycle::class,
        'job_management_sort' => \App\Enums\Jobs\JobManagementSort::class,
        'job_moderation_decision' => \App\Enums\Jobs\JobModerationDecision::class,
        'job_priority' => \App\Enums\Jobs\JobPriority::class,
        'job_schedule_type' => \App\Enums\Jobs\JobScheduleType::class,
        'job_search_sort' => \App\Enums\Jobs\JobSearchSort::class,
        'job_search_status' => \App\Enums\CandidateProfiles\JobSearchStatus::class,
        'job_status' => \App\Enums\Jobs\JobStatus::class,
        'language_proficiency' => \App\Enums\CandidateProfiles\LanguageProficiency::class,
        'location_kind' => \App\Enums\Geography\LocationKind::class,
        'locale_direction' => \App\Enums\Localization\LocaleDirection::class,
        'location_sort' => \App\Enums\Geography\LocationSort::class,
        'moderation_status' => \App\Enums\Moderation\ModerationStatus::class,
        'offer_action' => \App\Enums\JobOffers\OfferAction::class,
        'offer_response' => \App\Enums\JobOffers\OfferResponse::class,
        'offer_status' => \App\Enums\JobOffers\OfferStatus::class,
        'privacy_request_kind' => \App\Enums\Users\PrivacyRequestKind::class,
        'privacy_request_status' => \App\Enums\Users\PrivacyRequestStatus::class,
        'probation_period_unit' => \App\Enums\Jobs\ProbationPeriodUnit::class,
        'profile_audience' => \App\Enums\Settings\ProfileAudience::class,
        'profile_entry_type' => \App\Enums\CandidateProfiles\ProfileEntryType::class,
        'recruitment_metric' => \App\Enums\Reports\RecruitmentMetric::class,
        'recruitment_report_group' => \App\Enums\Reports\RecruitmentReportGroup::class,
        'remote_work_preference' => \App\Enums\CandidateProfiles\RemoteWorkPreference::class,
        'report_priority' => \App\Enums\Moderation\ReportPriority::class,
        'report_reason' => \App\Enums\Moderation\ReportReason::class,
        'report_status' => \App\Enums\Moderation\ReportStatus::class,
        'report_target' => \App\Enums\Moderation\ReportTarget::class,
        'resume_format' => \App\Enums\Resumes\ResumeFormat::class,
        'resume_template' => \App\Enums\Resumes\ResumeTemplate::class,
        'resume_visibility' => \App\Enums\Resumes\ResumeVisibility::class,
        'salary_period' => \App\Enums\Jobs\SalaryPeriod::class,
        'salary_tax_type' => \App\Enums\Jobs\SalaryTaxType::class,
        'scorecard_rating' => \App\Enums\Recruitment\ScorecardRating::class,
        'screening_question_type' => \App\Enums\Jobs\ScreeningQuestionType::class,
        'security_event_type' => \App\Enums\Security\SecurityEventType::class,
        'skill_proficiency' => \App\Enums\Candidates\SkillProficiency::class,
        'sort_direction' => \App\Enums\System\SortDirection::class,
        'task_priority' => \App\Enums\Tasks\TaskPriority::class,
        'task_status' => \App\Enums\Tasks\TaskStatus::class,
        'team_member_role' => \App\Enums\CompanyTeams\TeamMemberRole::class,
        'translation_domain' => \App\Enums\TranslationManagement\TranslationDomain::class,
        'translation_source' => \App\Enums\TranslationManagement\TranslationSource::class,
        'translation_status' => \App\Enums\TranslationManagement\TranslationStatus::class,
        'translation_transition' => \App\Enums\TranslationManagement\TranslationTransition::class,
        'user_admin_operation' => \App\Enums\Users\UserAdminOperation::class,
        'user_catalog_sort' => \App\Enums\Users\UserCatalogSort::class,
        'user_role' => \App\Enums\Identity\UserRole::class,
        'work_mode' => \App\Enums\Jobs\JobWorkMode::class,
    ];

    /** @return array<class-string, string> */
    public function technical(): array
    {
        return [
            \App\Enums\BusinessModule::class => 'Владельцы маршрутов и кода.',
            \App\Enums\Identity\AuthenticationAttempt::class => 'Внутренние ключи ограничения частоты попыток.',
            \App\Enums\Identity\DeviceTokenAbility::class => 'Машинные строки области API-токена.',
            \App\Enums\Jobs\MatchingSalaryPeriod::class => 'Машинные значения старого контракта сопоставления зарплаты.',
            \App\Enums\Localization\PublicEnumGroup::class => 'Машинные ключи групп публичного API.',
        ];
    }

    /** @return array<string, class-string<BackedEnum>> */
    public function groups(): array
    {
        return self::GROUPS;
    }

    /** @return list<BackedEnum> */
    public function cases(string $group): array
    {
        return isset(self::GROUPS[$group]) ? self::GROUPS[$group]::cases() : [];
    }

    public function groupFor(BackedEnum $case): string
    {
        static $groups;
        $groups ??= array_flip(self::GROUPS);

        return $groups[$case::class] ?? throw new LogicException('Enum does not have a translation group.');
    }

    public function translationKey(BackedEnum $case): string
    {
        $segment = strtr(strtolower((string) $case->value), ['.' => '_', '-' => '_', ':' => '_']);

        return 'enums.'.$this->groupFor($case).'.'.$segment.'.label';
    }

    /** @return array<string, array{label: string, value: string|int, name: string}> */
    public function keys(): array
    {
        $entries = [];
        foreach ($this->groups() as $group => $class) {
            foreach ($class::cases() as $case) {
                $key = $this->translationKey($case);
                if (isset($entries[$key])) {
                    throw new LogicException("Duplicate enum translation key {$key}.");
                }
                $entries[$key] = ['label' => $group, 'value' => $case->value, 'name' => $case->name];
            }
        }

        return $entries;
    }

    /** @return array<string, string> Historical HTTP key => canonical translation key. */
    public static function publicLegacyAliases(): array
    {
        static $aliases;
        if ($aliases === null) {
            $registry = new self;
            $aliases = [];
            foreach (PublicEnumGroup::cases() as $group) {
                foreach ($group->choices() as $case) {
                    $aliases[$group->translationKey($case)] = $registry->translationKey($case);
                }
            }
        }

        return $aliases;
    }

    /** @param array<string, mixed> $entries @return array<string, mixed> */
    public static function canonicalizeLegacyOverrides(array $entries): array
    {
        foreach (self::publicLegacyAliases() as $legacy => $key) {
            if (array_key_exists($legacy, $entries)) {
                $entries[$key] ??= $entries[$legacy];
                unset($entries[$legacy]);
            }
        }

        return $entries;
    }

    /** @return list<class-string<\UnitEnum>> */
    public function unclassified(): array
    {
        $known = array_fill_keys([...array_values(self::GROUPS), ...array_keys($this->technical())], true);
        $directory = app_path('Enums');
        $classes = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $relative = substr($file->getPathname(), strlen($directory) + 1, -4);
            $class = 'App\\Enums\\'.str_replace(DIRECTORY_SEPARATOR, '\\', $relative);
            if (! isset($known[$class]) && enum_exists($class)) {
                $classes[] = $class;
            }
        }
        sort($classes);

        return $classes;
    }

    /** @return array<string, list<string>> */
    public function missingInstalledLabels(): array
    {
        $keys = array_keys($this->keys());
        $missing = [];
        foreach (glob(lang_path('*'), GLOB_ONLYDIR) as $directory) {
            $file = $directory.'/enums.php';
            $entries = is_file($file) ? Arr::dot(['enums' => require $file]) : [];
            foreach ($keys as $key) {
                if (! $this->hasLabel($entries[$key] ?? null)) {
                    $missing[basename($directory)][] = $key;
                }
            }
        }

        return $missing;
    }

    /** @return array<string, list<string>> */
    public function staleInstalledLabels(): array
    {
        $known = $this->keys();
        $stale = [];
        foreach (glob(lang_path('*'), GLOB_ONLYDIR) as $directory) {
            $file = $directory.'/enums.php';
            if (! is_file($file)) {
                continue;
            }
            foreach (Arr::dot(['enums' => require $file]) as $key => $value) {
                if (str_ends_with($key, '.label') && ! isset($known[$key])) {
                    $stale[basename($directory)][] = $key;
                }
            }
        }

        return $stale;
    }

    public function hasLabel(mixed $label): bool
    {
        return is_string($label) && trim($label) !== '';
    }

    /** @return array<string, array{module: string, class: class-string<BackedEnum>, public: bool, cases: list<array{name: string, value: string|int, translation_key: string}>}> */
    public function catalog(): array
    {
        $catalog = [];
        foreach (self::GROUPS as $group => $class) {
            $module = explode('\\', $class)[2];
            $catalog[$group] = [
                'module' => $module,
                'class' => $class,
                'public' => PublicEnumGroup::tryFrom($group) !== null,
                'cases' => array_map(fn (BackedEnum $case): array => [
                    'name' => $case->name,
                    'value' => $case->value,
                    'translation_key' => $this->translationKey($case),
                ], $class::cases()),
            ];
        }

        return $catalog;
    }
}
