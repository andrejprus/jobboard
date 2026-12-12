<?php

namespace App\Rules\Jobs;

use App\Enums\CandidateProfiles\LanguageProficiency;
use App\Enums\Jobs\ApplicationMethod;
use App\Enums\Jobs\JobContactVisibility;
use App\Enums\Jobs\JobPriority;
use App\Enums\Jobs\JobScheduleType;
use App\Enums\Jobs\JobWorkMode;
use App\Enums\Jobs\ProbationPeriodUnit;
use App\Enums\Jobs\SalaryPeriod;
use App\Enums\Jobs\SalaryTaxType;
use App\Enums\Jobs\ScreeningQuestionType;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\JobCategories\ReferenceEntry;
use App\Queries\JobCategories\NativeReferences;
use App\Rules\Fields;
use App\Rules\ValidCurrencyAmount;
use App\Rules\ValidCurrencyCode;
use App\Rules\ValidPhoneNumber;
use App\Support\Jobs\ScreeningQuestions;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentRule;

final class JobFormRules
{
    public const MAX_ADDITIONAL_WORKPLACES = 9;

    public const MAX_LANGUAGES = 20;

    public static function occupation(bool $complete): array
    {
        $skills = fn () => FluentRule::list()->nullable()->max(50)->each(Fields::id()->required()->distinct());

        return [
            'subcategory_id' => Fields::id()->nullable()->when($complete,
                fn ($rule) => $rule->rule(Rule::exists(ReferenceEntry::class, 'id')->where('kind', 'subcategories')->where('active', true))),
            'profession_id' => Fields::id()->nullable(),
            'specialization_id' => Fields::id()->nullable(),
            'additional_category_ids' => FluentRule::list()->nullable()->max(10)->each(Fields::id()->required()->distinct()),
            'required_skill_ids' => $skills(),
            'preferred_skill_ids' => $skills(),
            'required_certification_ids' => FluentRule::list()->nullable()->max(20)->each(Fields::id()->required()->distinct()),
            'preferred_certification_ids' => FluentRule::list()->nullable()->max(20)->each(Fields::id()->required()->distinct()),
        ];
    }

