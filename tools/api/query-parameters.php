<?php

use App\Rules\Reports\RecruitmentReportDefinition;

$id = ['type' => 'integer', 'minimum' => 1];
$text = static fn (int $length): array => ['type' => 'string', 'maxLength' => $length];
$enum = static fn (string ...$values): array => ['type' => 'string', 'enum' => $values];
$country = ['type' => 'string', 'pattern' => '^[A-Za-z]{2}$'];
$date = ['type' => 'string', 'format' => 'date'];
$page = ['page' => [...$id, 'maximum' => 1000000, 'default' => 1]];
$boundedPage = [...$page, 'per_page' => [...$id, 'maximum' => 50]];
$place = ['country_code' => $country, 'region_id' => $id, 'city_id' => $id];
$placeNames = ['country' => $text(100), 'city' => $text(100)];
$geo = [
    'q' => $text(120), 'locale' => ['type' => 'string', 'description' => 'Код языка выдачи.'],
    'id' => $id, 'code' => $country, 'kind' => $enum('country', 'region', 'city'),
    'sort' => [...$enum('default', 'name'), 'description' => 'default учитывает порядок в справочнике. name сортирует по нормализованному названию.'],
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
    ...$page, 'pagination' => $enum('cursor'), 'cursor' => $cursor,
    'limit' => [...$feedSize, 'description' => 'Включает курсорную выдачу. Не совмещается с page.'],
];

$jobAmount = ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,8})(?:[.][0-9]{1,4})?$',
    'description' => 'Точная сумма в основных денежных единицах. Требует salary_currency и salary_period.'];
$jobFlags = array_fill_keys(['has_salary', 'verified_company', 'no_experience', 'internship', 'relocation', 'visa_sponsorship', 'only_new'],
    ['type' => 'integer', 'enum' => [0, 1]]);
$jobLists = [
    'skills[]' => ['type' => 'array', 'maxItems' => 20, 'uniqueItems' => true, 'items' => $id],
    'languages[]' => ['type' => 'array', 'maxItems' => 12, 'uniqueItems' => true, 'items' => $text(20)],
    'benefits[]' => ['type' => 'array', 'maxItems' => 20, 'uniqueItems' => true, 'items' => $text(80)],
];
$jobSearch = [
    ...$place, ...$placeNames, 'location' => $text(150), 'search' => $text(255), 'q' => $text(150),
    'category_id' => $id, 'subcategory_id' => $id, 'profession_id' => $id, 'company_id' => $id,
    'type' => [...$id, 'description' => 'Прежний идентификатор типа занятости.'],
    'employment_type' => [...$id, 'description' => 'Идентификатор активного типа занятости.'],
    'work_mode' => $enum('office', 'hybrid', 'remote'),
    'radius_km' => [...$id, 'maximum' => 500, 'description' => 'Радиус от города с координатами, в пределах выбранной страны.'],
    'salary_min' => $jobAmount, 'salary_max' => $jobAmount,
    'salary_currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
    'salary_period' => $enum('hourly', 'daily', 'weekly', 'monthly', 'yearly'),
    'experience_level' => $text(80), 'education_level' => $text(80),
    'published_within' => ['type' => 'integer', 'enum' => [1, 7, 30]],
    'sort' => [...$enum('relevance', 'latest', 'oldest', 'salary_asc', 'salary_desc'),
        'description' => 'Для сортировки по зарплате нужны единые валюта и период оплаты. Скрытые суммы не участвуют.'],
    ...$jobFlags, ...$jobLists,
];

