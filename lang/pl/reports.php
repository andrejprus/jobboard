<?php

return [
    'title' => 'Raport rekrutacyjny',
    'columns' => [
        'metric' => 'Wskaźnik',
        'value' => 'Wartość',
        'group' => 'Grupa',
    ],
    'errors' => [
        'allocate' => 'Nie udało się przygotować pliku raportu.',
        'create_spreadsheet' => 'Nie udało się utworzyć arkusza kalkulacyjnego.',
        'finish_spreadsheet' => 'Nie udało się ukończyć zapisywania arkusza.',
    ],
    'sources' => [
        'invitation' => 'Zaproszenie',
        'unattributed' => 'Nieustalone źródło',
    ],
    'metrics' => [
        'active_jobs' => 'Aktywne oferty pracy',
        'jobs' => 'Oferty pracy',
        'views' => 'Wyświetlenia ofert',
        'saves' => 'Zapisane oferty',
        'applications' => 'Aplikacje',
        'new_applications' => 'Nowe aplikacje',
        'candidates' => 'Kandydaci',
        'interviews' => 'Nadchodzące rozmowy',
        'offers' => 'Złożone oferty zatrudnienia',
        'accepted_offers' => 'Przyjęte oferty zatrudnienia',
        'hires' => 'Zatrudnieni kandydaci',
        'rejections' => 'Odrzucone aplikacje',
        'time_to_hire_days' => 'Czas do zatrudnienia (dni)',
        'time_to_fill_days' => 'Czas do obsadzenia stanowiska (dni)',
        'application_response_rate' => 'Zgłoszenia z odpowiedzią (%)',
        'response_hours' => 'Czas do pierwszej odpowiedzi (godz.)',
        'application_conversion_rate' => 'Wyświetlenia zakończone aplikacją (%)',
        'interview_conversion_rate' => 'Aplikacje zakończone rozmową (%)',
        'offer_acceptance_rate' => 'Przyjęte oferty zatrudnienia (%)',
        'hire_conversion_rate' => 'Aplikacje zakończone zatrudnieniem (%)',
    ],
];
