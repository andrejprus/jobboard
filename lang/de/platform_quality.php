<?php

return [
    'title' => 'Plattformqualität',
    'description' => 'Prüfen Sie die installierten Systemdaten und sehen Sie gespeicherte Prüfergebnisse ein.',
    'datasets' => 'Systemdatensätze',
    'dataset_scope' => 'Die Zahlen vergleichen die erwarteten mit den installierten Einträgen.',
    'observed_at' => 'Letzte Prüfung',
    'refresh' => 'Daten aktualisieren',
    'dataset_count' => '{present} von {expected} Einträgen installiert',
    'open_dataset' => '„{dataset}“ öffnen',
    'version' => 'Version des Datensatzes',
    'missing' => 'Fehlende Einträge ({count})',
    'limited' => 'Die ersten {count} fehlenden Schlüssel werden angezeigt.',
    'icons' => 'Symbolregister',
    'report' => 'Letzter Qualitätsbericht',
    'report_scope' => 'Der Bericht umfasst eigenständige Prüfungen für den angegebenen Code-Stand.',
    'no_report' => 'Kein gespeicherter Qualitätsbericht verfügbar.',
    'checked_at' => 'Prüfungen abgeschlossen',
    'revision' => 'Code-Stand',
    'environment' => 'Umgebung',
    'worktree_dirty' => 'Der Prüflauf enthielt nicht eingecheckte Änderungen.',
    'environments' => [
        'local' => 'Lokale Prüfung',
        'ci' => 'Kontinuierliche Integration',
    ],
    'gates' => [
        'passed' => 'Bestanden',
        'failed' => 'Fehlgeschlagen',
        'blocked' => 'Blockiert',
        'skipped' => 'Übersprungen',
        'not_applicable' => 'Nicht anwendbar',
    ],
];
