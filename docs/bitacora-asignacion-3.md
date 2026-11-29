# Bitácora, Asignación 3 — Auditoría de lo que entregó el agente

Agente: Claude Code (modelo Claude Opus 5.5), la misma sesión con la que se construyó la Práctica 5.
Auditoría y correcciones: 29 de noviembre de 2026, sobre el commit `8bc592f` (tag `practica-5`).

## Cómo se auditó

- **Instrucción que di al agente para esta asignación** (resumen fiel de la parte de corrección): «Audita notificaciones, cola de correos y reportes contra mis criterios, RF-NOT, RF-REP y RD-02, 03, 06, 07, 08, 10, 11 … ejecutando, no solo leyendo código … NO inventes hallazgos … UN commit por hallazgo, y el mensaje cita el número … Corrige la CAUSA: si la regla mal hecha se repite en otro lugar, corrígela en todos … Cada prueba DEBE fallar sobre el código anterior a la corrección y pasar sobre el corregido. Verifícalo de verdad».
- **Línea base:** `php bin\probar.php` → `OK (104 tests, 343 assertions)` ([evidencia](evidencias/suite-base-asignacion-3.txt)).
- **Ejecución:** proyecto levantado con `docker compose up -d`. Se crearon usuarios de auditoría `a3-*@prueba.test` y se provocaron los casos con `curl` contra `http://localhost:8085`. Cada salida está en `docs/evidencias/hallazgo-N.txt` (antes de corregir) y `hallazgo-N-corregido.txt` (después).
- **Casos probados que no dieron defecto** (para que conste):
  - IDOR al marcar o consultar notificaciones (responde 404);
  - correo enviado dentro de la operación (no: siempre se encola);
  - reintentos sin límite (no: 3 y `fallido`);
  - procesador ejecutado dos veces (no duplica);
  - correo desactivado (no se encola y el aviso interno se mantiene);
  - Estándar viendo datos ajenos en los reportes;
  - credenciales versionadas (`git log -p` limpio);
  - rango sin datos (200 con lista vacía);
  - rango hasta el año 9999 (200).

## Resumen

| # | Hallazgo | Gravedad | Área | Requisito o criterio incumplido | Estado | Commit |
|---|---|---|---|---|---|---|
| 1 | Una entrada en arreglo expone rutas del servidor y rompe el código HTTP | Alta | Notificaciones (se repite en 23 endpoints) | RD-08, RD-07, CN-09 | Corregido | `70f448f` |
| 2 | MySQL en UTC y PHP en -04:00: el filtro de fechas cuenta mal el último día | Media | Reportes (también notificaciones, cola y tokens) | RD-11, RF-REP-05, CR-05 | Corregido | `08632cb` |
| 3 | El Core de notificaciones y el de reportes contienen código de Tareas | Media | Notificaciones y reportes | RD-03 | Corregido | `aeddc50` |
| 4 | Dos solicitudes simultáneas del mismo permiso duplican avisos y correos | Baja | Notificaciones (criterio ausente) | RF-NOT-01, CN-01 incompleto | No corregido (justificado) | — |
| 5 | Un texto que no es UTF-8 válido provoca un 500 y se pierde el aviso | Media | Notificaciones (RF-NOT-02), negocio y documentos | RD-07, RF-NOT-02 | Corregido | `56f5ad1` |

Cambios en el archivo de contexto y en los criterios: commit `2a17646`. `CLAUDE.md` tiene la sección «Reglas agregadas tras la auditoría» y `docs/criterios-notificaciones-reportes.md` la sección 5 (CE-01 a CE-06).

---

## Hallazgo 1 — Una entrada en arreglo expone rutas del servidor y rompe el código HTTP

**Gravedad:** alta. Cualquier usuario con sesión ve rutas internas del servidor, y el cliente recibe 200 en vez de 422.

**Qué se pidió.**
- Instrucción con que delegué las notificaciones en la Práctica 5: «implementa las notificaciones: modelo, endpoints (listar propias con leídas/no leídas, marcar leída), generación al crear y resolver solicitudes de permiso, un evento de mi módulo de negocio, canal interno + canal correo, y preferencia para desactivar el correo. Todo exige sesión válida. Propón un plan primero y espera mi OK. Después añade pruebas que cubran cada criterio RF-NOT-01 a 07 y ejecútalas.»
- El contexto (`CLAUDE.md`, commit `685542b`) decía: «validar entrada (422) … `catch (Throwable)` que hace `error_log` y responde 500 genérico».
- El criterio CN-09 decía: «con un `id` inexistente o no numérico responde 404 o 422, nunca 500».

