# Bitácora, Asignación 4 — Historial de auditoría

Agente: Claude Code (modelo Claude Opus 5.5), la misma sesión que en la Práctica 5 y la Asignación 3.
Fecha: 29 de noviembre de 2026. Todo el trabajo de esta asignación va después del tag `asignacion-3` (`3a96933`).

## Tarea delegada

**Qué le pedí** (instrucción textual, fragmento de la fase 2):

> Construye la Pieza 6 del Core: historial de auditoría, cumpliendo RF-AUD-01 a 07 y RD-06, 07, 09, 11, 12, 03. […] Atomicidad: el registro de auditoría se escribe en la MISMA transacción que el cambio […] Valor anterior/nuevo: JSON […] nunca contraseñas, hashes ni códigos de recuperación (filtro de campos sensibles centralizado y con prueba). RD-03: el Core define una interfaz (AuditLogger/AuditRecorder) y el módulo de negocio la usa […] Inmutabilidad (RF-AUD-06): sin ninguna operación de update/delete […] además triggers BEFORE UPDATE/BEFORE DELETE […] Consulta (RF-AUD-07): filtros por usuario, por entidad y por rango de fechas (el último día del rango DEBE quedar incluido: usa fecha_fin + 1 día con "<"). Solo Administrador […] Con paginación. […] Pantalla "Historial de auditoría" solo visible en el menú para Administrador […] botón "Ver cambios" que abre un modal con valor anterior vs. nuevo lado a lado, resaltando lo que cambió.

**Qué devolvió el agente:**

| Commit | Contenido |
|---|---|
| `9698644` | Tabla `auditoria` y triggers que rechazan `UPDATE` y `DELETE`. Interfaz `RegistroAuditoria` y su implementación `AuditoriaMysql`, que exige una transacción abierta. Filtro central de campos sensibles. Consulta con filtros y paginación. Endpoint `auditoria.php`, solo para Administrador. |
| `39f302b` | Auditoría de solicitudes (aprobar y rechazar), documentos (subir y eliminar), usuarios (rol, desactivar y reactivar) y contraseñas (restablecimiento iniciado por el Administrador o por el propio usuario), cada una en la transacción de su cambio. Tareas usa la interfaz del Core (RD-03). |
| `8961504` | `tests/AuditoriaTest.php`: 26 pruebas. |
| `6b2d076` | Panel web, entrada y salida, y la pantalla «Historial de auditoría» con Bootstrap 5. |
| commit del README | Sección «Auditoría» y lista de pruebas. |

**Decisiones de diseño** (detalle en el README, sección «Auditoría»):
- **Atomicidad:** el registro se escribe dentro de la transacción del cambio, y `registrar()` lanza una excepción si no hay transacción. Lo comprueba `test_atomicidad_si_el_registro_falla_el_cambio_no_queda`: si el registro falla, el cambio de rol se deshace.
- **Valores:** JSON con solo los campos relevantes. `{}` significa «no existía». Los restablecimientos guardan datos no secretos (intentos fallidos, bloqueo, sesiones abiertas) y `iniciado_por`, que se toma de `tokens.origen`.
- **RD-03:** `src/auditoria.php` no carga ni menciona ningún módulo. El negocio (`src/tareas.php`) llama a `aud_registro($db)->registrar(...)`.
- **Inmutabilidad:**
  - No hay ninguna función, endpoint ni pantalla que modifique o borre registros.
  - Los triggers responden `ERROR 1644 (45000)` ante un `UPDATE` o un `DELETE`.
  - La tabla no tiene clave foránea a `usuarios`, así que borrar un usuario no borra su historial.
- **RD-11:** `creado_en` usa la zona de `db()`, la misma de toda la aplicación (la corrección del hallazgo 2 de la Asignación 3).

## Errores del agente: cómo se detectaron y cómo se corrigieron

### Error 1 — Dejó una fila de prueba imborrable en el historial de la base de desarrollo

