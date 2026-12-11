<?php

return [
    'title' => 'Report di selezione',
    'columns' => [
        'metric' => 'Indicatore',
        'value' => 'Valore',
        'group' => 'Gruppo',
    ],
    'errors' => [
        'allocate' => 'Impossibile predisporre il file del report.',
        'create_spreadsheet' => 'Impossibile creare il foglio di calcolo.',
        'finish_spreadsheet' => 'Impossibile completare il foglio di calcolo.',
    ],
    'sources' => [
        'invitation' => 'Invito',
        'unattributed' => 'Fonte non attribuita',
    ],
    'metrics' => [
        'active_jobs' => 'Posizioni aperte',
        'jobs' => 'Posizioni',
        'views' => 'Visualizzazioni delle offerte',
        'saves' => 'Offerte salvate',
        'applications' => 'Candidature',
        'new_applications' => 'Nuove candidature',
        'candidates' => 'Candidati',
        'interviews' => 'Colloqui in programma',
        'offers' => 'Offerte inviate',
        'accepted_offers' => 'Offerte accettate',
        'hires' => 'Assunzioni',
        'rejections' => 'Rifiuti',
        'time_to_hire_days' => 'Tempo fino all’assunzione (giorni)',
        'time_to_fill_days' => 'Tempo per coprire la posizione (giorni)',
        'application_response_rate' => 'Candidature con risposta (%)',
        'response_hours' => 'Tempo fino alla prima risposta (ore)',
        'application_conversion_rate' => 'Visualizzazioni che generano candidature (%)',
        'interview_conversion_rate' => 'Candidature che arrivano al colloquio (%)',
        'offer_acceptance_rate' => 'Offerte accettate (%)',
        'hire_conversion_rate' => 'Candidature che portano all’assunzione (%)',
    ],
];
