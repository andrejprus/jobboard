<?php

use App\Data\Companies\PublicCompanyFilters;
use App\Enums\Applications\CandidateApplicationGroup;
use App\Enums\CandidateProfiles\LanguageProficiency;
use App\Enums\Candidates\CandidateSearchMode;
use App\Enums\Candidates\SkillProficiency;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Companies\CompanyType;
use App\Enums\Companies\CompanyVerificationStatus;
use App\Enums\Companies\SalaryTransparency;
use App\Enums\Geography\LocationKind;
use App\Enums\Geography\LocationSort;
use App\Enums\Jobs\JobAdminSort;
use App\Enums\Jobs\JobDateFilter;
use App\Enums\Jobs\JobLifecycle;
use App\Enums\Jobs\JobManagementSort;
use App\Enums\Jobs\JobPriority;
use App\Enums\Jobs\JobScheduleType;
use App\Enums\Jobs\JobSearchSort;
use App\Enums\Jobs\JobStatus;
use App\Enums\Jobs\JobWorkMode;
use App\Enums\Jobs\SalaryPeriod;
use App\Enums\Moderation\ModerationStatus;
use App\Enums\Notifications\NotificationCategory;
use App\Enums\Reports\ExportFormat;
use App\Enums\Reports\RecruitmentMetric;
use App\Enums\Reports\RecruitmentReportGroup;
use App\Enums\System\SortDirection;
use App\Enums\TranslationManagement\TranslationDomain;
use App\Enums\TranslationManagement\TranslationExchangeFormat;
use App\Enums\TranslationManagement\TranslationStatus;
use App\Filters\Jobs\JobSearchFilters;
use App\Http\Requests\Applications\SearchAdminApplicationsRequest;
use App\Http\Requests\Media\ImageVariantRequest;

$id = ['type' => 'integer', 'minimum' => 1];
$text = static fn (int $length): array => ['type' => 'string', 'maxLength' => $length];
$backed = static fn (string $class): array => enumSchema($class);
$enum = static fn (string ...$values): array => ['type' => 'string', 'enum' => $values];
$country = ['type' => 'string', 'pattern' => '^[A-Za-z]{2}$'];
$date = ['type' => 'string', 'format' => 'date'];
$flag = ['type' => 'integer', 'enum' => [0, 1]];
$companyLists = array_fill_keys(
    array_map(static fn (string $key): string => $key.'[]', array_keys(PublicCompanyFilters::REFERENCE_LISTS)),
    ['type' => 'array', 'minItems' => 1, 'maxItems' => 20, 'uniqueItems' => true, 'items' => $id],
);
$page = ['page' => [...$id, 'maximum' => 1000000, 'default' => 1]];
$boundedPage = [...$page, 'per_page' => [...$id, 'maximum' => 50]];
$place = ['country_code' => $country, 'region_id' => $id, 'city_id' => $id];
$placeNames = ['country' => $text(100), 'city' => $text(100)];
$geo = [
    'q' => $text(120), 'locale' => ['type' => 'string', 'description' => 'Код языка выдачи.'],
    'id' => $id, 'code' => $country, 'kind' => $backed(LocationKind::class),
    'sort' => [...$backed(LocationSort::class), 'description' => 'default учитывает порядок в справочнике. name сортирует по нормализованному названию.'],
    ...$boundedPage, 'page' => [...$id, 'maximum' => 10000],
];

$cursor = ['type' => 'string', 'maxLength' => 256, 'description' => 'Курсор из предыдущего ответа для того же списка и фильтров.'];
$feedSize = [...$id, 'maximum' => 50];
$inbox = [
    'cursor' => $cursor, 'limit' => [...$feedSize, 'default' => 30], 'search' => $text(150),
    'summary' => ['type' => 'integer', 'enum' => [0, 1], 'description' => 'Отдельный запрос числа непрочитанных. При значении 1 возвращает заголовок X-Unread-Count.'],
];
$messagePage = ['cursor' => $cursor, 'limit' => [...$feedSize, 'default' => 50]];
$messageHistory = ['before' => $id, 'after' => $id, 'limit' => [...$feedSize, 'default' => 30]];
$notificationPage = [
    'category' => $enum(...array_column(NotificationCategory::cases(), 'value')),
    ...$page, 'pagination' => $enum('cursor'), 'cursor' => $cursor,
    'limit' => [...$feedSize, 'description' => 'Включает курсорную выдачу. Не совмещается с page.'],
];