- **Qué hizo mal:** para comprobar el trigger de modificación ejecutó en la base de desarrollo (no en la de pruebas), en una sola línea y sin transacción: `UPDATE …; INSERT INTO auditoria … VALUES (1,'a','p','e',1,'{}','{}'); UPDATE … WHERE id>0`. El segundo `UPDATE` falló, como debía, pero el `INSERT` ya se había guardado.
- **Cómo se detectó:** la salida del comando (`ERROR 1644 … no se puede modificar`) y después la propia pantalla del historial, cuya primera fila muestra «a #1 · p · e #1».
- **Cómo se corrigió:** **no se borró**. Para quitarla habría que desactivar los triggers, que es justo lo que la auditoría debe impedir.
  - La fila queda documentada como basura de prueba: es de la base de desarrollo y no aparece en un clon limpio.
  - La lección quedó aplicada en las pruebas: `AuditoriaTest` comprueba los triggers solo en la base `gestor_tareas_test`.
- **Evidencia:** [a4-error-fila-de-prueba.txt](evidencias/a4-error-fila-de-prueba.txt). Ahí el intento de `DELETE` también responde `ERROR 1644`.

### Error 2 — La pantalla «Historial de auditoría» respondía 500

- **Qué hizo mal:** la página cargaba `src/auditoria.php` con `require`, y `src/admin.php` ya lo había cargado con `require_once`. Resultado: `PHP Fatal error: Cannot redeclare aud_registro()`.
- **Cómo se detectó:** al abrir la pantalla en el navegador integrado (HTTP 500, página en blanco) y leer el log del contenedor. La suite no lo detectó, porque las pruebas no cargan las páginas.
- **Cómo se corrigió:** `require_once` en las páginas nuevas. Después la pantalla respondió 200 con la tabla.
- **Evidencia:** [a4-error-pantalla-500.txt](evidencias/a4-error-pantalla-500.txt).
- **Nota:** el error no expuso nada al usuario gracias a la corrección del hallazgo 1 de la Asignación 3.

### Error 3 — El modal «Ver cambios» no resaltaba lo que cambió

- **Qué hizo mal:** marcaba la fila con una clase propia (`.cambio`), pero Bootstrap pinta el fondo de cada celda (`--bs-table-bg`) y tapa el de la fila.
- **Cómo se detectó:** en la captura del modal «Cambiar rol» la fila `rol` (`estandar` → `administrador`) no se veía resaltada.
- **Cómo se corrigió:** con la clase de Bootstrap `table-warning`. En la captura siguiente (restablecimiento por el Administrador), `credencial` e `iniciado_por` se ven resaltados y los campos que no cambiaron no.

### Error 4 — La paginación de la pantalla repetía siempre la misma página

- **Qué hizo mal:** `enlace_pagina()` unía los filtros con `+`, que conserva la `pagina` que ya venía en la URL en vez de reemplazarla.
- **Cómo se detectó:** revisando el código antes de probarlo en el navegador.
- **Cómo se corrigió:** `array_merge(...)`.

### Error 5 — Reemplazos que no se aplicaban por los finales de línea

- **Qué hizo mal:** al engancharle la auditoría a `src/recuperacion.php`, los patrones de reemplazo usaban `\n` y el archivo tiene CRLF.
- **Cómo se detectó:** el script de reemplazo comprueba cada cambio y se detuvo («NO aplicado») **antes** de escribir, así que el archivo no se dañó (`git diff` vacío).
- **Cómo se corrigió:** se repitió con un script que normaliza los saltos de línea y los restaura al final (8 reemplazos y la sintaxis comprobada).
- **De dónde viene la precaución:** el `sed` que en la Asignación 3 vació 35 endpoints.

## Verificación

