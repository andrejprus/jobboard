<?php

namespace App\Rules\Jobs;

use App\Queries\JobCategories\NativeReferences;
use App\Rules\Fields;
use App\Rules\ValidCurrencyCode;
use App\Rules\ValidPhoneNumber;
use App\Support\Jobs\ScreeningQuestions;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentRule;

final class JobFormRules
{
    /** @param list<string> $fields */
    public static function schema(array $fields, bool $complete, bool $publishing): array
    {
        $presence = fn (FluentRuleContract $rule) => $complete ? $rule->required() : $rule->nullable();
        $minTitle = fn (int $max) => Fields::text($max)->when($complete, fn ($rule) => $rule->min(3));
        $locale = fn () => FluentRule::field()->rule('regex:/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/D');
        $country = fn () => FluentRule::field()->rule('regex:/^[A-Z]{2}$/D');
        $date = fn () => FluentRule::date()->format('Y-m-d')->nullable()
            ->when($publishing, fn ($rule) => $rule->afterOrEqual('today'));
        $amount = fn () => Fields::amount()->nullable();
        $bool = fn () => FluentRule::boolean()->sometimes();
        $bounds = fn (int $min, int $max) => FluentRule::numeric()->between($min, $max)->nullable();
        $skills = fn () => FluentRule::list()->nullable()->max(50)->each(Fields::id()->required()->distinct());

        $rules = [
            'title' => $presence($minTitle(150)),
            'category_id' => $presence(Fields::id())->when($complete, fn ($rule) => $rule->rule(NativeReferences::exists('categories', 'categories'))),
            'subcategory_id' => Fields::id()->nullable()->when($complete,
                fn ($rule) => $rule->rule(Rule::exists('reference_entries', 'id')->where('kind', 'subcategories')->where('active', true))),
            'job_type_id' => $presence(Fields::id())->when($complete, fn ($rule) => $rule->rule(NativeReferences::exists('job_types', 'employment_types'))),
            'language' => $presence($locale()),
            'work_format' => $presence(FluentRule::field()->in(JobFormValidation::WORK_FORMATS)),
            'career_level' => $presence(FluentRule::field()->in(JobFormValidation::CAREER_LEVELS)),
            'department_id' => Fields::id()->nullable(),
            'recruiter_id' => Fields::id()->nullable(),
            'priority' => $presence(FluentRule::field()->in(JobFormValidation::PRIORITIES)),
            'openings' => $presence(FluentRule::integer()->between(1, 1000)),
            'summary' => Fields::text(500)->nullable(),
            'description' => $presence(FluentRule::array(['type', 'content'])),
            'hiring_process' => Fields::text(5000)->nullable(),
            'hiring_process_document' => FluentRule::array(['type', 'content'])->nullable(),
            'education_level' => Fields::text(80)->nullable(),
            'salary' => FluentRule::array(['min', 'max', 'currency', 'period', 'basis', 'negotiable', 'visible'])->nullable()->children([
                'min' => $amount(),
                'max' => $amount(),
                'currency' => FluentRule::field()->nullable()->rule(new ValidCurrencyCode),
                'period' => FluentRule::field()->nullable()->in(JobFormValidation::SALARY_PERIODS),
                'basis' => FluentRule::field()->nullable()->in(JobFormValidation::SALARY_BASES),
                'negotiable' => $bool(),
                'visible' => $bool(),
            ]),
            'location' => FluentRule::array([
                'country', 'region_id', 'city_id', 'city_name', 'postal_code', 'latitude', 'longitude',
                'remote_countries', 'relocation', 'visa_sponsorship',
            ])->nullable()->children([
                'country' => $country()->nullable(),
                'region_id' => Fields::id()->nullable(),
                'city_id' => Fields::id()->nullable(),
                'city_name' => Fields::text(120)->nullable(),
                'postal_code' => Fields::text(20)->nullable(),
                'latitude' => $bounds(-90, 90),
                'longitude' => $bounds(-180, 180),
                'remote_countries' => FluentRule::list()->nullable()->max(100)->each($country()->required()->rule('distinct')),
                'relocation' => $bool(),
                'visa_sponsorship' => $bool(),
            ]),
            'required_skill_ids' => $skills(),
            'preferred_skill_ids' => $skills(),
            'languages' => FluentRule::list()->nullable()->max(20)->each(FluentRule::array(['language', 'level', 'required'])->children([
                'language' => $presence($locale())->rule('distinct'),
                'level' => $presence(FluentRule::field()->in(['A1', 'A2', 'B1', 'B2', 'C1', 'C2', 'native'])),
                'required' => $bool(),
            ])),
            'experience_min' => $bounds(0, 60),
            'experience_max' => $bounds(0, 60),
            'conditions' => FluentRule::array([
                'weekly_hours', 'schedule', 'contract_type', 'starts_on', 'application_deadline', 'probation_months', 'travel_percent',
            ])->nullable()->children([
                'weekly_hours' => $bounds(1, 168),
                'schedule' => Fields::text(150)->nullable(),
                'contract_type' => Fields::text(80)->nullable(),
                'starts_on' => $date(),
                'application_deadline' => $date(),
                'probation_months' => FluentRule::integer()->between(0, 24)->nullable(),
                'travel_percent' => FluentRule::integer()->between(0, 100)->nullable(),
            ]),
            'application' => FluentRule::array(['method', 'external_url', 'resume_required', 'cover_letter_required'])->nullable()->children([
                'method' => FluentRule::field()->nullable()->in(['internal', 'external']),
                'external_url' => Fields::safeUrl()->nullable(),
                'resume_required' => $bool(),
                'cover_letter_required' => $bool(),
            ]),
            'contact' => FluentRule::array(['visibility', 'name', 'email', 'phone'])->nullable()->children([
                'visibility' => FluentRule::field()->nullable()->in(JobFormValidation::CONTACT_VISIBILITIES),
                'name' => Fields::text(150)->nullable(),
                'email' => Fields::email(254)->nullable(),
                'phone' => Fields::text(35)->nullable()->rule(new ValidPhoneNumber),
            ]),
            'screening_questions' => FluentRule::list()->nullable()->max(10)->each(
                FluentRule::array(['id', 'label', 'type', 'required', 'choices', 'min', 'max', 'max_length'])->children([
                    'id' => FluentRule::field()->nullable()->rule('distinct')->rule('regex:/^[A-Za-z0-9_-]{1,48}$/D'),
                    'label' => $presence($minTitle(500))->rule('distinct'),
                    'type' => $presence(FluentRule::field()->in(ScreeningQuestions::TYPES)),
                    'required' => $bool(),
                    'choices' => FluentRule::list()->nullable()->max(30)->each($presence(Fields::text(150))),
                    'min' => $bounds(-1000000000, 1000000000),
                    'max' => $bounds(-1000000000, 1000000000),
                    'max_length' => FluentRule::integer()->between(1, 2000)->nullable(),
                ])
            ),
        ];
        foreach (['responsibilities', 'requirements', 'preferred_qualifications', 'benefits', 'certificates'] as $field) {
            $rules[$field] = FluentRule::list()->nullable()->max(50)->each($presence(Fields::text(500)));
        }

        return ['form' => FluentRule::array($fields)->present()->children($rules)];
    }
}