$jobAmount = ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,8})(?:[.][0-9]{1,4})?$',
    'description' => 'Точная сумма в основных денежных единицах. Требует salary_currency и salary_period.'];
$jobFlags = array_fill_keys(['experience_required', 'driving_license_required', 'access_to_own_car', 'has_salary', 'verified_company', 'no_experience', 'internship', 'relocation', 'visa_sponsorship', 'only_new', 'business_travel_required'],
    ['type' => 'integer', 'enum' => [0, 1]]);
$paths = array_fill_keys(['category_ids[]', 'subcategory_ids[]'], ['type' => 'array', 'uniqueItems' => true, 'items' => $id]);
$references = [
    ...$boundedPage, 'locale' => $text(42), 'parent_id' => $id,
    ...array_fill_keys(['include_narrower', 'include_paths', 'catalog'], ['type' => 'integer', 'enum' => [0, 1]]),
    'ids[]' => ['type' => 'array', 'maxItems' => 20, 'uniqueItems' => true, 'items' => $id],
    'codes[]' => ['type' => 'array', 'maxItems' => 20, 'uniqueItems' => true, 'items' => $text(80)],
    'q' => [...$text(100), 'description' => 'Поиск по коду, основному названию и его переводам.'],
    'group_names' => ['type' => 'integer', 'enum' => [0, 1], 'description' => 'В фильтре профессий объединяет одинаковые названия на выбранном языке до пагинации. Поле profession_ids содержит все доступные идентификаторы группы.'],
    'category_ids[]' => [...$paths['category_ids[]'], 'description' => 'Только для профессий. Идентификаторы категорий вакансий.'],
    'subcategory_ids[]' => [...$paths['subcategory_ids[]'], 'description' => 'Только для профессий. Ветви уточняют выбор внутри своих категорий.'],
];
$jobLists = [
    ...$paths,
    'profession_ids[]' => ['type' => 'array', 'uniqueItems' => true, 'items' => $id],
    'certifications[]' => ['type' => 'array', 'maxItems' => 20, 'uniqueItems' => true, 'items' => $id],
    'skills[]' => ['type' => 'array', 'maxItems' => 20, 'uniqueItems' => true, 'items' => $id],
    'languages[]' => ['type' => 'array', 'maxItems' => 12, 'uniqueItems' => true, 'items' => $text(20)],
    'benefits[]' => ['type' => 'array', 'maxItems' => 20, 'uniqueItems' => true, 'items' => $text(80)],
];
$jobSearch = [
    'salary_type' => $enum('fixed', 'variable', 'mixed'),
    'min_openings' => $id,
    'max_weekly_hours' => [...$id, 'maximum' => 168],
    'workload_percent' => [...$id, 'maximum' => 100],
    'specialization_id' => $id, 'schedule_type' => $backed(JobScheduleType::class), 'contract_type' => $text(80),
    ...$place, ...$placeNames, 'location' => $text(150), 'search' => $text(255), 'q' => $text(150),
    'category_id' => $id, 'subcategory_id' => $id, 'profession_id' => $id, 'company_id' => $id,
    'type' => [...$id, 'description' => 'Прежний идентификатор типа занятости.'],
    'employment_type' => [...$id, 'description' => 'Идентификатор активного типа занятости.'],
    'work_mode' => $backed(JobWorkMode::class),
    'radius_km' => [...$id, 'maximum' => 500, 'description' => 'Радиус от города с координатами, в пределах выбранной страны.'],
    'salary_min' => $jobAmount, 'salary_max' => $jobAmount,
    'salary_currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
    'salary_period' => ['type' => 'string', 'enum' => [...SalaryPeriod::values(), JobSearchFilters::AS_REPORTED],
        'description' => 'reported сравнивает опубликованные суммы без пересчёта времени. Для конкретного периода требуется подтверждённая единица оплаты.'],
    'experience_level' => $text(80), 'education_level' => $text(80),
    'published_within' => $backed(JobDateFilter::class),
    'sort' => [...$backed(JobSearchSort::class),
        'description' => 'Для сортировки по зарплате нужны единые валюта и период оплаты. Скрытые суммы не участвуют.'],
    ...$jobFlags, ...$jobLists,
];

