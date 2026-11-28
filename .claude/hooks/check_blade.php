<?php
/**
 * Hook PostToolUse (Edit|Write): compila la vista Blade editada y valida el PHP
 * resultante. `php -l` sobre el .blade.php y `artisan view:cache` NO detectan
 * errores como un @else suelto: solo aparecen al ejecutar la vista. Aca se
 * compila con el compilador real de Blade y se parsea el PHP generado.
 *
 * Entrada: JSON del hook por stdin. Salida: exit 0 si todo OK o si no aplica;
 * exit 2 + mensaje por stderr si la vista no compila (Claude lo recibe).
 */

$input = json_decode(stream_get_contents(STDIN), true);
$file = $input['tool_response']['filePath'] ?? $input['tool_input']['file_path'] ?? '';
$file = str_replace('\\', '/', (string) $file);

if (!preg_match('#/resources/views/.+\.blade\.php$#', $file) || !is_file($file)) {
    exit(0);
}

$root = dirname(__DIR__, 2);

try {
    require $root . '/vendor/autoload.php';
    $app = require $root . '/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

    $compiled = app('blade.compiler')->compileString(file_get_contents($file));
    token_get_all($compiled, TOKEN_PARSE); // lanza ParseError si el PHP compilado es invalido
} catch (ParseError $e) {
    fwrite(STDERR, "BLADE ROTO en " . basename($file) . ": " . $e->getMessage()
        . " (linea " . $e->getLine() . " del PHP compilado). Revisa @if/@else/@foreach sin cerrar o bloques mal cortados.\n");
    exit(2);
} catch (Throwable $e) {
    // Error del propio hook (no de la vista): no bloquear, solo avisar.
    fwrite(STDERR, "check_blade: no se pudo validar (" . $e->getMessage() . ")\n");
    exit(0);
}

exit(0);
