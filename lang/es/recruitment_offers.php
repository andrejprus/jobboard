<?php

return [
    'application_closed' => 'Esta candidatura ya no admite ofertas.',
    'active_offer' => 'Esta candidatura ya tiene una oferta vigente. Ciérrala antes de crear otra versión.',
    'invalid_state' => 'Esta acción no está disponible con el estado actual de la oferta.',
    'expired' => 'El plazo de respuesta ha vencido.',
    'stale' => 'La oferta ha cambiado. Actualiza los detalles.',
    'stage_conflict' => 'La oferta vigente impide cambiar de etapa. Revisa la oferta y la respuesta.',
    'notifications' => [
        'sent' => ['title' => 'Nueva oferta de trabajo', 'message' => 'Revisa la oferta y el plazo de respuesta en tus candidaturas.'],
        'withdrawn' => ['title' => 'Oferta de trabajo retirada', 'message' => 'La empresa ha retirado la oferta. Puedes consultarla en el historial de la candidatura.'],
    ],
];
