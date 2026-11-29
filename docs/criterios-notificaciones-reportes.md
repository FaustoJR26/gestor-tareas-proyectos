# Criterios de aceptación — Notificaciones, cola de correos y reportes (Práctica 5)

Estos criterios se escribieron **antes** de delegar la implementación. Cada uno es una condición comprobable con `curl.exe` y el atajo `sql` del README, sin preguntar al autor. Formato: **Dado / Cuando / Entonces**, con el requisito que cubre.

## Supuestos comunes

- Proyecto levantado con `docker compose up --build` desde una base limpia. `$BASE = "http://localhost:8085"`.
- Usuarios de prueba, todos activos: dos Administradores **A1** y **A2** (tokens `$TOKEN_A`, `$TOKEN_A2`), dos Estándar **E1** y **E2** (tokens `$TOKEN_E`, `$TOKEN_E2`), y un Administrador **A3** desactivado.
- «Correo encolado» significa una fila nueva en `correos_en_cola` con `destinatario` igual al correo del usuario.
- Máximo de intentos de envío: **3** (se declara también en el README, sección `Notificaciones`).

### Contrato de las operaciones nuevas

Todas responden JSON, exigen sesión válida (RD-06) y se declaran en `PERM_OPERACIONES`.

| Operación | Método y ruta | Rol |
|---|---|---|
| Listar notificaciones propias | `GET notificaciones.php` (opcional `?leida=0` o `?leida=1`) | Autenticado |
| Marcar como leída | `POST notificacion_leer.php` con `id` | Autenticado (solo propias) |
| Activar o desactivar el canal de correo | `POST notificaciones_preferencias.php` con `correo=0` o `correo=1` | Autenticado |
| Consultar la cola de correos | `GET correos_cola.php` (opcional `?estado=pendiente\|enviado\|fallido`) | Administrador |
| Reporte del Core | `GET reporte_solicitudes.php?desde=AAAA-MM-DD&hasta=AAAA-MM-DD` | Autenticado |
| Reporte del negocio | `GET reporte_tareas.php?desde=AAAA-MM-DD&hasta=AAAA-MM-DD` | Autenticado |

Cada notificación del listado trae como mínimo: `id`, `tipo`, `mensaje`, `leida` (booleano), `creada_en`.

---

## 1. Notificaciones

### CN-00 · Sesión obligatoria (RD-06, RF-NOT-04, 05, 07)
- **Dado** que no se envía cabecera `Authorization` (o se envía un token cerrado con `logout.php`),
- **cuando** se llama a `notificaciones.php`, `notificacion_leer.php` o `notificaciones_preferencias.php`,
- **entonces** cada una responde **401** y no se crea ni modifica ninguna fila.

### CN-01 · Crear una solicitud notifica solo a los Administradores activos (RF-NOT-01)
- **Dado** A1, A2 (activos), A3 (desactivado), E1 y E2, sin notificaciones,
- **cuando** E1 crea una solicitud con `solicitud_crear.php`,
- **entonces**:
  - A1 y A2 tienen cada uno **exactamente una** notificación nueva, sin leer, que menciona la solicitud (id o permiso) y a E1;
  - E1, E2 y A3 tienen **cero** notificaciones nuevas;
  - `sql "SELECT usuario_id, COUNT(*) FROM notificaciones GROUP BY usuario_id"` solo muestra a A1 y A2.

### CN-02 · Si el solicitante es Administrador, no se notifica a sí mismo (RF-NOT-01)
- **Dado** A1 y A2 activos,
- **cuando** A1 crea una solicitud,
- **entonces** A2 tiene una notificación nueva y A1 ninguna.

### CN-03 · Aprobar notifica al solicitante (RF-NOT-02)
- **Dado** una solicitud pendiente de E1,
- **cuando** A1 la aprueba con `solicitud_aprobar.php`,
- **entonces** E1 tiene una notificación nueva sin leer cuyo `mensaje` dice que fue **aprobada** e identifica la solicitud; E2, A1 y A2 no reciben notificación por este evento.

