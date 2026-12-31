<?php

return [

    /*
     | Días de anticipación con que se avisa antes del vencimiento.
     | Configurable con NOTIF_DIAS_AVISO en el .env (default: 3 días).
     | También puede sobreescribirse en cada ejecución: --dias=5
     */
    'dias_aviso' => (int) env('NOTIF_DIAS_AVISO', 3),

    /*
     | Canales de envío activos, separados por coma en NOTIF_CANALES.
     | Valores válidos: email, telegram, whatsapp, push
     | Ejemplos:
     |   NOTIF_CANALES=email
     |   NOTIF_CANALES=email,telegram
     |   NOTIF_CANALES=email,telegram,whatsapp
     |   NOTIF_CANALES=email,telegram,push
     */
    'canales' => array_values(array_filter(
        array_map('trim', explode(',', (string) env('NOTIF_CANALES', 'email')))
    )),

];
