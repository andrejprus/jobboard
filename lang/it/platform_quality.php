<?php

return [
    'title' => 'Qualità della piattaforma',
    'description' => 'Controlla i dati di sistema installati e consulta i risultati salvati.',
    'datasets' => 'Set di dati di sistema',
    'dataset_scope' => 'I numeri confrontano le voci previste con quelle installate.',
    'observed_at' => 'Ultima verifica',
    'refresh' => 'Aggiorna dati',
    'dataset_count' => '{present} di {expected} voci installate',
    'open_dataset' => 'Apri «{dataset}»',
    'version' => 'Versione del set di dati',
    'missing' => 'Voci mancanti ({count})',
    'limited' => 'Sono mostrate le prime {count} chiavi mancanti.',
    'icons' => 'Registro delle icone',
    'report' => 'Ultimo rapporto sulla qualità',
    'report_scope' => 'Il rapporto raccoglie verifiche distinte per la versione di codice indicata.',
    'no_report' => 'Nessun rapporto sulla qualità salvato.',
    'checked_at' => 'Fine delle verifiche',
    'revision' => 'Versione del codice',
    'environment' => 'Ambiente',
    'worktree_dirty' => 'La verifica includeva modifiche non registrate in un commit.',
    'environments' => [
        'local' => 'Verifica locale',
        'ci' => 'Integrazione continua',
    ],
    'gates' => [
        'passed' => 'Superata',
        'failed' => 'Non superata',
        'blocked' => 'Bloccata',
        'skipped' => 'Saltata',
        'not_applicable' => 'Non applicabile',
    ],
];
