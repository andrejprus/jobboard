<?php

return [
    'title' => 'Informe de contratación',
    'columns' => [
        'metric' => 'Indicador',
        'value' => 'Valor',
        'group' => 'Grupo',
    ],
    'errors' => [
        'allocate' => 'No se pudo preparar el archivo del informe.',
        'create_spreadsheet' => 'No se pudo crear la hoja de cálculo.',
        'finish_spreadsheet' => 'No se pudo terminar la hoja de cálculo.',
    ],
    'sources' => [
        'invitation' => 'Invitación',
        'unattributed' => 'Origen sin atribuir',
    ],
    'metrics' => [
        'active_jobs' => 'Vacantes activas',
        'jobs' => 'Vacantes',
        'views' => 'Visualizaciones de vacantes',
        'saves' => 'Vacantes guardadas',
        'applications' => 'Candidaturas',
        'new_applications' => 'Nuevas candidaturas',
        'candidates' => 'Candidatos',
        'interviews' => 'Próximas entrevistas',
        'offers' => 'Ofertas emitidas',
        'accepted_offers' => 'Ofertas aceptadas',
        'hires' => 'Contrataciones',
        'rejections' => 'Rechazos',
        'time_to_hire_days' => 'Tiempo hasta la contratación (días)',
        'time_to_fill_days' => 'Tiempo para cubrir la vacante (días)',
        'application_response_rate' => 'Candidaturas con respuesta (%)',
        'response_hours' => 'Tiempo hasta la primera respuesta (horas)',
        'application_conversion_rate' => 'Visualizaciones que generan candidatura (%)',
        'interview_conversion_rate' => 'Candidaturas que llegan a entrevista (%)',
        'offer_acceptance_rate' => 'Ofertas aceptadas (%)',
        'hire_conversion_rate' => 'Candidaturas que terminan en contratación (%)',
    ],
];