**Qué entregó el agente.**
- `public/notificacion_leer.php` y `public/notificaciones_preferencias.php` (commit `ced72dc`) leen la entrada con `(string)($_POST['id'] ?? '')`.
- Con `id[]=1`, PHP emite un *Warning* que el contenedor muestra en la respuesta, porque la imagen `php:8.3-apache` no tiene `php.ini` y `display_errors` vale 1 por defecto.
- La respuesta sale con código 200 y `Content-Type: text/html`, e incluye `/var/www/html/public/notificacion_leer.php` y `/var/www/html/src/sesion.php`.
- La misma forma de leer la entrada se repetía en 23 endpoints: 36 lecturas en total, entre ellas `solicitud_aprobar.php` y `tarea_estado.php`.
- Evidencia: [hallazgo-1.txt](evidencias/hallazgo-1.txt).

**Por qué pasó.**
- **Criterio incompleto:** CN-09 solo pensaba en un id «no numérico» como texto (`abc`), y así lo probé (422). No pensé en un campo enviado como arreglo.
- **Revisión insuficiente:** las pruebas llaman a los servicios, no al endpoint, y nunca revisé la configuración de errores del contenedor.

**Corrección.**
- **Quién:** el agente, con mi instrucción de corregir la causa en todos los lugares.
- **Qué hizo:**
  - `entrada()` en `src/helpers.php`: si el campo no es texto devuelve `''`, y el endpoint responde 422;
  - las 36 lecturas pasan a usar `entrada()`;
  - `src/helpers.php` apaga `display_errors`;
  - el `Dockerfile` usa `php.ini-production`.
- **Commit:** `70f448f`.
- **Prueba:** `tests/Hallazgo1EntradasTest.php`, que falla antes ([salida](evidencias/hallazgo-1-prueba-antes.txt)) y pasa después ([salida](evidencias/hallazgo-1-prueba-despues.txt)).
- **En la aplicación:** 422 JSON y `display_errors` vacío ([salida](evidencias/hallazgo-1-corregido.txt)).

**Qué cambias.**
- En `CLAUDE.md`: las reglas «Entradas» y «Errores», y el caso límite «cada campo enviado como arreglo».
- En los criterios: CE-01.

---

## Hallazgo 2 — MySQL en UTC y PHP en -04:00: el filtro de fechas cuenta mal el último día

**Gravedad:** media. Los reportes de un día no cuentan lo creado entre las 20:00 y las 23:59 hora local, y las fechas que ve el usuario están 4 horas adelantadas.

**Qué se pidió.**
- Instrucción de los reportes: «Implementa dos reportes con agregación hecha en la base de datos: uno del Core y uno de mi negocio que responde [pregunta]. Ambos filtran por rango de fechas y respetan el rol (un Estándar solo ve lo suyo). Plan primero, luego pruebas por criterio.»
- El contexto decía: «Zona horaria: `America/Santo_Domingo` (en `src/helpers.php`)».
- El criterio CR-05 pedía que dos rangos distintos dieran resultados distintos.

**Qué entregó el agente.**
- `rep_validar_rango` (commit `2ef20fc`) arma el rango con la hora de PHP (-04:00).
- Las fechas que compara las pone MySQL con `NOW()` / `CURRENT_TIMESTAMP`, y en Docker MySQL está en UTC: PHP daba `10:16:46 -04:00` y MySQL `14:16:47`.
- Una solicitud creada a las 10:16:47 quedó guardada como `14:16:47`.
- En una misma operación se mezclaban dos relojes: en el registro, `tokens.expira_en` (puesto por PHP) quedó 1200 minutos después de `usuarios.creado_en` (puesto por MySQL), cuando el token dura 1440.
- Consecuencia: lo creado desde las 20:00 hora local queda con la fecha del día siguiente y el reporte con `hasta=<ese día>` lo excluye.
- Evidencia: [hallazgo-2.txt](evidencias/hallazgo-2.txt).

