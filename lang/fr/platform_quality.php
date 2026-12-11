<?php

return [
    'title' => 'Qualité de la plateforme',
    'description' => 'Vérifiez les données système installées et consultez les résultats enregistrés.',
    'datasets' => 'Jeux de données système',
    'dataset_scope' => 'Les nombres comparent les entrées attendues aux entrées installées.',
    'observed_at' => 'Dernière vérification',
    'refresh' => 'Actualiser les données',
    'dataset_count' => '{present} entrées installées sur {expected}',
    'open_dataset' => 'Ouvrir « {dataset} »',
    'version' => 'Version du jeu de données',
    'missing' => 'Entrées manquantes ({count})',
    'limited' => 'Les {count} premières clés manquantes sont affichées.',
    'icons' => 'Registre des icônes',
    'report' => 'Dernier rapport de qualité',
    'report_scope' => 'Le rapport présente des vérifications distinctes effectuées sur la version de code indiquée.',
    'no_report' => 'Aucun rapport de qualité enregistré.',
    'checked_at' => 'Fin des vérifications',
    'revision' => 'Version du code',
    'environment' => 'Environnement',
    'worktree_dirty' => 'Les vérifications incluaient des modifications non validées.',
    'environments' => [
        'local' => 'Vérification locale',
        'ci' => 'Intégration continue',
    ],
    'gates' => [
        'passed' => 'Réussie',
        'failed' => 'Échouée',
        'blocked' => 'Bloquée',
        'skipped' => 'Ignorée',
        'not_applicable' => 'Non applicable',
    ],
];
