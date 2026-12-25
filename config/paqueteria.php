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
    | "simulado" registra los mensajes pero no le manda nada a nadie. El canal
    | real se agrega cuando se conecte la cuenta de WhatsApp Business.
    |
    */

    'whatsapp' => [
        'canal' => env('WHATSAPP_CANAL', 'simulado'),
    ],

];