### CN-04 · Rechazar notifica al solicitante con el motivo (RF-NOT-02)
- **Dado** una solicitud pendiente de E1,
- **cuando** A1 la rechaza con `motivo=No procede`,
- **entonces** E1 tiene una notificación nueva cuyo `mensaje` dice que fue **rechazada** y contiene el texto `No procede`.

### CN-05 · Una operación rechazada no notifica (RF-NOT-01, 02)
- **Dado** una solicitud ya aprobada,
- **cuando** se intenta aprobar otra vez (409) o rechazar sin motivo (422),
- **entonces** no se crea ninguna notificación ni se encola ningún correo.

### CN-06 · Evento del negocio: tarea enviada a revisión (RF-NOT-03)
- **Dado** una tarea de E1 en `en_progreso`,
- **cuando** E1 la mueve a `en_revision` con `tarea_estado.php`,
- **entonces** cada Administrador activo tiene una notificación nueva sin leer que identifica la tarea (id y título); E1 y E2 no reciben notificación por este evento.
- **Y** si el movimiento lo hace un Administrador, ese Administrador no se notifica a sí mismo.
- **Y** una transición rechazada (409) no genera notificación.
- El README, sección `Notificaciones`, describe este evento y los pasos para provocarlo.

### CN-07 · Consultar solo las propias, distinguiendo leídas (RF-NOT-04)
- **Dado** que E1 tiene 2 notificaciones (1 leída, 1 sin leer) y E2 tiene 1,
- **cuando** E1 llama a `notificaciones.php`,
- **entonces** recibe **200** con exactamente sus 2 notificaciones, cada una con el campo `leida` correcto, y ninguna de E2.
- **Y** con `?leida=0` recibe solo la no leída; con `?leida=1`, solo la leída.
- **Y** un Administrador que llama a `notificaciones.php` tampoco ve las de otros usuarios.

### CN-08 · Marcar como leída una propia (RF-NOT-05)
- **Dado** una notificación sin leer de E1 con id `N`,
- **cuando** E1 llama a `notificacion_leer.php` con `id=N`,
- **entonces** responde **200** y en `notificaciones.php` esa notificación aparece con `leida: true`.
- **Y** repetir la llamada no da error ni cambia nada más (idempotente).

### CN-09 · Marcar la de otro usuario se rechaza (RF-NOT-05)
- **Dado** una notificación sin leer de E1 con id `N`,
- **cuando** E2 (o un Administrador) llama a `notificacion_leer.php` con `id=N`,
- **entonces** responde **403** o **404**, y la notificación de E1 sigue sin leer.
- **Y** con un `id` inexistente o no numérico responde 404 o 422, nunca 500.

### CN-10 · Dos canales: interno y correo (RF-NOT-06)
- **Dado** E1 con el canal de correo activo (valor por defecto),
- **cuando** se dispara cualquiera de los eventos CN-01, CN-03, CN-04 o CN-06 hacia E1,
- **entonces** E1 tiene la notificación en `notificaciones.php` **y** hay exactamente un correo nuevo en `correos_en_cola` con `destinatario` = correo de E1, estado `pendiente`, y un asunto o cuerpo que corresponde a la notificación.
- **Y** en CN-01, hay un correo encolado por cada Administrador notificado (A1 y A2) y ninguno para A3, E1 ni E2.

### CN-11 · Desactivar el canal de correo conserva el interno (RF-NOT-07)
- **Dado** que A2 llama a `notificaciones_preferencias.php` con `correo=0` (responde 200),
- **cuando** E1 crea una solicitud,
- **entonces** A2 tiene la notificación interna nueva y **no** se encola ningún correo para A2; A1 (canal activo) sí recibe su correo.
- **Y** al volver a `correo=1`, el siguiente evento sí encola correo para A2.
- **Y** desactivar el canal de un usuario no afecta los correos de activación, recuperación ni restablecimiento (son de Control de acceso, no notificaciones).

---

