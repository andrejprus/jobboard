<?php

return [
    'pipeline' => [
        'closing_reason' => 'Wählen Sie einen aktiven Grund für eine geschlossene oder abgelehnte Bewerbung.',
        'first_stage' => 'Für die erste Phase muss der Bewerbungsstatus „Gesendet“ verwendet werden.',
        'stage_in_use' => 'Verschieben Sie vor dem Entfernen einer Phase alle Bewerbenden aus dieser Phase.',
        'unknown_stage' => 'Wählen Sie eine Phase, die für dieses Unternehmen eingerichtet wurde.',
        'assignee' => 'Wählen Sie eine aktive Person aus der Personalabteilung mit Zugriff auf diese Stelle.',
        'transition' => 'Diese Phase ist im aktuellen Bewerbungsstatus nicht verfügbar.',
        'terminal' => 'Die Bewerbung ist abgeschlossen und kann nicht verschoben werden.',
        'withdrawn' => 'Diese Bewerbung wurde zurückgezogen.',
    ],
    'interview' => [
        'future_start' => 'Wählen Sie einen Beginn in der Zukunft.',
        'invalid_period' => 'Das Vorstellungsgespräch muss nach seinem Beginn enden.',
        'completion_date' => 'Nur bereits stattgefundene Gespräche können als abgeschlossen markiert werden.',
        'closed' => 'Auf die Einladung zu diesem Gespräch kann nicht mehr geantwortet werden.',
        'organizer' => 'Wählen Sie ein aktives Teammitglied mit Zugriff auf diese Stelle.',
        'overlap' => 'Die einladende oder die bewerbende Person hat zu dieser Zeit bereits ein Gespräch.',
    ],
    'scorecard' => [
        'ratings' => 'Geben Sie für jedes Kriterium der Vorlage genau eine Bewertung ab.',
        'template_category' => 'Wählen Sie eine Bewertungsvorlage für diese Stellenkategorie.',
    ],
    'talent' => [
        'duplicate_list' => 'Eine Liste mit diesem Namen ist bereits vorhanden.',
        'candidate_visibility' => 'Die bewerbende Person hat dieses Profil für das Unternehmen nicht freigegeben.',
    ],
    'team' => [
        'department' => 'Diese Abteilung ist im ausgewählten Unternehmen nicht verfügbar.',
        'pending_invitation' => 'Für dieses Konto gibt es bereits eine aktive Einladung.',
        'invitation_unavailable' => 'Diese Einladung ist nicht mehr verfügbar.',
        'transfer_target' => 'Wählen Sie einen aktiven Administrator mit bestätigter E-Mail-Adresse.',
        'employer_email' => 'Geben Sie die E-Mail-Adresse eines anderen aktiven Arbeitgeberkontos ein.',
        'duplicate_member' => 'Dieses Konto gehört bereits zum Team des Unternehmens.',
        'permissions' => 'Sie dürfen diese Berechtigungen nicht weitergeben.',
        'company_jobs' => 'Weisen Sie nur Stellen dieses Unternehmens zu.',
    ],
    'task' => [
        'application_job' => 'Wählen Sie eine Bewerbung auf die ausgewählte Stelle.',
        'unavailable_job' => 'Wählen Sie eine verfügbare Stelle in diesem Unternehmen.',
        'assigned_job' => 'Wählen Sie eine Ihnen zugewiesene Stelle.',
        'assignee' => 'Wählen Sie ein Teammitglied mit Berechtigung zur Verwaltung dieser Aufgabe.',
    ],
];
