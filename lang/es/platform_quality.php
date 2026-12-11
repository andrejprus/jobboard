<?php

return [
    'title' => 'Calidad de la plataforma',
    'description' => 'Comprueba los datos del sistema instalados y consulta los resultados guardados.',
    'datasets' => 'Conjuntos de datos del sistema',
    'dataset_scope' => 'Las cifras comparan los registros esperados con los instalados.',
    'observed_at' => 'Última comprobación',
    'refresh' => 'Actualizar datos',
    'dataset_count' => '{present} de {expected} registros instalados',
    'open_dataset' => 'Abrir «{dataset}»',
    'version' => 'Versión del conjunto',
    'missing' => 'Registros que faltan ({count})',
    'limited' => 'Se muestran las primeras {count} claves que faltan.',
    'icons' => 'Registro de iconos',
    'report' => 'Último informe de calidad',
    'report_scope' => 'El informe recoge comprobaciones independientes de la versión de código indicada.',
    'no_report' => 'No hay ningún informe de calidad guardado.',
    'checked_at' => 'Fin de las comprobaciones',
    'revision' => 'Revisión del código',
    'environment' => 'Entorno',
    'worktree_dirty' => 'La comprobación incluyó cambios sin confirmar.',
    'environments' => [
        'local' => 'Verificación local',
        'ci' => 'Integración continua',
    ],
    'gates' => [
        'passed' => 'Superada',
        'failed' => 'Fallida',
        'blocked' => 'Bloqueada',
        'skipped' => 'Omitida',
        'not_applicable' => 'No aplicable',
    ],
];
