<?php

return [
    'title' => 'Relatório de recrutamento',
    'columns' => [
        'metric' => 'Indicador',
        'value' => 'Valor',
        'group' => 'Grupo',
    ],
    'errors' => [
        'allocate' => 'Não foi possível preparar o ficheiro do relatório.',
        'create_spreadsheet' => 'Não foi possível criar a folha de cálculo.',
        'finish_spreadsheet' => 'Não foi possível concluir a folha de cálculo.',
    ],
    'sources' => [
        'invitation' => 'Convite',
        'unattributed' => 'Origem não atribuída',
    ],
    'metrics' => [
        'active_jobs' => 'Vagas ativas',
        'jobs' => 'Vagas',
        'views' => 'Visualizações de vagas',
        'saves' => 'Vagas guardadas',
        'applications' => 'Candidaturas',
        'new_applications' => 'Novas candidaturas',
        'candidates' => 'Candidatos',
        'interviews' => 'Próximas entrevistas',
        'offers' => 'Ofertas emitidas',
        'accepted_offers' => 'Ofertas aceites',
        'hires' => 'Contratações',
        'rejections' => 'Rejeições',
        'time_to_hire_days' => 'Tempo até à contratação (dias)',
        'time_to_fill_days' => 'Tempo para preencher a vaga (dias)',
        'application_response_rate' => 'Candidaturas com resposta (%)',
        'response_hours' => 'Tempo até à primeira resposta (horas)',
        'application_conversion_rate' => 'Visualizações convertidas em candidaturas (%)',
        'interview_conversion_rate' => 'Candidaturas que resultam em entrevista (%)',
        'offer_acceptance_rate' => 'Ofertas aceites (%)',
        'hire_conversion_rate' => 'Candidaturas que resultam em contratação (%)',
    ],
];