## 2. Cola de correos

### CC-01 · Encolar, no enviar en la operación (RF-NOT-08)
- **Dado** `SMTP_HOST` apuntando a un servidor que no responde (o vacío),
- **cuando** E1 crea una solicitud (o se registra un usuario),
- **entonces** la operación responde con su código de éxito habitual (201/200) en menos de 5 segundos, y los correos quedan en `correos_en_cola` con estado `pendiente` e `intentos = 0`.

### CC-02 · Procesador independiente (RF-NOT-09)
- **Dado** correos `pendiente` en la cola,
- **cuando** se ejecuta `docker compose exec app php bin/enviar_correos.php` con SMTP válido,
- **entonces** esos correos pasan a `enviado` con `enviado_en` lleno, sin volver a llamar a la operación que los creó (no aparecen solicitudes, tareas ni notificaciones nuevas).

### CC-03 · Reintentos limitados y estado fallido (RF-NOT-10)
- **Dado** un correo `pendiente` y el servidor SMTP apagado o inválido (procedimiento descrito en el README),
- **cuando** se ejecuta el procesador 1 vez,
- **entonces** el correo sigue `pendiente`, `intentos = 1` y `ultimo_error` contiene el mensaje del fallo.
- **Cuando** se ejecuta hasta completar 3 intentos,
- **entonces** el correo queda en estado `fallido`, `intentos = 3`, `ultimo_error` lleno.
- **Y** una cuarta ejecución **no** lo intenta de nuevo (`intentos` sigue en 3) y el correo **no** se borra.
- El README declara que el máximo es 3.

### CC-04 · Cada correo registra su historia (RF-NOT-11)
- **Dado** correos en los tres estados,
- **entonces** cada fila de `correos_en_cola` tiene: `estado` ∈ {`pendiente`, `enviado`, `fallido`}, `intentos`, `creado_en`, `ultimo_intento_en`, `enviado_en` (lleno solo si se envió) y `ultimo_error` (lleno si hubo algún fallo).

### CC-05 · El Administrador consulta la cola; el Estándar no (RF-NOT-11)
- **Cuando** A1 llama a `correos_cola.php`,
- **entonces** recibe **200** con todos los correos y, por cada uno, `id`, `destinatario`, `asunto`, `estado`, `intentos`, `creado_en`, `ultimo_intento_en`, `enviado_en`, `ultimo_error`; con `?estado=fallido` recibe solo los fallidos.
- **Cuando** E1 llama a `correos_cola.php`,
- **entonces** recibe **403** y ningún dato de la cola.
- **Y** sin sesión recibe **401**.

### CC-06 · Sin duplicados (RF-NOT-12)
- **Dado** N correos `pendiente` y SMTP válido,
- **cuando** se ejecuta el procesador dos veces seguidas,
- **entonces** cada correo se envía una sola vez: la segunda ejecución informa 0 enviados, y ningún correo `enviado` cambia su `enviado_en` ni su `intentos`.
- **Y** un correo en `enviado` o `fallido` nunca vuelve a `pendiente` por el procesador.

### CC-07 · Credenciales fuera del repositorio (RF-NOT-13, RD-10)
- **Cuando** se ejecuta `git log -p --all | Select-String -Pattern "SMTP_PASS=.+|SMTP_USER=.+@"` y se revisa el código,
- **entonces** no aparece ninguna credencial real; `bin/enviar_correos.php` lee host, puerto, usuario, contraseña y remitente solo con `env()`; `.env.example` deja `SMTP_USER` y `SMTP_PASS` vacíos.

---

## 3. Reportes con agregación

Ambos reportes aceptan `desde` y `hasta` (fechas `AAAA-MM-DD`, ambas inclusivas). Sin alguna de ellas, o con formato inválido, o con `desde > hasta`, responden **422**. Sin sesión responden **401**.