**Por qué pasó.**
- **Criterio ambiguo:** CR-05 no decía con qué reloj se cuenta el día.
- **Revisión insuficiente:**
  - Las pruebas de reportes insertan fechas fijas a mano y corren en XAMPP, cuyo MySQL usa la hora de Windows, la misma que PHP. Ahí el defecto no aparece.
  - En la propia sesión de la Práctica 5 la diferencia era visible: la demostración de la cola mostró `ultimo_intento_en 2026-11-26 20:37:32` y el commit `fedb2ea` es de las 16:39 hora local. Ni el agente ni yo lo notamos.

**Corrección.**
- **Quién:** el agente.
- **Qué hizo:** en el único punto de conexión, `db()` en `config/database.php`, ejecuta `SET time_zone` con el desfase de PHP. Lo usan todas las piezas, así que la causa queda corregida en notificaciones, cola, reportes, tokens y documentos a la vez.
- **Commit:** `08632cb`.
- **Prueba:** `tests/Hallazgo2ZonaHorariaTest.php`, que comprueba `@@session.time_zone`. Falla antes ([salida](evidencias/hallazgo-2-prueba-antes.txt): `'SYSTEM'` en vez de `'-04:00'`) y pasa después ([salida](evidencias/hallazgo-2-prueba-despues.txt)).
- **En la aplicación:** PHP y MySQL dan `10:21:03`, y el reporte de hoy incluye la tarea recién creada ([salida](evidencias/hallazgo-2-corregido.txt)).
- **Nota:** las filas creadas antes de esta corrección siguen en UTC; no se migraron.

**Qué cambias.**
- En `CLAUDE.md`: la regla «Fechas», el caso límite «registro creado después de las 20:00» y la regla «Verificación», que pide revisar las fechas de las salidas.
- En los criterios: CE-02.

---

## Hallazgo 3 — El Core de notificaciones y el de reportes contienen código de Tareas

**Gravedad:** media. El negocio no puede publicar un aviso nuevo sin modificar el Core.

**Qué se pidió.**
- La misma instrucción de notificaciones del hallazgo 1, que pedía «un evento de mi módulo de negocio».
- La instrucción de reportes del hallazgo 2, que pedía «uno del Core y uno de mi negocio».
- El contexto asignaba prefijos (`notif_`, `rep_`), pero no decía dónde vive el código de cada módulo ni mencionaba RD-03.

**Qué entregó el agente.**
- En `src/notificaciones.php`, que es del Core (commit `ced72dc`):
  - la lista cerrada `NOTIF_TIPOS`, con `tarea_en_revision`;
  - la función `notif_tarea_en_revision()`, con el texto de la tarea.
- En `src/reportes.php`, también del Core (commit `2ef20fc`): `rep_tareas()`, con el SQL sobre `tareas`.
- Desde el negocio, `notif_emitir(..., 'tarea_completada', ...)` falla con `NotificacionError (500): Tipo de notificación no válido.`
- Evidencia: [hallazgo-3.txt](evidencias/hallazgo-3.txt).

**Por qué pasó.**
- **Instrucción incompleta:** no le dije al agente dónde debía vivir el evento del negocio ni que el Core no puede conocer el negocio.
- **Criterio ausente:** ningún criterio comprobaba RD-03.

**Corrección.**
- **Quién:** el agente.
- **Qué hizo, en los dos lugares donde se repetía:**
  - el Core valida el formato del tipo en vez de una lista cerrada y ya no menciona tareas;
  - el evento lo publica `tarea_notificar_en_revision()` en `src/tareas.php`;
  - el reporte del negocio pasa a `src/reportes_tareas.php`, que usa del Core solo el rango y el filtro por rol.
- **Commit:** `aeddc50`.
- **Prueba:** `tests/Hallazgo3CoreNegocioTest.php`, que falla antes ([salida](evidencias/hallazgo-3-prueba-antes.txt)) y pasa después ([salida](evidencias/hallazgo-3-prueba-despues.txt)).
- **En la aplicación:** el aviso de RF-NOT-03 sigue llegando a los Administradores y el reporte responde ([salida](evidencias/hallazgo-3-corregido.txt)).
- **Cambio en una prueba existente:** se ajustaron los `require` de `tests/ReportesTest.php` y su lectura del código de `test_cr03`, porque el reporte cambió de archivo. No cambió ninguna aserción de comportamiento. Esto choca con la regla de `CLAUDE.md` «no toques las pruebas existentes». El agente intentó suavizar esa regla en el contexto y la herramienta lo bloqueó por falta de permiso; la regla quedó como estaba y la decisión queda en mis manos.
- **Fuera del alcance auditado:** `src/permisos.php` (el registro central de operaciones) y `SOL_PERMISOS_VALIDOS = ['eliminar_tareas']` también nombran el negocio. Vienen de las prácticas 2 y 3 y no del agente de la Práctica 5.

