# CLAUDE.md — Contexto para el agente

## Propósito del proyecto

Gestor de tareas por proyecto (Programación III, ITLA, 2026-C-3). API HTTP que responde JSON, con:

- **Control de acceso:** registro con activación por correo, sesión con token Bearer, roles `administrador` / `estandar`, recuperación y cambio de contraseña.
- **Gestión de permisos:** un Estándar solicita un permiso (`eliminar_tareas`) y un Administrador lo aprueba o rechaza. Máquina de estados en `src/estados_solicitud.php`.
- **Módulo de negocio, Tareas:** máquina de estados `pendiente → en_progreso → en_revision → completada` en `src/estados_tarea.php` (tabla en `docs/maquina-de-estados.md`), costo con conversión de moneda vía ExchangeRate-API.
- **Manejador de documentos:** subir, listar, descargar y eliminar (lógico); archivos en volumen Docker.
- **Cola de correos:** ninguna operación envía correo directamente; se encola en `correos_en_cola` y lo envía aparte `bin/enviar_correos.php`.

Trabajo actual (Práctica 5): **motor de notificaciones** (canal interno + correo por la cola), **cola de correos completa** (reintentos, estado fallido, consulta del Administrador) y **reportes con agregación**. Los criterios de aceptación están en `docs/criterios-notificaciones-reportes.md`: léelos antes de escribir código y cumple cada uno.

## Lenguaje y stack

- PHP 8.3 (imagen `php:8.3-apache`), sin framework. Apache sirve `public/`.
- MySQL 8.0, acceso con PDO (`pdo_mysql`). Conexión en `config/database.php`, función `db()`.
- PHPMailer incluido a mano en `vendor-manual/PHPMailer/`.
- PHPUnit (dependencia de desarrollo en `composer.json`).
- Docker Compose: servicios `app` (puerto 8085) y `db` (sin puerto publicado). Volúmenes con nombre `datos_db` y `datos_documentos`.
- Zona horaria: `America/Santo_Domingo` (en `src/helpers.php`).

## Cómo correrlo

```
copy .env.example .env
docker compose up --build
```

La aplicación responde en `http://localhost:8085`. Las tablas se crean solas con los scripts de `database/` montados en `/docker-entrypoint-initdb.d/` (solo la primera vez que se crea el volumen `datos_db`).

- Detener sin perder datos: `docker compose down` (nunca `-v`).
- Procesar la cola de correos: `docker compose exec app php bin/enviar_correos.php`
- Consultar MySQL (atajo de PowerShell definido en el README, sección «Contenedor»): `sql "SELECT ..."`

## Cómo probarlo

Suite PHPUnit, fuera de Docker, con XAMPP (MySQL en `localhost`, `root` sin contraseña):

```
php bin\probar.php
```

Crea la base `gestor_tareas_test`, importa `schema.sql`, `tareas.sql` y `permisos.sql`, y ejecuta `vendor/bin/phpunit`. Toda la suite existente tiene que seguir pasando. Si agregas un archivo SQL nuevo, añádelo también a la lista de `bin/probar.php`.

Pruebas manuales: los comandos `curl.exe` del README, con `$BASE`, `$TOKEN_E` y `$TOKEN_A`.

## Convenciones de código

- Todo en español: nombres de funciones, variables, tablas, columnas, mensajes y commits.
- `declare(strict_types=1);` en los archivos nuevos.
- Lógica en `src/<modulo>.php` como funciones con prefijo del módulo (`ses_`, `perm_`, `sol_`, `tarea_`, `doc_`, `rec_`, `adm_`). Para lo nuevo: `notif_` (notificaciones), `cola_` (cola de correos), `rep_` (reportes). Las funciones de servicio reciben `PDO $db` como primer parámetro para poder probarlas.
- Cada módulo declara su excepción (`class XxxError extends Exception {}`) cuyo código es el estado HTTP.
- Un archivo por operación en `public/` (`snake_case.php`). Estructura fija: validar método (405), `perm_exigir('<modulo>.<accion>')`, validar entrada (422), llamar al servicio, `ses_responder([...], codigo)`; `catch` de la excepción del módulo y `catch (Throwable)` que hace `error_log` y responde 500 genérico.
- Toda operación protegida se registra en `PERM_OPERACIONES` de `src/permisos.php` (único lugar donde se declara el rol exigido). Nada de chequeos de rol sueltos en `public/`.
- Códigos de respuesta: 401 sin sesión, 403 sin permiso, 404 no existe, 409 transición o estado inválido, 422 entrada inválida.
- SQL siempre con sentencias preparadas. Las agregaciones de los reportes se hacen en SQL (`GROUP BY`, `COUNT`, `SUM`, `AVG`), no en PHP sobre un listado completo.
- Correos: siempre `encolarCorreo()` de `src/cola.php`; nunca enviar dentro de la operación.
- Cambios de esquema en un archivo nuevo, `database/notificaciones.sql`, montado en `docker-compose.yml` como `05-notificaciones.sql`. Usa `CREATE TABLE IF NOT EXISTS` y `ALTER TABLE` para las columnas nuevas de `correos_en_cola`.
- Commits pequeños, en español, que citen el requisito (`RF-NOT-xx`, `RF-REP-xx`).
- Documenta en el README, secciones `Notificaciones` y `Reportes`, cómo provocar y comprobar cada criterio con `curl.exe` en PowerShell, siguiendo el estilo de las secciones existentes.