### CR-01 · Reporte del Core: solicitudes por estado y por mes (RF-REP-01, 03)
- **Dado** 6 solicitudes creadas en el rango: 3 pendientes, 2 aprobadas y 1 rechazada, todas del mismo mes,
- **cuando** A1 llama a `reporte_solicitudes.php` con ese rango,
- **entonces** recibe **200** con filas `{periodo: "AAAA-MM", estado, total}` y los totales `pendiente=3`, `aprobada=2`, `rechazada=1` (más `aplicada` si existe); son **3 filas para 6 solicitudes** y ninguna fila trae `id`, `permiso` ni `solicitante_id` individuales.
- La agrupación se hace en SQL (`GROUP BY`), no en PHP ni en la interfaz.

### CR-02 · Reporte del negocio: tasa de finalización de tareas por usuario (RF-REP-02, 03)
Pregunta que responde: **«En este período, ¿qué proporción de las tareas que creó cada usuario llegó a completarse, y cuántas siguen atascadas en revisión?»**
- **Dado** que E1 creó 4 tareas en el rango (2 `completada`, 1 `en_revision`, 1 `pendiente`) y E2 creó 2 (0 completadas),
- **cuando** A1 llama a `reporte_tareas.php` con ese rango,
- **entonces** recibe **200** con una fila por usuario: `{usuario, total, completadas, en_revision, porcentaje_completadas}` — E1: `4, 2, 1, 50.0`; E2: `2, 0, 0, 0.0` — es decir **2 filas para 6 tareas**.
- La fila trae además la suma de `costo` de las tareas completadas (`costo_completado`) cuando hay costos fijados.

### CR-03 · Menos filas que registros (RF-REP-03)
- **Dado** cualquiera de los dos reportes con datos en el rango,
- **entonces** la cantidad de filas devueltas es menor que la cantidad de registros que resume (comprobable con `sql "SELECT COUNT(*) FROM ... WHERE creada_en BETWEEN ..."`).

### CR-04 · El Estándar solo ve lo suyo (RF-REP-04)
- **Dado** los datos de CR-01 y CR-02, con solicitudes y tareas de E1 y E2,
- **cuando** E1 llama a cada reporte,
- **entonces** los totales cuentan **solo** solicitudes / tareas de E1 (en `reporte_tareas.php`, una sola fila, la de E1), y ningún valor incluye datos de E2.
- **Y** ningún parámetro (`usuario_id`, `solicitante_id`, etc.) permite a E1 obtener datos de otro usuario: se ignora o responde 403.
- **Cuando** A1 llama a los mismos reportes, **entonces** ve los totales de todos los usuarios.

### CR-05 · El rango de fechas cambia el resultado (RF-REP-05)
- **Dado** solicitudes y tareas creadas en dos meses distintos (por ejemplo, ajustando `creada_en` / `creado_en` con `sql "UPDATE ..."` para mover algunas al mes anterior),
- **cuando** se consulta cada reporte con un rango que cubre solo el mes anterior y luego con uno que cubre solo el mes actual,
- **entonces** los dos resultados son distintos y cada uno cuenta únicamente los registros de su rango.
- **Y** un rango sin registros devuelve **200** con lista vacía (o totales en 0), no un error.

---

## 4. No regresión

### NR-01 · Lo anterior sigue funcionando
- **Cuando** se ejecuta `php bin\probar.php`,
- **entonces** todas las pruebas existentes pasan.
- **Y** los seis frentes de la revisión acumulada (registro con activación por la cola, sesión y rechazo de rol, recuperación de contraseña, solicitudes con transiciones, máquina de estados de Tareas, documentos que sobreviven a `docker compose down`) responden igual que en el tag `practica-4`, siguiendo el README.

### NR-02 · El proyecto levanta desde cero
- **Dado** un clon limpio, `copy .env.example .env` y `docker compose up --build`,
- **entonces** las tablas nuevas (`notificaciones`, preferencias y columnas nuevas de `correos_en_cola`) existen sin pasos manuales.

---

## 5. Criterios agregados en la Asignación 3

