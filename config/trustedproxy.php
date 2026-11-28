<?php

return [
    /*
     * IPs (o rangos CIDR) de los proxies/túneles que están delante de la app,
     * separadas por coma. Por defecto solo el propio equipo (cloudflared,
     * ngrok o un nginx en el mismo servidor). No usar '*'.
     */
    'proxies' => env('TRUSTED_PROXIES', '127.0.0.1,::1'),
];
