<?php

return [
    'title' => 'Отчёт о подборе персонала',
    'columns' => [
        'metric' => 'Показатель',
        'value' => 'Значение',
        'group' => 'Группа',
    ],
    'errors' => [
        'allocate' => 'Не удалось подготовить файл отчёта.',
        'create_spreadsheet' => 'Не удалось создать таблицу.',
        'finish_spreadsheet' => 'Не удалось завершить формирование таблицы.',
    ],
    'sources' => [
        'invitation' => 'Приглашение',
        'unattributed' => 'Источник не определён',
    ],
    'metrics' => [
        'active_jobs' => 'Активные вакансии',
        'jobs' => 'Вакансии',
        'views' => 'Просмотры вакансий',
        'saves' => 'Сохранённые вакансии',
        'applications' => 'Отклики',
        'new_applications' => 'Новые отклики',
        'candidates' => 'Кандидаты',
        'interviews' => 'Предстоящие собеседования',
        'offers' => 'Отправленные предложения',
        'accepted_offers' => 'Принятые предложения',
        'hires' => 'Трудоустройства',
        'rejections' => 'Отказы',
        'time_to_hire_days' => 'Время до найма (дн.)',
        'time_to_fill_days' => 'Время закрытия вакансии (дн.)',
        'application_response_rate' => 'Отклики с ответом (%)',
        'response_hours' => 'Время до первого ответа (ч)',
        'application_conversion_rate' => 'Доля просмотров с откликом (%)',
        'interview_conversion_rate' => 'Доля откликов с собеседованием (%)',
        'offer_acceptance_rate' => 'Доля принятых предложений (%)',
        'hire_conversion_rate' => 'Доля откликов с наймом (%)',
    ],
];
