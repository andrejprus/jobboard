<?php

return [
    'pipeline' => [
        'closing_reason' => 'Seleziona un motivo attivo per una candidatura chiusa o rifiutata.',
        'first_stage' => 'La prima fase deve usare lo stato «Inviata» per la candidatura.',
        'stage_in_use' => 'Sposta tutte le candidature presenti in una fase prima di rimuoverla.',
        'unknown_stage' => 'Scegli una fase configurata per questa azienda.',
        'assignee' => 'Scegli una persona attiva nel team di selezione con accesso a questa offerta.',
        'transition' => 'Questa fase non è disponibile per lo stato attuale della candidatura.',
        'terminal' => 'La candidatura è chiusa e non può essere spostata.',
        'withdrawn' => 'Questa candidatura è stata ritirata.',
    ],
    'interview' => [
        'future_start' => 'Scegli un orario di inizio futuro.',
        'invalid_period' => 'Il colloquio deve terminare dopo il suo inizio.',
        'completion_date' => 'È possibile contrassegnare come conclusi solo i colloqui già svolti.',
        'closed' => 'Non è più possibile rispondere all’invito per questo colloquio.',
        'organizer' => 'Scegli una persona attiva del team con accesso a questa offerta.',
        'overlap' => 'La persona candidata o quella che organizza l’incontro ha già un colloquio in questo orario.',
    ],
    'scorecard' => [
        'ratings' => 'Assegna una valutazione a ogni criterio del modello.',
        'template_category' => 'Scegli un modello di valutazione per questa categoria di offerte.',
    ],
    'talent' => [
        'duplicate_list' => 'Esiste già un elenco con questo nome.',
        'candidate_visibility' => 'La persona candidata non ha concesso all’azienda l’accesso a questo profilo.',
    ],
    'team' => [
        'department' => 'Il reparto non è disponibile nell’azienda selezionata.',
        'pending_invitation' => 'Per questo account esiste già un invito attivo.',
        'invitation_unavailable' => 'Questo invito non è più disponibile.',
        'transfer_target' => 'Scegli un amministratore attivo con indirizzo email verificato.',
        'employer_email' => 'Usa l’indirizzo e-mail di un altro account aziendale attivo.',
        'duplicate_member' => 'Questo account fa già parte del team aziendale.',
        'permissions' => 'Non puoi delegare queste autorizzazioni.',
        'company_jobs' => 'Assegna solo offerte di questa azienda.',
    ],
    'task' => [
        'application_job' => 'Scegli una candidatura per l’offerta selezionata.',
        'unavailable_job' => 'Scegli un’offerta disponibile in questa azienda.',
        'assigned_job' => 'Scegli un’offerta che ti è stata assegnata.',
        'assignee' => 'Scegli una persona del team autorizzata a gestire questa attività.',
    ],
];