    /** @param list<string> $fields */
    public static function schema(array $fields, bool $complete, array $futureDates = []): array
    {
        $presence = fn (FluentRuleContract $rule) => $complete ? $rule->required() : $rule->nullable();
        $minTitle = fn (int $max) => Fields::text($max)->when($complete, fn ($rule) => $rule->min(3));
        $locale = fn () => FluentRule::field()->rule('regex:/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/D');
        $country = fn () => FluentRule::field()->rule('regex:/^[A-Z]{2}$/D');
        $date = fn (string $field) => FluentRule::date()->format('Y-m-d')->nullable()
            ->when(in_array($field, $futureDates, true), fn ($rule) => $rule->afterOrEqual('today'));
        $amount = fn () => Fields::amount()->bail()->nullable()->rule(new ValidCurrencyAmount('form.salary.currency'));
        $bool = fn () => FluentRule::boolean()->sometimes();
        $bounds = fn (int $min, int $max) => FluentRule::numeric()->between($min, $max)->nullable();
        $referenceCode = fn () => Fields::text(80)->rule('regex:/^[a-z0-9][a-z0-9_-]*$/D');

        $rules = [
            'title' => $presence($minTitle(150)),
            'category_id' => $presence(Fields::id())->rule(NativeReferences::exists(Category::class)),
            ...self::occupation($complete),
            'job_type_id' => $presence(Fields::id())->when($complete, fn ($rule) => $rule->rule(NativeReferences::exists(JobType::class))),
            'language' => $presence($locale()),
            'work_mode' => FluentRule::enum(JobWorkMode::class)->sometimes()->required(),
            'work_format' => $presence($referenceCode()),
            'career_level' => $presence($referenceCode()),
            'department_id' => Fields::id()->nullable(),
            'company_office_id' => Fields::id()->nullable(),
            'recruiter_id' => Fields::id()->nullable(),
            'priority' => $presence(FluentRule::enum(JobPriority::class)),
            'openings' => $presence(FluentRule::integer()->between(1, 1000)),
            'summary' => Fields::text(500)->nullable(),
            'description' => $presence(FluentRule::array(['type', 'content'])),
            'benefit_codes' => FluentRule::list()->nullable()->max(50)->each($referenceCode()->required()->distinct()),
            'hiring_process' => Fields::text(5000)->nullable(),
            'hiring_process_document' => FluentRule::array(['type', 'content'])->nullable(),
            'education_level' => Fields::text(80)->nullable(),
            'expires_on' => $date('expires_on'),
            'salary' => FluentRule::array(['min', 'max', 'currency', 'period', 'basis', 'negotiable', 'visible'])->nullable()->children([
                'min' => $amount(),
                'max' => $amount(),
                'currency' => FluentRule::field()->nullable()->rule(new ValidCurrencyCode),
                'period' => FluentRule::enum(SalaryPeriod::class)->nullable(),
                'basis' => FluentRule::enum(SalaryTaxType::class)->nullable(),
                'negotiable' => $bool(),
                'visible' => $bool(),
            ]),
            'location' => FluentRule::array([
                'country', 'region_id', 'city_id', 'city_name', 'address', 'postal_code', 'latitude', 'longitude',
                'remote_countries', 'relocation', 'visa_sponsorship',
            ])->nullable()->children([
                'country' => $country()->nullable(),
                'region_id' => Fields::id()->nullable(),
                'city_id' => Fields::id()->nullable(),
                'city_name' => Fields::text(120)->nullable(),
                'address' => Fields::text(255)->nullable(),
                'postal_code' => Fields::text(20)->nullable(),
                'latitude' => $bounds(-90, 90),
                'longitude' => $bounds(-180, 180),
                'remote_countries' => FluentRule::list()->nullable()->max(100)->each($country()->required()->rule('distinct')),
                'relocation' => $bool(),
                'visa_sponsorship' => $bool(),
            ]),
            'additional_locations' => FluentRule::list()->nullable()->max(self::MAX_ADDITIONAL_WORKPLACES)->each(
                FluentRule::array(['country', 'region_id', 'city_id', 'city_name'])->children([
                    'country' => $presence($country()),
                    'region_id' => Fields::id()->nullable(),
                    'city_id' => $presence(Fields::id()->distinct()),
                    'city_name' => Fields::text(120)->nullable(),
                ])
            ),
            'languages' => FluentRule::list()->nullable()->max(self::MAX_LANGUAGES)->each(FluentRule::array(['language', 'level', 'required'])->children([
                'language' => $presence($locale())->rule('distinct'),
                'level' => $presence(FluentRule::enum(LanguageProficiency::class)),
                'required' => $bool(),
            ])),
            'experience_min' => FluentRule::integer(strict: true)->between(0, 60)->nullable(),
            'experience_max' => FluentRule::integer(strict: true)->between(0, 60)->nullable(),
            'conditions' => FluentRule::array([
                'weekly_hours', 'schedule', 'schedule_type', 'contract_type', 'starts_on', 'application_deadline',
                'probation_months', 'probation_period', 'probation_period_unit', 'business_travel_required', 'travel_percent',
            ])->nullable()->children([
                'weekly_hours' => FluentRule::numeric()->positive()->max(168)->nullable(),
                'schedule' => Fields::text(150)->nullable(),
                'schedule_type' => FluentRule::enum(JobScheduleType::class)->nullable(),
                'contract_type' => Fields::text(80)->nullable(),
                'starts_on' => $date('conditions.starts_on'),
                'application_deadline' => FluentRule::field()->nullable()->rule(new ValidApplicationDeadline),
                'probation_months' => FluentRule::integer()->between(0, 24)->nullable(),
                'probation_period' => FluentRule::integer()->between(0, ProbationPeriodUnit::Days->maximum())->nullable(),
                'probation_period_unit' => FluentRule::enum(ProbationPeriodUnit::class)->nullable(),
                'business_travel_required' => FluentRule::boolean()->nullable(),
                'travel_percent' => FluentRule::integer()->between(0, 100)->nullable(),
            ]),
            'application' => FluentRule::array(['method', 'external_url', 'resume_required', 'resume_upload_allowed', 'cover_letter_required'])->nullable()->children([
                'method' => FluentRule::enum(ApplicationMethod::class)->nullable(),
                'external_url' => Fields::safeUrl()->nullable(),
                'resume_required' => $bool(),
                'resume_upload_allowed' => $bool(),
                'cover_letter_required' => $bool(),
            ]),
            'contact' => FluentRule::array(['visibility', 'name', 'email', 'phone'])->nullable()->children([
                'visibility' => FluentRule::enum(JobContactVisibility::class)->nullable(),
                'name' => Fields::text(150)->nullable(),
                'email' => Fields::email(254)->nullable(),
                'phone' => Fields::text(35)->nullable()->rule(new ValidPhoneNumber),
            ]),
            'screening_questions' => FluentRule::list()->nullable()->max(ScreeningQuestions::MAX_QUESTIONS)->each(
                FluentRule::array(['id', 'label', 'type', 'required', 'choices', 'min', 'max', 'max_length'])->children([
                    'id' => FluentRule::field()->nullable()->rule('distinct')->rule('regex:/^[A-Za-z0-9_-]{1,48}$/D'),
                    'label' => $presence($minTitle(500))->rule('distinct'),
                    'type' => $presence(FluentRule::enum(ScreeningQuestionType::class)),
                    'required' => $bool(),
                    'choices' => FluentRule::list()->nullable()->max(ScreeningQuestions::MAX_CHOICES)->each($presence(Fields::text(150))),
                    'min' => $bounds(-ScreeningQuestions::MAX_ABSOLUTE_NUMBER, ScreeningQuestions::MAX_ABSOLUTE_NUMBER),
                    'max' => $bounds(-ScreeningQuestions::MAX_ABSOLUTE_NUMBER, ScreeningQuestions::MAX_ABSOLUTE_NUMBER),
                    'max_length' => FluentRule::integer()->between(1, ScreeningQuestions::MAX_ANSWER_LENGTH)->nullable(),
                ])
            ),
        ];
        foreach (['responsibilities', 'requirements', 'preferred_qualifications', 'benefits', 'certificates'] as $field) {
            $rules[$field] = FluentRule::list()->nullable()->max(50)->each($presence(Fields::text(500)));
        }

        return ['form' => FluentRule::array($fields)->present()->children($rules)];
    }
}