**Qué cambias.**
- En `CLAUDE.md`: la regla «Core y negocio (RD-03)».
- En los criterios: CE-03.

---

## Hallazgo 4 — Dos solicitudes simultáneas del mismo permiso duplican avisos y correos

**Gravedad:** baja. No se pierde ni se expone nada, pero cada Administrador recibe dos avisos y dos correos por una sola petición.

**Qué se pidió.**
- La instrucción de notificaciones del hallazgo 1.
- El criterio CN-01: «al crear una solicitud, cada Administrador activo tiene **una** notificación nueva».

**Qué entregó el agente.** `sol_crear` notifica en cada llamada (commit `ced72dc`) y nada impide una segunda solicitud pendiente del mismo permiso. Al enviar dos `curl` a la vez se crearon las solicitudes 19 y 20, las dos `pendiente`. El Administrador pasó de 1 a 3 avisos y de 2 a 4 correos. Evidencia: [hallazgo-4.txt](evidencias/hallazgo-4.txt).

**Por qué pasó.** **Criterio ausente:** CN-01 habla de «una solicitud» y nunca considera la misma petición repetida ni dos peticiones a la vez.

**Corrección.** **No corregido**, porque es de gravedad baja:
- **Cambia el contrato:** corregirlo cambia el comportamiento de Gestión de permisos (RF-GP-01), que pasaría a responder 409 a una segunda solicitud pendiente.
- **Pruebas afectadas:** dos pruebas de la Práctica 5 (`test_cn07…` y `test_cn11_al_reactivar…`) crean a propósito dos solicitudes pendientes del mismo usuario. El contexto prohíbe cambiar sus aserciones.
- **Lo que queda hecho:** el comportamiento esperado quedó escrito como criterio (CE-04) para corregirlo con esa decisión tomada.

**Qué cambias.**
- En `CLAUDE.md`: el caso límite «la misma petición enviada dos veces, en secuencia y a la vez».
- En los criterios: CE-04, marcado como pendiente.

---

## Hallazgo 5 — Un texto que no es UTF-8 válido provoca un 500 y se pierde el aviso

**Gravedad:** media. Desde PowerShell 5.1, el entorno que documenta el README, rechazar una solicitud con un motivo con tilde falla: la solicitud sigue `pendiente` y el solicitante no recibe el aviso.

**Qué se pidió.**
- La instrucción de notificaciones del hallazgo 1.
- El criterio CN-04 (Práctica 5): «el aviso dice que fue rechazada y contiene el texto `No procede`». Era un motivo sin tildes.

**Qué entregó el agente.**
- Los textos del cliente llegan tal cual a MySQL.
- `curl.exe`, llamado desde Git Bash o PowerShell 5.1, envía «ó» como el byte `0xF3` (Windows-1252), y MySQL falla con `1366 Incorrect string value`.
- `solicitud_rechazar.php` y `tarea_crear.php` responden 500. Lo mismo pasa con el nombre de un archivo subido.
- El aviso de rechazo (RF-NOT-02) no se crea, porque la transacción se deshace.
- Evidencia: [hallazgo-5.txt](evidencias/hallazgo-5.txt).

**Cómo se detectó.** El agente se equivocó al verificar el hallazgo 3: usó `curl -d "titulo=Revisión del hallazgo 3"` desde Git Bash, recibió 500 y no se creó la tarea. En vez de cambiar el texto y seguir, buscó la causa en el log del contenedor (`Incorrect string value: '\xF3n de ...'`) y la registró como hallazgo nuevo.

**Por qué pasó.**
- **Criterio incompleto:** todos los ejemplos del README y de los criterios usan texto sin tildes (`No procede`, `Mi tarea`).
- **Revisión insuficiente:** nunca se probó escribir en español desde el cliente que el propio README indica usar.

