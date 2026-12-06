# Agente biométrico (C#): cambios de la API tras los FIX 17–21

Describe el contrato de la API **tal como quedó en el servidor Laravel**. El código del agente está en
otro repositorio y no se revisó: hay que contrastar cada punto con él.

## Antes de instalar

1. En el servidor: `php artisan migrate` (caducidad de tokens, ventanas de enrolamiento y estado de
   la sincronización).
2. Los tokens que ya existían quedan con **90 días** desde que se aplica la migración.
3. **Actualizar el agente: la sincronización cambió (FIX 21) y es obligatorio.** Un agente que no envía
   `desde` hace descargas completas, agota el cupo del día en la tercera y a partir de ahí recibe `429`:
   deja de recibir huellas nuevas. Probarlo contra este servidor antes de instalarlo.

## Estado de la implementación en C# (`C:\MadBarzzAgente`)

Implementado y probado contra el servidor local con un banco de pruebas que usa el código real de
`ApiService` y `SyncService` (33 comprobaciones). **No probado con el lector ZKTeco ni en las ventanas**
(pantalla principal, enrolar, kiosco): no hay lector en el equipo de desarrollo; hay que verlas con hardware.

| Cambio | Dónde |
|---|---|
| Caché fusionada, marca guardada junto a ella, `ids_vigentes` | `Services/SyncService.cs` |
| `?desde=`, errores 401/429 con mensaje, no reintentar en bucle | `Services/ApiService.cs`, `ApiException.cs` |
| Ventana de enrolamiento: mensaje y «Reintentar» sin perder la captura | `Forms/EnrolarForm.cs` |
| Comprobación de sede y token al iniciar | `MainForm.cs` |
| 401 en asistencia: se guarda en el buffer en vez de descartarse | `Services/AsistenciaService.cs` |

## Cabeceras y rutas

**No hay cabeceras nuevas.** `GET /sincronizar` acepta ahora el parámetro `desde`, y hay una ruta nueva,
`GET /api/agente/estado` (sede del token, caducidad; no gasta cupo de descargas):

```
Authorization: Bearer <token>
Accept: application/json
```

## Respuestas de error

Los rechazos de autenticación, sede, consentimiento, ventana y duplicado traen ahora `codigo`, además
de `message`. **Decidir por `codigo`, no por el texto**, y mostrar `message` al operador.

| HTTP | `codigo` | Dónde | Significado | Qué debe hacer el agente |
|---|---|---|---|---|
| 401 | `token_requerido` | todas | Falta la cabecera | Error de configuración |
| 401 | `token_invalido` | todas | Token desconocido, regenerado o desactivado | Pedir el token nuevo. No reintentar en bucle |
| 401 | `token_vencido` **(nuevo)** | todas | Pasó la fecha de caducidad | Avisar de forma visible: el administrador debe renovarlo. Reintentar solo en el ciclo normal; al renovarlo vuelve a funcionar sin cambiar nada |
| 403 | `sede_no_autorizada` | enrolar, asistencia | El cliente (o el `id_sede` enviado) no es de la sede del token | Mostrar el mensaje. No reintentar |
| 403 | `sin_ventana_enrolamiento` **(nuevo)** | enrolar | Nadie abrió el enrolamiento, venció o se cerró | Pedir que lo abran en el panel y reintentar. No hace falta recapturar si la plantilla sigue en memoria |
| 403 | `sin_consentimiento` | enrolar | Falta consentimiento de huella | Cargarlo en la ficha |
| 403 | `sin_consentimiento_tutor` | enrolar | Menor sin consentimiento del tutor | Cargarlo en la ficha |
| 409 | `huella_duplicada` | enrolar | La plantilla ya es de otro cliente | Igual que antes |
| 422 | `marca_invalida` **(nuevo)** | sincronizar | `desde` está en el futuro | Usar la `marca` del servidor, no la hora de la PC |
| 429 | `limite_descargas_completas` **(nuevo)** | sincronizar | Cupo diario de descargas completas agotado | Respetar `Retry-After`. Conservar la memoria local y seguir con incrementales |

Sin `codigo`, como antes:

- `422` validación; `404` cliente inactivo o inexistente (asistencia).
- Asistencia `403` por membresía: trae `permitido: false`, `motivo` (`sin_membresia`,
  `membresia_vencida`, `membresia_pendiente_pago`) y `mensaje`.
- Asistencia `409`: `duplicado: true` (y `motivo: ya_marco_hoy` cuando corresponde).

## Flujo de enrolamiento (nuevo)

1. El cliente está presente. Un **Administrador o Recepcionista** abre su ficha en el panel web
   (Clientes → ver) y pulsa **Abrir enrolamiento**.
2. La autorización vale **15 minutos**, solo para ese cliente.
3. Dentro del plazo el agente puede llamar a `POST /api/agente/enrolar` las veces que necesite
   (varios dedos o reemplazos).
4. Al vencer, o si el personal pulsa **Cerrar ahora**, vuelve el `403 sin_ventana_enrolamiento`.

El agente **no** puede abrir la ventana: no existe endpoint para eso, a propósito.

`GET /api/agente/clientes` agrega en cada cliente:

```json
{ "enrolamiento_abierto_hasta": "2026-12-05T18:45:00-04:00" }
```

(`null` si no hay ventana). Recomendado: refrescar la lista antes de enrolar, mostrar primero a quien
tenga la ventana abierta y deshabilitar la captura para los demás. La hora del servidor es la que
manda: no calcular el vencimiento con el reloj de la PC.

