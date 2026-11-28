<?php

return [
    // Correo que recibe un aviso cuando una cuenta queda bloqueada por
    // intentos fallidos. Vacío = solo queda en storage/logs/seguridad-*.log.
    'alert_email' => env('SECURITY_ALERT_EMAIL'),
];
