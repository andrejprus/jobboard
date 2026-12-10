<?php

return [
    'pipeline' => [
        'closing_reason' => 'Selecciona un motivo activo para una candidatura cerrada o rechazada.',
        'first_stage' => 'La primera etapa debe usar el estado de candidatura «Enviada».',
        'stage_in_use' => 'Antes de eliminar una etapa, traslada a todas las personas candidatas que estén en ella.',
        'unknown_stage' => 'Selecciona una etapa configurada para esta empresa.',
        'assignee' => 'Selecciona a una persona activa del equipo de selección con acceso a esta oferta.',
        'transition' => 'Esta etapa no está disponible para el estado actual de la candidatura.',
        'terminal' => 'La candidatura está cerrada y no puede cambiar de etapa.',
        'withdrawn' => 'Esta candidatura se ha retirado.',
    ],
    'interview' => [
        'future_start' => 'Elige una hora de inicio futura.',
        'invalid_period' => 'La entrevista debe terminar después de que comience.',
        'completion_date' => 'Solo se pueden marcar como finalizadas las entrevistas que ya se han celebrado.',
        'closed' => 'Ya no puedes responder a la invitación para esta entrevista.',
        'organizer' => 'Selecciona a una persona activa del equipo con acceso a esta oferta.',
        'overlap' => 'La persona candidata o la organizadora ya tiene una entrevista a esa hora.',
    ],
    'scorecard' => [
        'ratings' => 'Asigna una puntuación a cada criterio de la plantilla.',
        'template_category' => 'Selecciona una plantilla de evaluación para esta categoría de ofertas.',
    ],
    'talent' => [
        'duplicate_list' => 'Ya existe una lista con ese nombre.',
        'candidate_visibility' => 'La persona candidata no ha dado acceso a este perfil a la empresa.',
    ],
    'team' => [
        'department' => 'El departamento no está disponible en la empresa seleccionada.',
        'pending_invitation' => 'Esta cuenta ya tiene una invitación activa.',
        'invitation_unavailable' => 'Esta invitación ya no está disponible.',
        'transfer_target' => 'Elige a un administrador activo con correo verificado.',
        'employer_email' => 'Usa la dirección de correo electrónico de otra cuenta de empresa activa.',
        'duplicate_member' => 'Esta cuenta ya pertenece al equipo de la empresa.',
        'permissions' => 'No puedes delegar estos permisos.',
        'company_jobs' => 'Asigna solo ofertas de esta empresa.',
    ],
    'task' => [
        'application_job' => 'Selecciona una candidatura para la oferta indicada.',
        'unavailable_job' => 'Selecciona una oferta disponible en esta empresa.',
        'assigned_job' => 'Selecciona una oferta que tengas asignada.',
        'assignee' => 'Selecciona a una persona del equipo que pueda gestionar esta tarea.',
    ],
];
