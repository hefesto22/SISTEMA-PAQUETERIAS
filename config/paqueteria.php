<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Vencimiento de paquetes
    |--------------------------------------------------------------------------
    |
    | Días base que tiene un cliente para pagar un paquete antes de que se
    | considere vencido. A esto se suman los días de gracia de cada paquete.
    |
    */

    'dias_base_vencimiento' => (int) env('PAQUETERIA_DIAS_BASE_VENCIMIENTO', 7),

    /*
    |--------------------------------------------------------------------------
    | Código visible del paquete
    |--------------------------------------------------------------------------
    |
    | Formato del número que se le comunica al cliente: PKG-015093.
    |
    */

    'prefijo_codigo' => env('PAQUETERIA_PREFIJO_CODIGO', 'PKG-'),

    'digitos_codigo' => 6,

    /*
    |--------------------------------------------------------------------------
    | WhatsApp
    |--------------------------------------------------------------------------
    |
    | "simulado" registra los mensajes pero no le manda nada a nadie; "meta" y
    | "kapso" los mandan de verdad con la API oficial de WhatsApp: el primero
    | directo y el segundo a través de Kapso, que usa el mismo formato.
    |
    | solo_a es una lista de teléfonos separados por coma: si tiene algo, no se
    | le manda a nadie más. Fuera de producción es obligatoria.
    |
    */

    'whatsapp' => [
        'canal' => env('WHATSAPP_CANAL', 'simulado'),

        'solo_a' => (string) env('WHATSAPP_SOLO_A', ''),

        'meta' => [
            'token'     => (string) env('WHATSAPP_META_TOKEN', ''),
            'numero_id' => (string) env('WHATSAPP_META_NUMERO_ID', ''),
            'cuenta_id' => (string) env('WHATSAPP_META_CUENTA_ID', ''),
            // Con estos dos se comprueba que un aviso de verdad viene de Meta
            'app_secret'   => (string) env('WHATSAPP_META_APP_SECRET', ''),
            'verificacion' => (string) env('WHATSAPP_META_VERIFICACION', ''),
            'version'      => env('WHATSAPP_META_VERSION', 'v25.0'),
            'idioma'       => env('WHATSAPP_META_IDIOMA', 'es'),
        ],

        'kapso' => [
            'token'     => (string) env('WHATSAPP_KAPSO_TOKEN', ''),
            'numero_id' => (string) env('WHATSAPP_KAPSO_NUMERO_ID', ''),
            'cuenta_id' => (string) env('WHATSAPP_KAPSO_CUENTA_ID', ''),
            // Con este se comprueba que un aviso de verdad viene de Kapso
            'app_secret' => (string) env('WHATSAPP_KAPSO_SECRETO', ''),
            'version'    => env('WHATSAPP_KAPSO_VERSION', 'v24.0'),
            'idioma'     => env('WHATSAPP_META_IDIOMA', 'es'),
            // Número de prueba de Kapso (sandbox): solo admite texto, no plantillas
            'pruebas' => (bool) env('WHATSAPP_KAPSO_PRUEBAS', false),
        ],
    ],

];