$imageWidth = ['type' => 'integer', 'enum' => ImageVariantRequest::WIDTHS,
    'description' => 'Ширина варианта WebP в пикселях. Исходное изображение не увеличивается.'];

return [
    'audience.public.company-media.show' => ['w' => $imageWidth],
    'audience.candidate.profile.avatar.show' => ['w' => $imageWidth],
    'audience.public.candidate-avatar' => ['w' => $imageWidth],
    'audience.employer.candidate-avatar' => ['company_id' => $id, 'w' => $imageWidth],
    'audience.admin.contact-messages.index' => [...$page, 'status' => [...$enum('open', 'resolved'), 'default' => 'open']],
    'audience.employer.dashboard' => ['company_id' => $id],
    ...array_fill_keys(['audience.employer.company.show', 'audience.employer.company.update',
        'audience.employer.company.media.store', 'audience.employer.company.media.destroy'], ['company_id' => $id]),
    ...array_fill_keys(['audience.employer.favorite-candidates.index', 'audience.employer.saved-searches.index',
        'audience.employer.offers.index'], [...$page, 'company_id' => $id]),
    ...array_fill_keys(['audience.employer.candidates.show', 'audience.employer.favorite-candidates.store', 'audience.employer.favorite-candidates.destroy',
        'audience.employer.saved-searches.store', 'audience.employer.saved-searches.show',
        'audience.employer.saved-searches.destroy'], ['company_id' => $id]),
    'audience.candidate.profile.entries.index' => [...$page, 'type' => $enum('work', 'education', 'certificate', 'language', 'skill', 'portfolio'),
        'q' => [...$text(150), 'description' => 'Поиск по названию сертификата или проекта среди записей владельца.']],
    'audience.candidate.offers.index' => [...$page, 'offer_id' => $id],
    'audience.candidate.applications.offers.index' => [...$page, 'offer_id' => $id],
    'audience.candidate.messages.index' => $inbox,
    'audience.employer.messages.index' => [...$inbox, 'company_id' => $id],
    'audience.candidate.messages.show' => $messagePage,
    'audience.employer.messages.show' => [...$messagePage, 'company_id' => $id],
    'audience.candidate.messages.history' => $messageHistory,
    'audience.employer.messages.history' => [...$messageHistory, 'company_id' => $id],
    'audience.candidate.notifications.index' => [...$notificationPage, 'unread' => $flag],
    'audience.employer.notifications' => [...$notificationPage, 'company_id' => $id, 'unread' => $flag],
    'audience.employer.notifications.read-all' => ['company_id' => $id],
    'audience.employer.notifications.read' => ['company_id' => $id],
    ...array_fill_keys(['audience.employer.team.index', 'audience.employer.team.departments', 'audience.employer.team.invitations.index',
        'audience.employer.team.history', 'audience.employer.team.assignments'], [...$page, 'company_id' => $id]),
    ...array_fill_keys(['audience.employer.team.store', 'audience.employer.team.update', 'audience.employer.team.invitations.revoke',
        'audience.employer.team.ownership'], ['company_id' => $id]),
    'audience.employer.team.eligible' => [...$page, 'company_id' => $id, 'job_id' => $id,
        'ability' => $enum('applications.manage', 'applications.view', 'tasks.manage')],
    'audience.employer.job-form.options' => [...$page, 'company_id' => $id, 'department_id' => $id, 'recruiter_id' => $id,
        'compact_taxonomy' => ['type' => 'integer', 'enum' => [0, 1]]],
    'auth.tokens.index' => [...$boundedPage, 'per_page' => [...$id, 'maximum' => 50, 'default' => 25]],
    'audience.employer.onboarding.show' => ['company_id' => ['type' => 'integer', 'minimum' => 1]],
    'audience.employer.onboarding.update' => ['company_id' => ['type' => 'integer', 'minimum' => 1]],
    'audience.public.job-discovery.index' => $page,
    'audience.public.job-discovery.show' => $page,
    'audience.public.jobs.index' => [...$page, ...$jobSearch],
    'audience.candidate.jobs.card-states' => [
        'job_ids[]' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 20, 'uniqueItems' => true, 'items' => $id,
            'description' => 'Идентификаторы вакансий текущей страницы. Возвращаются только активные публичные вакансии с состоянием текущего соискателя.'],
    ],
    'audience.candidate.jobs' => [...$page, ...$jobSearch],
    'audience.public.companies.index' => [...$page, ...$companyLists, 'q' => $text(100), 'id' => $id,
        'country_code' => $country, 'region_id' => $id, 'industry_id' => $id, 'ownership_type_id' => $id,
        'city_ids[]' => ['type' => 'array', 'maxItems' => 20, 'uniqueItems' => true, 'items' => $id],
        'size' => $text(100), 'size_group' => $enum('solo', 'micro', 'small', 'medium', 'large', 'enterprise', 'global_enterprise'),
        'company_type' => $backed(CompanyType::class),
        'sort' => $enum(...PublicCompanyFilters::SORTS),
        'employees_min' => $id, 'employees_max' => $id, 'founded_from' => $id, 'founded_to' => $id, 'jobs_min' => $id,
        'work_mode' => $backed(JobWorkMode::class),
        'job_work_mode' => $backed(JobWorkMode::class),
        'schedule_type' => $backed(JobScheduleType::class),
        'category_id' => $id, 'subcategory_id' => $id, 'profession_id' => $id, 'specialization_id' => $id, 'job_type_id' => $id,
        'contract_type' => $text(100), 'language_codes[]' => ['type' => 'array', 'maxItems' => 12, 'items' => $text(12)],
        'salary_policy' => $backed(SalaryTransparency::class),
        'salary_currency' => $text(3), 'salary_period' => $backed(SalaryPeriod::class),
        'salary_tax_type' => $enum('gross', 'net'), 'salary_min' => ['type' => 'number'], 'salary_max' => ['type' => 'number'],
        ...array_fill_keys(['verified', 'has_jobs', 'headquarters_only', 'has_branches', 'international_offices',
            'public_salary', ...PublicCompanyFilters::CAREER_FLAGS], $flag),
    ],
    'audience.candidate.company-searches.index' => $page,
    'audience.employer.company.documents.index' => [...$page, 'company_id' => $id],
    'audience.employer.company.documents.store' => ['company_id' => $id],
    'audience.employer.company.documents.update' => ['company_id' => $id],
    'audience.employer.company.documents.destroy' => ['company_id' => $id],
    'audience.employer.company.documents.download' => ['company_id' => $id],
    'audience.admin.companies.index' => [...$page, 'search' => $text(255),
        'company_status' => $backed(CompanyStatus::class),
        'status' => $backed(CompanyVerificationStatus::class)],
    'audience.public.companies.show' => $page,
    'audience.public.languages.index' => $page,
    'audience.public.translations.manifest' => ['groups[]' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 24, 'uniqueItems' => true, 'items' => $text(64)]],
    'audience.admin.translation-workspace.index' => [
        ...$boundedPage, 'locale' => $text(42), 'group' => $text(64), 'q' => $text(160),
        'domain' => $backed(TranslationDomain::class),
        'status' => $backed(TranslationStatus::class),
    ],
    'audience.admin.translation-workspace.exchange.export' => [
        'locale' => $text(42), 'format' => $backed(TranslationExchangeFormat::class),
        'group' => $text(64), ...$page,
    ],
    'audience.admin.translation-workspace.audit' => ['locale' => $text(42), 'domain' => $backed(TranslationDomain::class)],
    'audience.admin.translation-workspace.dictionaries.index' => [...$page, 'locale' => $text(42), 'q' => $text(100)],
    'audience.admin.translation-workspace.dictionaries.history' => [...$page, 'locale' => $text(42)],
    'audience.admin.translation-workspace.machine.index' => [...$page, 'locale' => $text(42)],
    'audience.admin.content.revisions' => $page,
    'audience.public.references.index' => $references,
    'taxonomy.professions.index' => $references,
    'taxonomy.professions.search' => $references,
    'audience.public.references.professions.recommendations' => ['locale' => $text(42), 'specialization_id' => $id],
    'audience.admin.references.index' => [...$boundedPage, 'q' => $text(100)],
    'audience.public.translations.show' => [
        'groups[]' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 24, 'uniqueItems' => true,
            'items' => ['type' => 'string'], 'description' => 'Группы общих словарей. При отсутствии параметра выдаются импортированные строки.'],
    ],
    ...array_fill_keys(['countries', 'regions'], $geo),
    'search' => [...$geo, 'sort' => [...$geo['sort'], 'default' => 'name']],
    'export' => ['country' => $country],
    ...array_fill_keys(['country-cities', 'region-cities'], [
        ...$geo, 'type' => ['type' => 'string', 'pattern' => '^[a-z][a-z_]{0,39}$'],
    ]),
    ...array_fill_keys(['country', 'region', 'city'], ['locale' => $geo['locale']]),
    'audience.candidate.resumes.index' => $page,
    'audience.candidate.resumes.versions.access-history' => ['cursor' => [
        ...$text(256), 'pattern' => '^[A-Za-z0-9_-]+$', 'description' => 'Курсор следующей страницы событий выбранной версии.',
    ]],
    'audience.candidate.resumes.versions.download' => ['preview' => ['type' => 'integer', 'enum' => [0, 1]]],
    'audience.employer.candidate-resumes' => [...$page, 'company_id' => $id],
    'audience.candidate.applications.index' => [
        ...$page, 'job_id' => $id, 'application_id' => $id,
        'status_group' => $backed(CandidateApplicationGroup::class),
    ],
    'audience.candidate.saved-searches.index' => $page,
    'audience.candidate.saved-matches.index' => $page,
    'audience.employer.applications.index' => [...$boundedPage, 'company_id' => $id, 'job_id' => $id, 'search' => $text(150)],
    ...array_fill_keys(['audience.employer.pipeline.stages', 'audience.employer.pipeline.stages.update',
        'audience.employer.applications.show', 'audience.employer.applications.move'], ['company_id' => $id]),
    'audience.employer.pipeline' => ['page' => $page['page'], 'company_id' => $id, 'job_id' => $id],
    'audience.employer.interviews.index' => [...$page, 'company_id' => $id, 'application_id' => $id, 'participant_id' => $id,
        'organizer_id' => $id, 'view_timezone' => $text(80), 'from' => $date, 'to' => $date],
    'audience.employer.interviews.calendar' => ['company_id' => $id, 'application_id' => $id, 'participant_id' => $id,
        'view_timezone' => $text(80), 'month' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}$', 'required' => true]],
    'audience.employer.interviews.history' => [...$page, 'company_id' => $id],
    'audience.employer.interviews.store' => ['company_id' => $id],
    'audience.employer.interviews.update' => ['company_id' => $id],
    'audience.candidate.interviews.index' => [...$page, 'application_id' => $id, 'interview_id' => $id],
    'audience.employer.job-form.drafts.index' => [...$page, 'company_id' => $id, 'new_only' => $flag, 'search' => ['type' => 'string', 'maxLength' => 150]],
    'audience.employer.jobs.index' => [...$boundedPage, 'company_id' => $id,
        'status' => $backed(JobStatus::class),
        'lifecycle' => $backed(JobLifecycle::class),
        'view' => ['type' => 'string', 'enum' => ['management']],
        'search' => $text(150), 'department_id' => $id, 'recruiter_id' => $id,
        'priority' => $backed(JobPriority::class),
        'sort' => $backed(JobManagementSort::class),
        'direction' => $backed(SortDirection::class)],
    'audience.employer.jobs.bulk-actions' => ['company_id' => $id],
    'audience.employer.jobs.recruitment.update' => ['company_id' => $id],
    'audience.employer.candidate-search' => [
        ...$page, ...$place, ...$placeNames, 'company_id' => $id, 'search' => $text(255),
        'search_mode' => $backed(CandidateSearchMode::class), 'headline' => $text(150), 'specialization' => $text(150),
        'compare_ids[]' => ['type' => 'array', 'minItems' => 2, 'maxItems' => 4, 'uniqueItems' => true, 'items' => $id],
        'profession' => $text(100), 'qualification' => $text(100), 'language' => $text(100),
        'education' => $text(150), 'certificate' => $text(150), 'work_format' => $text(150),
        'profession_code' => $text(80), 'specialization_id' => $id, 'experience_level_code' => $text(80), 'education_level_code' => $text(80),
        'language_code' => $text(80), 'work_format_code' => $text(80),
        'experience' => ['type' => 'number', 'minimum' => 0, 'maximum' => 100],
        'experience_max' => ['type' => 'number', 'minimum' => 0, 'maximum' => 100],
        'employment_type_id' => $id,
        'skill_level' => $backed(SkillProficiency::class),
        'language_level' => $backed(LanguageProficiency::class),
        'relocate' => ['type' => 'integer', 'enum' => [0, 1]],
        'has_resume' => ['type' => 'integer', 'enum' => [0, 1], 'description' => 'Наличие резюме с действующим прямым разрешением выбранной компании.'],
        'has_portfolio' => ['type' => 'integer', 'enum' => [0, 1]],
        'updated_since' => $date,
        'skills' => ['type' => 'array', 'maxItems' => 50, 'items' => $id, 'description' => 'Идентификаторы навыков через запятую.'],
        'available_by' => $date, 'salary_max' => [
            'oneOf' => [['type' => 'number', 'minimum' => 0, 'maximum' => 1000000000],
                ['type' => 'string', 'pattern' => '^[0-9]+(?:[.][0-9]{1,4})?$']],
            'description' => 'Точная десятичная сумма в единицах валюты. Число дробных знаков определяется ISO 4217.',
        ],
        'currency' => ['type' => 'string', 'pattern' => '^[A-Za-z]{3}$', 'description' => 'Код валюты ISO 4217. Обязателен вместе с salary_max.'],
        'salary_period' => [...$backed(SalaryPeriod::class), 'default' => 'monthly'],
    ],
    'audience.employer.candidate-lists.index' => [...$page, 'company_id' => $id],
    'audience.employer.candidates.invitation-jobs' => [...$page, 'company_id' => $id],
    'audience.employer.candidates.invite' => ['company_id' => $id],
    'audience.employer.candidate-lists.show' => [...$page, 'company_id' => $id],
    'audience.employer.candidate-lists.store' => ['company_id' => $id],
    'audience.employer.candidate-lists.destroy' => ['company_id' => $id],
    'audience.employer.candidate-lists.members.store' => ['company_id' => $id],
    'audience.employer.candidate-lists.members.destroy' => ['company_id' => $id],
    'audience.employer.reports' => [
        'job_id' => $id, 'from' => $date, 'to' => $date,
        'format' => $backed(ExportFormat::class), 'group' => $backed(RecruitmentReportGroup::class),
        'metrics[]' => ['type' => 'array', 'uniqueItems' => true, 'items' => $backed(RecruitmentMetric::class)],
    ],
    'audience.admin.jobs.index' => [
        ...$boundedPage, ...$placeNames, 'search' => $text(255), 'company' => $id, 'category' => $id,
        'status' => $backed(JobLifecycle::class),
        'moderation_status' => $backed(ModerationStatus::class),
        'sort' => $backed(JobAdminSort::class), 'direction' => $backed(SortDirection::class),
    ],
    'audience.admin.applications.index' => [
        ...$boundedPage, 'company' => $id,
        'status' => $enum(...array_column(SearchAdminApplicationsRequest::STATUSES, 'value')),
    ],
];