## Reglas agregadas tras la auditoría (Asignación 3)

Cada regla viene de un hallazgo de `docs/bitacora-asignacion-3.md`. Los criterios correspondientes están en `docs/criterios-notificaciones-reportes.md`, sección 5 (CE-01 a CE-06).

- **Entradas (hallazgos 1 y 5):** lee `$_POST` / `$_GET` solo con `entrada($_POST, 'campo')` de `src/helpers.php`. Nunca `(string)$_POST[...]`. `entrada()` devuelve `''` si el campo no es texto (el endpoint responde 422) y convierte a UTF-8 lo que llega en Windows-1252. Todo otro texto del cliente (por ejemplo el nombre de un archivo subido) pasa por `texto_utf8()`.
- **Errores (hallazgo 1):** ningún error de PHP llega a la respuesta. `src/helpers.php` apaga `display_errors` y el contenedor usa `php.ini-production`. No quites ninguna de las dos cosas.
- **Fechas (hallazgo 2):** usa siempre la conexión `db()`, que fija `time_zone` igual a PHP (America/Santo_Domingo). No asumas que el servidor MySQL está en la misma zona: en Docker está en UTC. No mezcles `date()` de PHP y `NOW()` de MySQL en una misma tabla sin pasar por `db()`.
- **Core y negocio (hallazgo 3, RD-03):** las piezas del Core (`src/notificaciones.php`, `src/cola.php`, `src/reportes.php`, auditoría y cualquier pieza nueva) no mencionan tareas ni ninguna entidad del negocio. El negocio publica sus avisos con `notif_emitir()` y un tipo propio, y sus reportes viven en archivos del negocio (`src/reportes_tareas.php`) usando las funciones genéricas del Core.
- **Casos límite que toda entrega debe probar (hallazgos 1, 2, 4 y 5), además de los criterios:**
  - cada campo enviado como arreglo (`campo[]=x`);
  - texto con tildes enviado desde PowerShell 5.1;
  - un registro creado después de las 20:00 hora local, contra el filtro de fechas;
  - la misma petición enviada dos veces, en secuencia y a la vez;
  - ningún Administrador activo;
  - un rango sin datos.
- **Verificación:** una prueba de regresión solo vale si falla sobre el código sin corregir; compruébalo (por ejemplo con `git stash`) antes de darla por buena. Antes de dar por cerrada una tarea, revisa las fechas que aparecen en las salidas: una diferencia de 4 h con la hora local es el hallazgo 2.

## Restricciones

- **Nunca leas, abras, imprimas ni modifiques `.env`** (ni `.env.respaldo`). Para saber qué variables existen, usa `.env.example` y el README.
- **Nunca escribas credenciales** (SMTP, base de datos, `EXCHANGE_API_KEY`, tokens) en código, `Dockerfile`, `docker-compose.yml`, `.env.example`, README, pruebas ni mensajes de commit. Se leen con `env()` desde variables de entorno.
- No toques:
  - `vendor-manual/` (PHPMailer), `vendor/`, `composer.lock`.
  - Las máquinas de estados `src/estados_tarea.php` y `src/estados_solicitud.php`, ni `docs/maquina-de-estados.md`.
  - Los scripts SQL existentes `database/schema.sql`, `tareas.sql`, `permisos.sql`, `documentos.sql` (los cambios van en `database/notificaciones.sql`).
  - Las pruebas existentes en `tests/` (puedes agregar archivos de prueba nuevos).
  - `docs/criterios-notificaciones-reportes.md` y este archivo: son la especificación, no se ajustan para que el código pase.
  - `docs/bitacora-asignacion-2.md`.
- Puedes modificar los servicios existentes (`src/solicitudes.php`, `src/tareas.php`, `src/cola.php`, `bin/enviar_correos.php`) solo para engancharles las notificaciones o completar la cola; no cambies su comportamiento actual ni sus respuestas.
- No ejecutes `docker compose down -v`, no borres volúmenes, no hagas `git push`, no crees ni muevas tags y no reescribas el historial sin que el usuario lo pida.
- Lo que funcionaba hasta la Práctica 4 (los seis frentes de la revisión acumulada) tiene que seguir funcionando.