- **Suite:** `php bin\probar.php` → `OK (137 tests, 527 assertions)`. La salida del clon limpio está en [verificacion-asignacion-4.txt](evidencias/verificacion-asignacion-4.txt).
- **Aplicación real:** se provocaron los ocho tipos de evento con `curl` (aprobar, rechazar, subir, eliminar, cambiar rol, desactivar, reactivar y los dos restablecimientos). Los registros 2 a 11 tienen todos sus campos y ninguno contiene contraseña, hash ni código.
- **Consulta:** un Estándar recibe 403 en `auditoria.php` y en la pantalla. Un filtro inválido da 422.
- **Persistencia:** la comprobación con `docker compose down` (sin `-v`) y `up -d` está en el archivo de verificación.

## Paralelo: un registro de auditoría frente a un commit de git

Datos reales ([a4-paralelo-registro-commit.txt](evidencias/a4-paralelo-registro-commit.txt)):
- **Registro de auditoría `id 6`:** `a3-admin@prueba.test` cambió el rol del usuario 22 de `estandar` a `administrador` el `2026-11-29 10:41:22`.
- **Commit `39f302b`:** el que agregó la auditoría de esos eventos.

| Concepto | Commit de git (`39f302b`) | Registro de auditoría (`id 6`) |
|---|---|---|
| **Autor (quién)** | `Author: FaustoJR26 <correo>`. Además distingue **committer** (quien lo aplicó) de **autor** (quien lo escribió), y la línea `Co-Authored-By` | `usuario_id = 19` y `usuario_correo = a3-admin@prueba.test`: solo quién actuó; no hay coautores |
| **Mensaje (qué y por qué)** | Texto libre: título y cuerpo que explican **por qué** se hizo el cambio | `accion = usuario.cambiar_rol`: un código fijo que dice **qué** se hizo, nunca por qué |
| **Fecha** | `AuthorDate` y `CommitDate`, con zona explícita (`-0400`) | `creado_en = 2026-11-29 10:41:22`, sin zona en el dato. Se sabe que es -04:00 por la regla RD-11 |
| **Identificador** | Hash SHA-1 de 40 caracteres (`39f302babd04…`), calculado a partir del contenido, el autor, la fecha y el **commit padre** | `id = 6`, autoincremental: no depende del contenido ni del registro anterior |
| **Qué cambió (diff)** | Diff de **texto** por líneas de 7 archivos (`+168 −51`), sin significado de campos | `valor_anterior = {"rol":"estandar"}` y `valor_nuevo = {"rol":"administrador"}`: cambio **estructurado** por campo |
| **Sobre qué objeto** | Rutas de archivos (`src/admin.php`, …) | `entidad = usuario`, `entidad_id = 22`: un registro concreto de la base, filtrable |

**Qué guarda el registro de auditoría que el commit no tiene:**
- el valor anterior y el nuevo de cada **campo** como datos consultables (filtrar «todos los cambios de rol del usuario 22» es una consulta, no un `git log -p` leído a mano);
- la entidad y el id del registro afectado;
- datos del contexto, como `iniciado_por` en un restablecimiento.

**Qué guarda el commit que el registro no tiene:**
- **Integridad encadenada:** cada hash depende del commit padre, así que alterar un commit viejo cambia todos los hashes siguientes y se nota. El registro de auditoría no tiene hash ni cadena. Lo protegen los triggers, pero alguien con permisos de administrador de la base podría desactivarlos y editar una fila sin dejar rastro.
- **Firma opcional** (`git commit -S`, GPG/SSH) que prueba quién lo creó. El registro solo dice quién estaba en la sesión.
- **El porqué** (mensaje libre) y la distinción autor/committer.
- **El contexto completo:** el estado de todo el proyecto en ese punto (el árbol), no solo el campo que cambió.

**Diferencia de inmutabilidad:**
- **git:** el historial local se puede reescribir (`rebase`, `--amend`), pero cualquier reescritura cambia los hashes y se detecta al compararlo con el remoto.
- **Historial de auditoría:** no se puede modificar desde la aplicación ni con un `UPDATE` o `DELETE` (triggers), pero no tiene forma de **probar** que no fue alterado.
- **Posible mejora:** guardar en cada registro el hash del registro anterior (cadena tipo git).