Casos que los criterios de arriba no cubrían y por los que pasaron los hallazgos de la auditoría (`docs/bitacora-asignacion-3.md`). Se comprueban igual que los demás.

### CE-01 · Una entrada con forma incorrecta se rechaza sin exponer el servidor (hallazgo 1; RD-07, RD-08)
- **Dado** un usuario con sesión,
- **cuando** envía un campo como arreglo (`id[]=1`, `correo[]=0`, `leida[]=1`, `desde[]=x`) a cualquier endpoint, incluidos `notificacion_leer.php`, `notificaciones_preferencias.php`, `notificaciones.php`, `correos_cola.php` y los dos reportes,
- **entonces** responde **422** con `Content-Type: application/json` y un mensaje propio,
- **y** la respuesta no contiene `Warning`, `Notice`, `Fatal`, rutas (`/var/www/...`) ni consultas SQL.
- **Y** dentro del contenedor `php -r 'echo ini_get("display_errors");'` imprime vacío (apagado).

### CE-02 · Todas las fechas usan la hora de America/Santo_Domingo (hallazgo 2; RD-11, RF-REP-05)
- **Dado** el proyecto levantado con Docker (MySQL en UTC),
- **cuando** se crea una solicitud, una tarea o una notificación,
- **entonces** `creada_en` / `creado_en` coincide con la hora local de la aplicación (diferencia menor a un minuto), no con UTC.
- **Y** en la conexión de la aplicación `SELECT @@session.time_zone` devuelve `-04:00`.
- **Y** un registro creado a las 21:00 hora local del día D aparece en los reportes con `hasta=D`, no con `hasta=D+1`.
- **Y** las pruebas no dependen de que el servidor de pruebas tenga la misma zona que PHP: comprueban la zona de la sesión.

### CE-03 · El Core no conoce el módulo de negocio (hallazgo 3; RD-03)
- **Dado** el código de las piezas del Core de la Práctica 5 (`src/notificaciones.php`, `src/cola.php`, `src/reportes.php`),
- **cuando** se busca `tarea` en ellos,
- **entonces** no aparece ninguna referencia.
- **Y** el módulo de negocio publica sus avisos con `notif_emitir()` y un tipo propio (por ejemplo `tarea_en_revision`, `tarea_completada`) sin modificar el Core.
- **Y** el reporte del negocio vive en el negocio (`src/reportes_tareas.php`) y usa del Core solo el rango de fechas y el filtro por rol.

### CE-04 · Una petición repetida no duplica avisos (hallazgo 4; RF-NOT-01) — pendiente
- **Dado** un Estándar con una solicitud **pendiente** del permiso `eliminar_tareas`,
- **cuando** envía otra solicitud del mismo permiso (en secuencia o dos a la vez),
- **entonces** la segunda se rechaza con **409**, no queda una segunda fila `pendiente`,
- **y** cada Administrador activo tiene **un** aviso y **un** correo por esa petición, no dos.
- Estado: criterio definido en la Asignación 3; la corrección queda pendiente (ver bitácora, hallazgo 4).

### CE-05 · Un texto con tildes enviado desde Windows se guarda bien (hallazgo 5; RD-07, RF-NOT-02)
- **Dado** `curl.exe` en PowerShell 5.1 (envía Windows-1252),
- **cuando** se rechaza una solicitud con `motivo=Falta justificación`, se crea una tarea con `titulo=Revisión` o se sube un archivo llamado `Revisión.txt`,
- **entonces** la operación responde con su código de éxito (200/201), nunca 500,
- **y** el texto queda guardado como `Falta justificación` / `Revisión` (UTF-8),
- **y** el aviso de rechazo que recibe el solicitante contiene el motivo legible.

### CE-06 · Sin Administrador activo (caso límite; RF-NOT-01, RF-NOT-03)
- **Dado** que no hay ningún Administrador activo,
- **cuando** un Estándar crea una solicitud o mueve una tarea a `en_revision`,
- **entonces** la operación se completa (201/200) y no se crea ninguna notificación ni correo (no hay destinatarios), sin error.
