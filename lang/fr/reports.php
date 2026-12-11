<?php

return [
    'title' => 'Rapport de recrutement',
    'columns' => [
        'metric' => 'Indicateur',
        'value' => 'Valeur',
        'group' => 'Groupe',
    ],
    'errors' => [
        'allocate' => 'Impossible de préparer le fichier du rapport.',
        'create_spreadsheet' => 'Impossible de créer la feuille de calcul.',
        'finish_spreadsheet' => 'Impossible de finaliser la feuille de calcul.',
    ],
    'sources' => [
        'invitation' => 'Invitation',
        'unattributed' => 'Source non attribuée',
    ],
    'metrics' => [
        'active_jobs' => 'Postes ouverts',
        'jobs' => 'Postes',
        'views' => 'Vues des offres',
        'saves' => 'Offres enregistrées',
        'applications' => 'Candidatures',
        'new_applications' => 'Nouvelles candidatures',
        'candidates' => 'Candidats',
        'interviews' => 'Entretiens à venir',
        'offers' => 'Offres émises',
        'accepted_offers' => 'Offres acceptées',
        'hires' => 'Embauches',
        'rejections' => 'Refus',
        'time_to_hire_days' => 'Délai avant embauche (jours)',
        'time_to_fill_days' => 'Délai pour pourvoir le poste (jours)',
        'application_response_rate' => 'Candidatures avec une réponse (%)',
        'response_hours' => 'Délai de première réponse (heures)',
        'application_conversion_rate' => 'Vues donnant lieu à une candidature (%)',
        'interview_conversion_rate' => 'Candidatures débouchant sur un entretien (%)',
        'offer_acceptance_rate' => 'Offres acceptées (%)',
        'hire_conversion_rate' => 'Candidatures débouchant sur une embauche (%)',
    ],
];