## Cambios de alcance por sede

`clientes`, `sincronizar`, `enrolar` y `asistencia` solo operan sobre los clientes de la sede del token:

- Cliente **con** sedes asignadas (tabla `cliente_sede`): solo esas.
- Cliente **sin** ninguna: solo su sede base (`clientes.id_sede`).

Consecuencias para el agente:

- La lista y la sincronización traen menos clientes que antes en un gimnasio con varias sedes.
- Un cliente de otra sede ya no marca con huella aquí, salvo que tenga esta sede asignada. Hoy el
  panel **no tiene pantalla** para asignar sedes adicionales.
- La identificación 1:N que hace el agente antes de enrolar (anti-duplicado biométrico) solo compara
  contra las huellas de su sede. El servidor sigue rechazando una plantilla idéntica byte a byte, pero
  no dos capturas distintas del mismo dedo en sedes diferentes.
- El agente debe borrar las huellas que ya no le corresponden (ver «Sincronización incremental»).

## Comprobar sede y token al iniciar

`GET /api/agente/estado` devuelve:

```json
{ "agente": "Agente Sede A", "id_sede": 1, "sede": "Sede A", "expira_en": "2027-03-05T19:50:49-04:00", "dias_restantes": 89 }
```

El servidor decide la sede **por el token**. Si `IdSede` de `appsettings.json` no coincide, toda asistencia
da 403 `sede_no_autorizada`: avisar y usar la del servidor. Avisar también cuando `dias_restantes` sea 15
o menos.

## Sincronización incremental (FIX 21)

```
GET /api/agente/sincronizar                              → completa
GET /api/agente/sincronizar?desde=2026-12-05T22:45:00Z   → incremental
```

Respuesta:

```json
{
  "tipo": "incremental",
  "marca": "2026-12-05T22:50:00Z",
  "data": [],
  "ids_vigentes": [3, 4, 9]
}
```

`data` tiene la misma forma que antes (cliente → `huellas[]` con `id`, `dedo`, `template`,
`version_formato`); en una incremental trae **solo las huellas creadas o modificadas**.

### Qué tiene que hacer el agente

1. **Guardar `marca` de forma persistente** (sobrevive a reinicios), junto con su base local de huellas,
   y solo **después** de haber aplicado la respuesta.
2. Enviarla tal cual en `desde` la próxima vez. Es la hora del servidor: no generarla ni modificarla.
3. Aplicar `data` **por `huellas[].id`**: insertar o reemplazar. No borrar el resto.
4. **Borrar toda huella local cuyo `id` no esté en `ids_vigentes`** (huella eliminada, cliente dado de
   baja o que ya no es de la sede). Es la única forma en que se entera.
5. Con `"tipo": "completa"`, **reemplazar toda** la base local. Puede pasar aunque haya enviado `desde`:
   si la marca es más vieja que una ya confirmada, o si el token es nuevo.
6. Si en `ids_vigentes` aparece un `id` que no tiene (ni vino en `data`), hacer **una** descarga completa.
   No repetirla en bucle.
7. La completa es solo para instalación, base local perdida o corrupta, y el caso anterior.

### Cuidado con las fechas al leer JSON

`marca` es un texto (`2026-12-06T12:02:43Z`) que se devuelve **tal cual**. Json.NET, por defecto, convierte
los textos con forma de fecha en `DateTime` y los reescribe con la cultura local (`12/06/2026 12:02:43`):
el servidor no los entiende y **todas las sincronizaciones pasan a ser completas** (a la cuarta, 429), sin
ningún error visible. Al leer la respuesta y la caché hay que usar `DateParseHandling.None`.

### Límites

- **3 descargas completas por token y por día** (día calendario de La Paz). Configurable en el servidor.
- Una incremental con una `desde` anterior a la penúltima confirmada cuenta como completa. Reintentar con
  la misma marca tras perder una respuesta es seguro. No restaurar copias viejas de la marca.
- **Un token por computadora.** Dos equipos con el mismo token se pisan las marcas y agotan el cupo.
- Si el cupo se agota por un problema legítimo (reinstalación repetida), el administrador puede
  **regenerar** el token en el panel; el cupo vuelve a cero.

### Datos que la incremental no refresca

`nombre_completo` y `estado_membresia` solo llegan para los clientes incluidos en `data`. Para tenerlos al
día usar `GET /api/agente/clientes` (`membresia_activa`). La asistencia la sigue validando el servidor.

### Bitácora

Se registran todas las descargas completas y las incrementales que entregan huellas (agente, fecha, tipo,
cantidades e IP). Las incrementales vacías no se registran.

## Lista de comprobación

- [ ] Leer `codigo` en 401/403/409/422/429.
- [ ] Guardar la última `marca` y enviarla en `desde`.
- [ ] Borrar lo que no esté en `ids_vigentes`.
- [ ] Ante 429, esperar según `Retry-After` sin vaciar la base local.
- [ ] Avisar con claridad ante `token_vencido` y permitir pegar un token nuevo sin reinstalar.
- [ ] Manejar `sin_ventana_enrolamiento` sin perder la captura.
- [ ] Mostrar `enrolamiento_abierto_hasta`.
- [ ] Ante 401, no seguir marcando con una memoria local indefinidamente (definir cuánto tiempo se
      tolera sin sincronizar).
- [ ] Probar contra el servidor local antes de instalar en el gimnasio.
