<?php

return [
    'hello' => 'Hola, :name:',
    'bye' => 'Saludos,',
    'link' => 'Si el botón no funciona, copia esta dirección en tu navegador:',
    'confirm' => [
        'subject' => 'Confirma tu dirección para :app',
        'text' => 'Has pedido una cuenta en :app. Confirma que esta dirección es tuya.',
        'button' => 'Confirmar dirección',
        'after' => 'El enlace sirve durante :hours hora. Si no lo has pedido tú, no hagas nada. Sin ti no se crea ninguna cuenta.|El enlace sirve durante :hours horas. Si no lo has pedido tú, no hagas nada. Sin ti no se crea ninguna cuenta.',
    ],
    'known' => [
        'subject' => 'Ya tienes una cuenta en :app',
        'text' => 'Alguien ha pedido una cuenta nueva en :app con tu dirección. Ya tienes una, así que no ha cambiado nada.',
        'button' => 'Iniciar sesión',
        'after' => '¿Has olvidado la contraseña? Puedes poner una nueva en la página de inicio de sesión. Si no has sido tú, no hagas nada.',
    ],
    'still' => [
        'subject' => 'Tu solicitud en :app',
        'text' => 'Tu solicitud de cuenta en :app ya está registrada. Un administrador la revisará y recibirás la respuesta por correo.',
    ],
    'yes' => [
        'subject' => 'Tu cuenta en :app está lista',
        'text' => 'Un administrador ha aceptado. Inicia sesión con tu nombre de usuario :name y la contraseña que elegiste.',
        'button' => 'Iniciar sesión',
    ],
    'no' => [
        'subject' => 'Tu solicitud en :app',
        'text' => 'Un administrador ha revisado tu solicitud de cuenta en :app y no la ha aceptado.',
        'why' => 'El motivo: :reason',
    ],
    'tell' => [
        'subject' => 'Alguien espera una cuenta en :app',
        'text' => 'Personas que esperan tu respuesta: :count (:who).',
        'button' => 'Ver las solicitudes',
    ],
    'rights' => 'Todos los derechos reservados.',
];
