<?php

return [
    'search' => [
        'jobs' => 'Nuevas ofertas para tu búsqueda guardada',
        'candidates' => 'Nuevos perfiles de candidatos para tu búsqueda guardada',
        'body' => 'Consulta los últimos resultados en tu cuenta. Solo verás los que siguen disponibles.',
        'action' => 'Ver resultados',
        'settings' => 'Cambiar o desactivar las alertas por correo',
    ],
    'contact' => ['title' => 'Nueva consulta', 'message' => 'Mensaje'],
    'application' => [
        'subject' => 'Nueva candidatura para el puesto de :position',
        'title' => 'Se ha recibido una nueva candidatura',
        'greeting' => 'Hola, :name:',
        'position' => 'Has recibido una nueva candidatura para el puesto de :position.',
        'details' => 'Datos del candidato:',
        'name' => 'Nombre:',
        'email' => 'Correo electrónico:',
        'cover_letter' => 'Carta de presentación:',
        'no_cover_letter' => 'No se ha adjuntado carta de presentación.',
        'open_in_dashboard' => 'Puedes consultar la candidatura completa y el currículum en tu panel.',
        'action' => 'Ver candidatura',
        'sign_off' => 'Gracias,',
    ],
    'account' => [
        'greeting' => '¡Hola!',
        'sign_off' => 'Saludos,',
        'link_help' => 'Si el botón «:action» no funciona, copia y pega el siguiente enlace en tu navegador:',
    ],
    'verify_email' => [
        'expiry' => 'El enlace caduca el :time.',
        'subject' => 'Confirma tu correo electrónico',
        'instructions' => 'Pulsa el botón de abajo para confirmar tu dirección de correo electrónico.',
        'action' => 'Confirmar correo electrónico',
        'unrequested' => 'Si no has creado una cuenta, no tienes que hacer nada.',
    ],
    'reset_password' => [
        'subject' => 'Restablece tu contraseña',
        'instructions' => 'Hemos recibido una solicitud de restablecimiento de la contraseña de tu cuenta.',
        'action' => 'Restablecer contraseña',
        'expiry' => 'Este enlace de restablecimiento caduca en :count minuto.|Este enlace de restablecimiento caduca en :count minutos.',
        'unrequested' => 'Si no has solicitado restablecer la contraseña, no tienes que hacer nada.',
    ],
];
