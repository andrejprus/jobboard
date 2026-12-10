<?php

return [
    'pipeline' => [
        'closing_reason' => 'Selecione um motivo ativo para uma candidatura encerrada ou rejeitada.',
        'first_stage' => 'A primeira etapa deve usar o estado de candidatura «Enviada».',
        'stage_in_use' => 'Retire todas as candidaturas de uma etapa antes de a remover.',
        'unknown_stage' => 'Selecione uma etapa configurada para esta empresa.',
        'assignee' => 'Selecione uma pessoa ativa da equipa de recrutamento com acesso a esta vaga.',
        'transition' => 'Esta etapa não está disponível para o estado atual da candidatura.',
        'terminal' => 'A candidatura está encerrada e não pode mudar de etapa.',
        'withdrawn' => 'Esta candidatura foi retirada.',
    ],
    'interview' => [
        'future_start' => 'Escolha um horário de início no futuro.',
        'invalid_period' => 'A entrevista deve terminar depois de começar.',
        'completion_date' => 'Só é possível marcar como concluídas as entrevistas que já decorreram.',
        'closed' => 'Já não é possível responder ao convite para esta entrevista.',
        'organizer' => 'Selecione um membro ativo da equipa com acesso a esta vaga.',
        'overlap' => 'O candidato ou o organizador já tem uma entrevista marcada para este horário.',
    ],
    'scorecard' => [
        'ratings' => 'Atribua uma classificação a cada critério do modelo.',
        'template_category' => 'Selecione um modelo de avaliação para esta categoria de vagas.',
    ],
    'talent' => [
        'duplicate_list' => 'Já existe uma lista com este nome.',
        'candidate_visibility' => 'O candidato não concedeu à empresa acesso a este perfil.',
    ],
    'team' => [
        'department' => 'Este departamento não está disponível na empresa selecionada.',
        'pending_invitation' => 'Esta conta já tem um convite ativo.',
        'invitation_unavailable' => 'Este convite já não está disponível.',
        'transfer_target' => 'Escolha um administrador ativo com endereço de e-mail verificado.',
        'employer_email' => 'Indique o endereço de correio eletrónico de outra conta de empregador ativa.',
        'duplicate_member' => 'Esta conta já pertence à equipa da empresa.',
        'permissions' => 'Não pode delegar estas permissões.',
        'company_jobs' => 'Atribua apenas vagas desta empresa.',
    ],
    'task' => [
        'application_job' => 'Selecione uma candidatura para a vaga indicada.',
        'unavailable_job' => 'Selecione uma vaga disponível nesta empresa.',
        'assigned_job' => 'Selecione uma vaga que lhe foi atribuída.',
        'assignee' => 'Selecione um membro da equipa autorizado a gerir esta tarefa.',
    ],
];