return [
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
    'audience.candidate.notifications.index' => $notificationPage,
    'audience.employer.notifications' => [...$notificationPage, 'company_id' => $id],
    ...array_fill_keys(['audience.employer.team.index', 'audience.employer.team.departments', 'audience.employer.team.invitations.index',
        'audience.employer.team.history', 'audience.employer.team.assignments'], [...$page, 'company_id' => $id]),
    ...array_fill_keys(['audience.employer.team.store', 'audience.employer.team.update', 'audience.employer.team.invitations.revoke',
        'audience.employer.team.ownership'], ['company_id' => $id]),
    'audience.employer.team.eligible' => [...$page, 'company_id' => $id, 'job_id' => $id,
        'ability' => $enum('applications.manage', 'applications.view', 'tasks.manage')],
    'audience.employer.job-form.options' => [...$page, 'company_id' => $id, 'department_id' => $id, 'recruiter_id' => $id],
    'auth.tokens.index' => [...$boundedPage, 'per_page' => [...$id, 'maximum' => 50, 'default' => 25]],
    'audience.public.jobs.index' => [...$page, ...$jobSearch],
    'audience.candidate.jobs.card-states' => [
        'job_ids[]' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 20, 'uniqueItems' => true, 'items' => $id,
            'description' => 'Идентификаторы вакансий текущей страницы. Возвращаются только активные публичные вакансии с состоянием текущего соискателя.'],
    ],
    'audience.candidate.jobs' => [...$page, ...$jobSearch],
    'audience.public.companies.index' => [...$page, 'q' => $text(100), 'id' => $id],
    'audience.public.companies.show' => $page,
    'audience.public.languages.index' => $page,
    'audience.public.references.index' => [...$boundedPage, 'locale' => $text(42), 'parent_id' => $id,
        'ids[]' => ['type' => 'array', 'maxItems' => 20, 'uniqueItems' => true, 'items' => $id],
        'q' => [...$text(100), 'description' => 'Поиск по коду, основному названию и его переводам.']],
    'audience.admin.references.index' => $boundedPage,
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
    'audience.candidate.applications.index' => [...$page, 'job_id' => $id],
    'audience.employer.applications.index' => [...$boundedPage, 'job_id' => $id, 'search' => $text(150)],
    'audience.employer.jobs.index' => [...$boundedPage, 'company_id' => $id,
        'status' => ['type' => 'string', 'enum' => ['active', 'closed']],
        'lifecycle' => ['type' => 'string', 'enum' => ['active', 'draft', 'paused', 'closed', 'archived', 'expired']],
        'view' => ['type' => 'string', 'enum' => ['management']],
        'search' => $text(150), 'department_id' => $id, 'recruiter_id' => $id,
        'priority' => ['type' => 'string', 'enum' => \App\Rules\Jobs\JobFormValidation::PRIORITIES],
        'sort' => ['type' => 'string', 'enum' => ['title', 'published_at', 'expires_at', 'views_count', 'applications_count', 'priority']],
        'direction' => ['type' => 'string', 'enum' => ['asc', 'desc']]],
    'audience.employer.jobs.bulk-actions' => ['company_id' => $id],
    'audience.employer.jobs.recruitment.update' => ['company_id' => $id],
    'audience.employer.candidate-search' => [
        ...$page, ...$place, ...$placeNames, 'company_id' => $id, 'search' => $text(255),
        'search_mode' => $enum('keyword', 'boolean'), 'headline' => $text(150), 'specialization' => $text(150),
        'compare_ids[]' => ['type' => 'array', 'minItems' => 2, 'maxItems' => 4, 'uniqueItems' => true, 'items' => $id],
        'profession' => $text(100), 'qualification' => $text(100), 'language' => $text(100),
        'education' => $text(150), 'certificate' => $text(150), 'work_format' => $text(150),
        'profession_code' => $text(80), 'experience_level_code' => $text(80), 'education_level_code' => $text(80),
        'language_code' => $text(80), 'work_format_code' => $text(80),
        'experience' => ['type' => 'number', 'minimum' => 0, 'maximum' => 100],
        'experience_max' => ['type' => 'number', 'minimum' => 0, 'maximum' => 100],
        'employment_type_id' => $id,
        'skill_level' => $enum('beginner', 'intermediate', 'advanced', 'expert'),
        'language_level' => $enum('A1', 'A2', 'B1', 'B2', 'C1', 'C2', 'native'),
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
        'salary_period' => [...$enum('hourly', 'daily', 'weekly', 'monthly', 'yearly'), 'default' => 'monthly'],
    ],
    'audience.employer.candidate-lists.index' => [...$page, 'company_id' => $id],
    'audience.employer.candidate-lists.show' => [...$page, 'company_id' => $id],
    'audience.employer.candidate-lists.store' => ['company_id' => $id],
    'audience.employer.candidate-lists.destroy' => ['company_id' => $id],
    'audience.employer.candidate-lists.members.store' => ['company_id' => $id],
    'audience.employer.candidate-lists.members.destroy' => ['company_id' => $id],
    'audience.employer.reports' => [
        'job_id' => $id, 'from' => $date, 'to' => $date,
        'format' => $enum('json', 'csv', 'xlsx', 'pdf'), 'group' => $enum('summary', 'month', 'job', 'source'),
        'metrics[]' => ['type' => 'array', 'uniqueItems' => true, 'items' => $enum(...array_keys(RecruitmentReportDefinition::METRICS))],
    ],
    'audience.admin.jobs.index' => [
        ...$boundedPage, ...$placeNames, 'search' => $text(255), 'company' => $id, 'category' => $id,
        'status' => $enum('active', 'closed', 'archived', 'expired', 'draft', 'paused'),
        'moderation_status' => $enum('approved', 'hidden', 'rejected', 'corrections_requested'),
        'sort' => $enum('id', 'title', 'created_at', 'status'), 'direction' => $enum('asc', 'desc'),
    ],
];
