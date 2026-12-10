<?php

return [
    'application_closed' => 'Cette candidature ne peut plus recevoir d’offres.',
    'active_offer' => 'Cette candidature a déjà une offre en cours. Fermez-la avant de créer une autre version.',
    'invalid_state' => 'Cette action est indisponible pour le statut actuel de l’offre.',
    'expired' => 'La date limite de réponse est dépassée.',
    'stale' => 'L’offre a changé. Actualisez ses détails.',
    'stage_conflict' => 'L’offre en cours empêche de changer d’étape. Consultez l’offre et la réponse.',
    'notifications' => [
        'sent' => ['title' => 'Nouvelle offre d’emploi', 'message' => 'Consultez l’offre et la date limite de réponse dans vos candidatures.'],
        'withdrawn' => ['title' => 'Offre d’emploi retirée', 'message' => 'L’entreprise a retiré l’offre. Vous pouvez la consulter dans l’historique de votre candidature.'],
    ],
];
