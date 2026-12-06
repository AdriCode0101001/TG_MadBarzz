<?php

return [
    /*
     * Minutos que deben transcurrir entre dos marcaciones del mismo cliente
     * en la misma sede para que la segunda se registre (evita duplicados).
     */
    'ventana_duplicado_minutos' => env('BIOMETRIA_VENTANA_DUPLICADO', 5),

    /*
     * Días de vigencia de un token de agente al crearlo, renovarlo o regenerarlo.
     * Vencido el plazo, la API del agente responde 401 hasta que se renueve.
     */
    'token_vigencia_dias' => (int) env('BIOMETRIA_TOKEN_VIGENCIA_DIAS', 90),

    /*
     * Minutos que dura la autorización que abre el personal para grabar o
     * reemplazar huellas de UN cliente.
     */
    'ventana_enrolamiento_minutos' => (int) env('BIOMETRIA_VENTANA_ENROLAMIENTO', 15),

    /*
     * Descargas completas de huellas permitidas por token y por día. Lo normal es
     * la sincronización incremental; la completa es para instalar o reparar.
     */
    'descargas_completas_por_dia' => (int) env('BIOMETRIA_DESCARGAS_COMPLETAS_DIA', 3),
];