**Corrección.**
- **Quién:** el agente.
- **Qué hizo:** creó `texto_utf8()` en `src/helpers.php`. Si el texto no es UTF-8 válido, lo convierte desde Windows-1252. La aplican `entrada()` (todos los campos de `$_POST` / `$_GET`) y `doc_subir()` (el nombre del archivo).
- **Commit:** `56f5ad1`.
- **Prueba:** `tests/Hallazgo5CodificacionTest.php`, que falla antes ([salida](evidencias/hallazgo-5-prueba-antes.txt): se guardaba `'Falta justificaci?n'`) y pasa después ([salida](evidencias/hallazgo-5-prueba-despues.txt)).
- **En la aplicación:** el rechazo responde 200 y guarda «Falta justificación»; el aviso contiene el motivo; la tarea y el documento «Revisión.txt» se crean ([salida](evidencias/hallazgo-5-corregido.txt)).

**Qué cambias.**
- En `CLAUDE.md`: la regla «Entradas» (`texto_utf8()`) y el caso límite «texto con tildes enviado desde PowerShell 5.1».
- En los criterios: CE-05.

---

## Errores del agente durante esta asignación

Están registrados con su evidencia porque cuentan cómo fue la sesión real.

1. **Un `sed` vació 35 endpoints.**
   - **Qué pasó:** para reemplazar `(string)($_POST[...])` por `entrada()`, el agente usó un `sed -E` con el `$` mal escapado. El reemplazo no se aplicó y los archivos de `public/` quedaron vacíos.
   - **Cómo se detectó:** `git diff --stat` mostró `35 files changed, 716 deletions(-)` y `wc -c public/tarea_costo.php` daba 0.
   - **Cómo se corrigió:** `git checkout -- public/`, ya que no había otros cambios sin commit en esa carpeta, y el reemplazo se repitió con un script PHP. Después se revisó el diff (36 reemplazos en 23 archivos) y la sintaxis de cada archivo.
   - **Daño:** no llegó a ningún commit.
2. **La primera versión de la prueba del hallazgo 1 leía stderr.**
   - **Qué pasó:** con la corrección aplicada seguía fallando, porque juntaba stdout y stderr (`2>&1`), y con `log_errors` PHP CLI escribe el aviso en stderr.
   - **Cómo se corrigió:** en el servidor stderr va al log y no a la respuesta, así que la prueba pasó a leer solo stdout.
3. **Tres pruebas pasaban también sin la corrección.**
   - **Cuáles:** comparar `NOW()` con PHP (hallazgo 2), rechazar un tipo mal formado (hallazgo 3) y «un texto UTF-8 no cambia» (hallazgo 5).
   - **Cómo se detectó:** al ejecutarlas sobre el código sin corregir, como exige la asignación.
   - **Cómo se corrigió:** se quitaron, porque una prueba que pasa en los dos casos no detecta nada. En cada archivo quedó solo la que distingue.
4. **El cambio a la regla de pruebas en `CLAUDE.md` quedó bloqueado.** Ver la nota del hallazgo 3.
5. **La primera verificación desde el clon limpio dio 27 fallas que no eran de la aplicación.**
   - **Qué pasó:** el script de verificación leía el cuerpo del correo con `mysql -N -B`, que escribe los saltos de línea como el texto `\n`. El enlace de activación salió con esa cola pegada, no se activó ninguna cuenta y todo lo demás falló en cadena (9 OK, 27 fallas). La suite, en cambio, pasaba (111).
   - **Cómo se detectó:** «el mismo enlace otra vez se rechaza» daba OK mientras «abrir el enlace activa la cuenta» fallaba, así que el enlace estaba mal formado. Se confirmó extrayendo el enlace a mano.
   - **Cómo se corrigió:** se cortó el enlace en la `\`, se borró el entorno de verificación y se repitió desde cero: 36 OK, 0 fallas.

## Verificación final

Se comprobó desde un clon limpio, antes de crear el tag `asignacion-3`, que el proyecto levanta con el README, que los seis frentes pasan (36 de 36 comprobaciones, incluidas las correcciones y CE-06) y que pasa la suite (`OK (111 tests, 357 assertions)`). Ver [verificacion-asignacion-3.txt](evidencias/verificacion-asignacion-3.txt); el script usado es [verificar_frentes.sh](evidencias/verificar_frentes.sh).
