<?php

return [
    'title' => 'Jakość platformy',
    'description' => 'Sprawdź zainstalowane dane systemowe i przejrzyj zapisane wyniki kontroli.',
    'datasets' => 'Zbiory danych systemowych',
    'dataset_scope' => 'Liczby pokazują porównanie oczekiwanych i zainstalowanych wpisów.',
    'observed_at' => 'Ostatnia kontrola',
    'refresh' => 'Odśwież dane',
    'dataset_count' => 'Zainstalowano {present} z {expected} wpisów',
    'open_dataset' => 'Otwórz „{dataset}”',
    'version' => 'Wersja zbioru danych',
    'missing' => 'Brakujące wpisy ({count})',
    'limited' => 'Wyświetlono pierwsze brakujące klucze ({count}).',
    'icons' => 'Rejestr ikon',
    'report' => 'Najnowszy raport jakości',
    'report_scope' => 'Raport zawiera wyniki oddzielnej kontroli wskazanej wersji kodu.',
    'no_report' => 'Brak zapisanego raportu jakości.',
    'checked_at' => 'Zakończenie kontroli',
    'revision' => 'Wersja kodu',
    'environment' => 'Środowisko',
    'worktree_dirty' => 'Kontrola obejmowała zmiany niezapisane w zatwierdzeniu.',
    'environments' => [
        'local' => 'Weryfikacja lokalna',
        'ci' => 'Ciągła integracja',
    ],
    'gates' => [
        'passed' => 'Zaliczona',
        'failed' => 'Niezaliczona',
        'blocked' => 'Zablokowana',
        'skipped' => 'Pominięta',
        'not_applicable' => 'Nie dotyczy',
    ],
];
