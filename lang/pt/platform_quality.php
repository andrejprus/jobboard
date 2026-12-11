<?php

return [
    'title' => 'Qualidade da plataforma',
    'description' => 'Verifique os dados de sistema instalados e consulte os resultados guardados.',
    'datasets' => 'Conjuntos de dados do sistema',
    'dataset_scope' => 'Os números comparam os registos esperados com os instalados.',
    'observed_at' => 'Última verificação',
    'refresh' => 'Atualizar dados',
    'dataset_count' => '{present} de {expected} registos instalados',
    'open_dataset' => 'Abrir «{dataset}»',
    'version' => 'Versão do conjunto de dados',
    'missing' => 'Registos em falta ({count})',
    'limited' => 'São apresentadas as primeiras {count} chaves em falta.',
    'icons' => 'Registo de ícones',
    'report' => 'Último relatório de qualidade',
    'report_scope' => 'O relatório apresenta verificações distintas da versão do código indicada.',
    'no_report' => 'Não existe um relatório de qualidade guardado.',
    'checked_at' => 'Fim das verificações',
    'revision' => 'Versão do código',
    'environment' => 'Ambiente',
    'worktree_dirty' => 'A verificação incluiu alterações ainda não registadas num commit.',
    'environments' => [
        'local' => 'Verificação local',
        'ci' => 'Integração contínua',
    ],
    'gates' => [
        'passed' => 'Aprovada',
        'failed' => 'Falhou',
        'blocked' => 'Bloqueada',
        'skipped' => 'Ignorada',
        'not_applicable' => 'Não aplicável',
    ],
];
