# MadBarzz — notas para Claude Code

Laravel 12 + Filament 3 + MySQL (XAMPP, Windows). Gimnasio de calistenia (Trabajo de Grado).
Visión general, stack, roles y despliegue: ver `README.md`, `DESPLIEGUE.md`, `SEGURIDAD.md`.
Este archivo solo recoge lo que **no** es obvio y suele causar errores.

## Entorno local (Windows)

- **Usar siempre el PHP de XAMPP: `C:/xampp/php/php.exe`.** El `php` que ve PowerShell es otro
  (8.5) y falla con `Unable to start curl module`. Desde Git Bash, `php` ya apunta al de XAMPP.
  Lo mismo para composer: `C:/xampp/php/php.exe C:/ProgramData/ComposerSetup/bin/composer.phar ...`.
- **MySQL corre en el puerto 3307** (ver `DB_PORT` en `.env`; el `.env.example` dice 3306). La BD
  la levanta el usuario desde XAMPP; no iniciarla ni tocarla.
- **Servidor de desarrollo:** `php artisan serve` (no Apache de XAMPP), en `http://127.0.0.1:8000`.
  Ese equipo va justo de memoria: el sistema ya mató el servidor en segundo plano varias veces.
  No relanzarlo por iniciativa propia; esperar a que el usuario lo pida.
- `php artisan tinker` de forma no interactiva: usar `--execute="..."` (pasarle un archivo como
  argumento se queda colgado).

## Vistas Blade: `php -l` y `view:cache` NO bastan

Un `@else` suelto o un bloque mal cortado compila "bien" y solo revienta al abrir la página
(`ParseError`). Hay un hook `PostToolUse` (`.claude/settings.json` →
`.claude/hooks/check_blade.php`) que compila cada `*.blade.php` editado y valida el PHP resultante.
Si el hook devuelve "BLADE ROTO", corregirlo antes de seguir. Al editar un bloque grande con
scripts, no cortar por el primer `@enderror`/`@endif` que aparezca: pueden estar anidados.

## Datos y modelos

- **Casi todo usa SoftDeletes** (Cliente, Entrenador, Recepcionista, Persona, Membresía,
  Promoción...). Para borrar de verdad: `forceDelete()` y `->withTrashed()` para encontrarlos.
- **Scope global por sede** (`App\Models\Concerns\BelongsToSede` + `Scopes/SedeScope`): en tinker o
  scripts sin sesión usar `withoutGlobalScopes()` si algo "no aparece".
- Claves primarias no estándar: `id_cliente`, `id_persona`, `id_membresia`, `id_promocion`, etc.
  (solo `users` usa `id`). La columna de la membresía es `tipo_membresia`, no `tipo`.
- Un cliente/entrenador/recepcionista = `Persona` + `User` + fila propia; borrar en ese orden
  inverso al crearlos (hijo → persona → user).
- **El rol de un usuario se asigna al crearlo y no se edita** (el `<select>` de rol se quitó de
  `users/edit`; `UserController@update` no toca `rol_id`).

## Archivos privados y fotos

- Disco `privado` (`storage/app/private`): fotos de perfil (`fotos_perfil/`), QRs. No son públicas.
- Las fotos se sirven por la ruta autenticada `usuario.foto` (`UserController@foto`); nunca usar
  `asset()` para ellas.

## Validación y textos

- Mensajes en español en `resources/lang/es/validation.php` (`attributes` para nombres de campo,
  `custom` para mensajes por campo/regla). Tras tocar `lang`, ejecutar `php artisan optimize:clear`.
- `attributes.email` debe seguir siendo "correo electrónico" (global); el login lo sobrescribe a
  "correo o usuario" solo en `LoginRequest::attributes()`.
- Login protegido con **Cloudflare Turnstile** (`coderflex/laravel-turnstile`): componente
  `<x-turnstile-widget />`, regla `new TurnstileCheck()`. En `.env` hay claves **de prueba**
  (siempre pasan); cambiar por las reales en producción.

## Tests y calidad

- `php artisan test` (72 tests de Feature, 3 de Unit). Pint está instalado: `vendor/bin/pint`.
- Los tests corren sobre **SQLite en memoria** (`phpunit.xml`, con `RefreshDatabase`): no tocan la
  BD MySQL real, así que son seguros de ejecutar aunque XAMPP esté apagado.

## Convenciones de trabajo con este usuario

- Responder en español. Ejecutar cambios y comandos directamente; frenar solo ante acciones
  destructivas (borrados masivos, `force push`, tocar la BD fuera de lo pedido).
- **Commits sin `Co-Authored-By: Claude`.** Mensajes en español, cortos y descriptivos.
- No ejecutar `php artisan key:generate`.
- Los datos de prueba (`Test ... UAT`) se crean con nombres obviamente falsos y se borran por ID
  explícito, nunca con `like` amplios.
