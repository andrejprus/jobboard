<?php

return [
    'pipeline' => [
        'closing_reason' => 'Sélectionnez un motif actif pour une candidature clôturée ou rejetée.',
        'first_stage' => 'La première étape doit utiliser le statut de candidature « Envoyée ».',
        'stage_in_use' => 'Déplacez toutes les candidatures en cours avant de supprimer une étape.',
        'unknown_stage' => 'Choisissez une étape configurée pour cette entreprise.',
        'assignee' => 'Choisissez une personne active dans le recrutement qui a accès à cette offre.',
        'transition' => 'Cette étape est indisponible pour le statut actuel de la candidature.',
        'terminal' => 'Cette candidature est clôturée et ne peut pas être déplacée.',
        'withdrawn' => 'Cette candidature a été retirée.',
    ],
    'interview' => [
        'future_start' => 'Choisissez une heure de début située dans l’avenir.',
        'invalid_period' => 'L’entretien doit se terminer après son début.',
        'completion_date' => 'Seuls les entretiens déjà passés peuvent être marqués comme terminés.',
        'closed' => 'Il n’est plus possible de répondre à cette invitation.',
        'organizer' => 'Choisissez un membre actif de l’équipe qui a accès à cette offre.',
        'overlap' => 'Un entretien est déjà prévu à cette heure pour la personne candidate ou pour celle qui organise l’entretien.',
    ],
    'scorecard' => [
        'ratings' => 'Attribuez une note à chaque critère du modèle.',
        'template_category' => 'Choisissez un modèle d’évaluation pour cette catégorie d’offres.',
    ],
    'talent' => [
        'duplicate_list' => 'Une liste porte déjà ce nom.',
        'candidate_visibility' => 'La personne candidate n’a pas donné à l’entreprise l’accès à ce profil.',
    ],
    'team' => [
        'department' => 'Ce service n’est pas disponible dans l’entreprise sélectionnée.',
        'pending_invitation' => 'Ce compte dispose déjà d’une invitation active.',
        'invitation_unavailable' => 'Cette invitation n’est plus disponible.',
        'transfer_target' => 'Choisissez un administrateur actif dont l’adresse e-mail est vérifiée.',
        'employer_email' => 'Utilisez l’adresse e-mail d’un autre compte employeur actif.',
        'duplicate_member' => 'Ce compte fait déjà partie de l’équipe de l’entreprise.',
        'permissions' => 'Vous ne pouvez pas déléguer ces autorisations.',
        'company_jobs' => 'Attribuez uniquement des offres de cette entreprise.',
    ],
    'task' => [
        'application_job' => 'Choisissez une candidature pour l’offre sélectionnée.',
        'unavailable_job' => 'Choisissez une offre disponible dans cette entreprise.',
        'assigned_job' => 'Choisissez une offre qui vous a été attribuée.',
        'assignee' => 'Choisissez un membre de l’équipe autorisé à gérer cette tâche.',
    ],
];
