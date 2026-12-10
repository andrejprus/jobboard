<?php

return [
    'pipeline' => [
        'closing_reason' => 'Wybierz aktywny powód dla zamkniętego lub odrzuconego zgłoszenia.',
        'first_stage' => 'Na pierwszym etapie zgłoszenie musi mieć status „Wysłane”.',
        'stage_in_use' => 'Przed usunięciem etapu przenieś z niego wszystkich kandydatów.',
        'unknown_stage' => 'Wybierz etap skonfigurowany dla tej firmy.',
        'assignee' => 'Wybierz aktywnego rekrutera uprawnionego do pracy nad tą ofertą.',
        'transition' => 'Ten etap jest niedostępny dla aktualnego statusu zgłoszenia.',
        'terminal' => 'Zgłoszenie jest zamknięte i nie można go przenieść.',
        'withdrawn' => 'To zgłoszenie zostało wycofane.',
    ],
    'interview' => [
        'future_start' => 'Wybierz godzinę rozpoczęcia w przyszłości.',
        'invalid_period' => 'Rozmowa kwalifikacyjna musi zakończyć się po rozpoczęciu.',
        'completion_date' => 'Tylko rozmowy, które już się odbyły, można oznaczyć jako zakończone.',
        'closed' => 'Na zaproszenie na tę rozmowę nie można już odpowiedzieć.',
        'organizer' => 'Wybierz aktywnego członka zespołu uprawnionego do pracy nad tą ofertą.',
        'overlap' => 'Kandydat lub organizator ma już rozmowę w tym terminie.',
    ],
    'scorecard' => [
        'ratings' => 'Podaj po jednej ocenie dla każdego kryterium w szablonie.',
        'template_category' => 'Wybierz szablon oceny dla tej kategorii ofert.',
    ],
    'talent' => [
        'duplicate_list' => 'Lista o tej nazwie już istnieje.',
        'candidate_visibility' => 'Kandydat nie udostępnił tego profilu firmie.',
    ],
    'team' => [
        'department' => 'Ten dział jest niedostępny w wybranej firmie.',
        'pending_invitation' => 'To konto ma już aktywne zaproszenie.',
        'invitation_unavailable' => 'To zaproszenie jest już niedostępne.',
        'transfer_target' => 'Wybierz aktywnego administratora ze zweryfikowanym adresem e-mail.',
        'employer_email' => 'Podaj adres e-mail innego aktywnego konta pracodawcy.',
        'duplicate_member' => 'To konto już należy do zespołu firmy.',
        'permissions' => 'Nie masz prawa przekazać tych uprawnień.',
        'company_jobs' => 'Przypisuj wyłącznie oferty tej firmy.',
    ],
    'task' => [
        'application_job' => 'Wybierz zgłoszenie dotyczące wskazanej oferty.',
        'unavailable_job' => 'Wybierz ofertę dostępną w tej firmie.',
        'assigned_job' => 'Wybierz ofertę, do której masz przypisanie.',
        'assignee' => 'Wybierz członka zespołu uprawnionego do zarządzania tym zadaniem.',
    ],
];
