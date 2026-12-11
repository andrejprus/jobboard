<?php

return [
    'title' => 'Звіт про підбір персоналу',
    'columns' => [
        'metric' => 'Показник',
        'value' => 'Значення',
        'group' => 'Група',
    ],
    'errors' => [
        'allocate' => 'Не вдалося підготувати файл звіту.',
        'create_spreadsheet' => 'Не вдалося створити таблицю.',
        'finish_spreadsheet' => 'Не вдалося завершити формування таблиці.',
    ],
    'sources' => [
        'invitation' => 'Запрошення',
        'unattributed' => 'Джерело не визначено',
    ],
    'metrics' => [
        'active_jobs' => 'Активні вакансії',
        'jobs' => 'Вакансії',
        'views' => 'Перегляди вакансій',
        'saves' => 'Збережені вакансії',
        'applications' => 'Відгуки',
        'new_applications' => 'Нові відгуки',
        'candidates' => 'Кандидати',
        'interviews' => 'Майбутні співбесіди',
        'offers' => 'Надані пропозиції роботи',
        'accepted_offers' => 'Прийняті пропозиції роботи',
        'hires' => 'Працевлаштування',
        'rejections' => 'Відмови',
        'time_to_hire_days' => 'Час до найму (дні)',
        'time_to_fill_days' => 'Час до закриття вакансії (дні)',
        'application_response_rate' => 'Відгуки з відповіддю (%)',
        'response_hours' => 'Час до першої відповіді (год.)',
        'application_conversion_rate' => 'Частка переглядів із відгуком (%)',
        'interview_conversion_rate' => 'Частка відгуків зі співбесідою (%)',
        'offer_acceptance_rate' => 'Частка прийнятих пропозицій (%)',
        'hire_conversion_rate' => 'Частка відгуків із працевлаштуванням (%)',
    ],
];
