# Trazo — Gestor de tareas por proyecto (Práctica 5, Asignaciones 3 y 4)

> *Cada tarea en su lugar. Cada cambio, con firma.*

Programación III, ITLA, 2026-C-3. Stack: PHP 8, MySQL, PHPMailer (incluido en `vendor-manual/`), PHPUnit, Docker. Propiedad de Silverpro.

![Página de inicio de Trazo](docs/evidencias/capturas/landing-escritorio.png)

La identidad visual (nombre, logo, paleta, tipografía y la firma de Silverpro) está documentada en [docs/marca.md](docs/marca.md).

## Contenedor

Requisito: Docker Desktop. No hace falta instalar nada más.

```
git clone <URL-del-repositorio> gestor-tareas-proyectos
cd gestor-tareas-proyectos
git checkout practica-5
copy .env.example .env
docker compose up --build
```

La aplicación responde en **http://localhost:8085**. Solo la aplicación publica un puerto: la base de datos no es accesible desde fuera de la composición. Las tablas se crean solas la primera vez que arranca la base de datos, sin pasos manuales.

Detener el proyecto sin perder datos:

```
docker compose down
```

Volver a levantarlo (en segundo plano):

```
docker compose up -d
```

No uses `docker compose down -v`: la opción `-v` borra los volúmenes, y con ellos los documentos y la base de datos.

Los archivos de los documentos y los datos de MySQL viven en volúmenes con nombre, fuera de la imagen, y sobreviven a `docker compose down`.

### Atajo para consultar la base de datos

Varios ejemplos de este README consultan MySQL. En PowerShell, dentro de la carpeta del proyecto, define este atajo una vez por terminal:

```
function sql($q) { $q | docker compose exec -T db sh -c 'MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysql -t -u root gestor_tareas' }
```

Uso: `sql "SELECT id, correo, rol FROM usuarios"`

### Comprobar que los datos sobreviven

1. Inicia sesión y deja registrada una tarea (ver «Módulo de negocio»).
2. Ejecuta `docker compose down` (sin `-v`) y luego `docker compose up -d`.
3. Inicia sesión con el mismo usuario y vuelve a listar con `tareas.php`: el usuario y la tarea siguen ahí.

## API externa

- **API:** [ExchangeRate-API](https://www.exchangerate-api.com) (tasas de cambio). Exige una clave.
- **Operación que la usa:** `GET tarea_ver.php?id=ID&convertir=MONEDA`. Toma el costo de la tarea (guardado con `tarea_costo.php`) y lo convierte a la moneda pedida.
- **Variable de entorno:** `EXCHANGE_API_KEY`, definida en `.env` (que no se versiona). `.env.example` trae un valor de ejemplo.

Fijar el costo de una tarea (exige el permiso `tareas.costo`; `moneda` es opcional y por defecto es `USD`):

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A" -d "id=1" -d "costo=100" -d "moneda=USD" "$BASE/tarea_costo.php"
```

Ver la tarea con el costo convertido:

```
curl.exe -i -H "Authorization: Bearer $TOKEN_A" "$BASE/tarea_ver.php?id=1&convertir=DOP"
```

Respuesta real de la API externa para USD→DOP (sin la clave):

```json
{"result":"success","base_code":"USD","target_code":"DOP","conversion_rate":60.8336}
```

Si la clave no está definida, no es válida o la API no responde, `tarea_ver.php` sigue respondiendo 200 con `"costo_convertido":null` y un aviso, por ejemplo «El servicio de tasas de cambio no está configurado.» o «La clave del servicio de tasas de cambio no es válida.». El resto del proyecto sigue funcionando.

## Variables de entorno

Se leen del archivo `.env`, que está en `.gitignore` y nunca se sube. `.env.example` trae todas con un valor de ejemplo. Copiarlo a `.env` es el único paso previo para levantar el proyecto.

| Variable | Para qué sirve |
|---|---|
| `DB_HOST` | Servidor de MySQL (el nombre del servicio, `db`) |
| `DB_NAME` | Nombre de la base de datos (`gestor_tareas`) |
| `DB_USER` | Usuario de MySQL |
| `DB_PASS` | Contraseña de MySQL |
| `DB_ROOT_PASS` | Contraseña de root de MySQL dentro del contenedor |
| `APP_URL` | URL pública de la aplicación (`http://localhost:8085`), usada para armar el enlace de activación |
| `SMTP_HOST` | Servidor SMTP que envía los correos (vacío: los correos quedan en la cola) |
| `SMTP_PORT` | Puerto SMTP (587 usa STARTTLS, 465 usa SSL) |
| `SMTP_USER` | Usuario de la cuenta SMTP |
| `SMTP_PASS` | Contraseña de la cuenta SMTP (contraseña de aplicación) |
| `SMTP_FROM` | Dirección que aparece como remitente |
| `SMTP_VERIFY_SSL` | `true` por defecto. Solo en desarrollo, `false` si el entorno intercepta el tráfico SSL |
| `EXCHANGE_API_KEY` | Clave de ExchangeRate-API. Nunca va en el código, el Dockerfile, el compose ni `.env.example` |
| `SESION_HORAS` | Horas de vida de una sesión (entero de 1 a 720). Vacía o inválida: 12 |

## Cómo funciona el correo

Ninguna operación envía correo directamente. Registro, recuperación y restablecimiento forzado guardan el mensaje en la tabla `correos_en_cola` con estado `pendiente`. El servicio `correos` de `docker-compose.yml` ejecuta el enviador cada 30 segundos, así que el correo sale solo. Para ver qué hace:

```
docker compose logs -f correos
```

También se puede ejecutar a mano, por ejemplo para enviar un solo correo:

```
docker compose exec app php bin/enviar_correos.php
docker compose exec app php bin/enviar_correos.php --id=ID_CORREO
```

### Enviar con Gmail

1. Activa la verificación en dos pasos de la cuenta y crea una **contraseña de aplicación** en https://myaccount.google.com/apppasswords.
2. Escribe en tu `.env` (nunca en un archivo versionado): `SMTP_HOST=smtp.gmail.com`, `SMTP_PORT=587`, `SMTP_USER` y `SMTP_FROM` con tu dirección de Gmail, y `SMTP_PASS` con la contraseña de aplicación.
3. Recrea los contenedores para que lean el `.env` nuevo (`restart` no basta): `docker compose up -d`.
4. Registra un usuario y revisa `docker compose logs correos`: en menos de 30 segundos aparece `Correo N: enviado a ...`.

Si no hay SMTP disponible (`SMTP_HOST` vacío), el enlace de activación se lee en la columna `cuerpo` de la tabla `correos_en_cola`:

```
sql "SELECT cuerpo FROM correos_en_cola WHERE asunto LIKE '%ctiv%' ORDER BY id DESC LIMIT 1\G"
```

Abre ese enlace en el navegador (o con `curl.exe -i "<enlace>"`) para activar la cuenta.

Si `SMTP_HOST` está vacío, el enviador avisa y no toca la cola. Cada correo se reintenta como máximo **3 veces**; después queda `fallido` con su último error. Ejecutarlo dos veces no duplica envíos. Detalles en «Notificaciones», apartado «Cola de correos».

## Interfaz web

Toda la aplicación se usa también desde el navegador, sin `curl`. Entra en **http://localhost:8085**: sin sesión se ve la página de inicio de Trazo, con botones para iniciar sesión y registrarse; con sesión, la raíz lleva al panel. Las pantallas llaman a los mismos servicios que los endpoints JSON, con los mismos permisos de `PERM_OPERACIONES`: el menú solo muestra lo que el usuario puede usar y una pantalla sin permiso responde 403. Los formularios llevan un token CSRF ligado a la sesión y, después de cada acción, la pantalla muestra un aviso con el resultado o el error.

| Pantalla | Ruta | Quién | Qué se hace |
|---|---|---|---|
| Página de inicio | `/` (`index.php`) | Todos | Presentación de Trazo; con sesión redirige al panel |
| Entrar | `/entrar.php` | Todos | Iniciar sesión |
| Crear cuenta | `/registro.php` | Todos | Registro de una cuenta Estándar; se activa con el enlace del correo |
| Reenviar activación | `/reenviar.php` | Todos | Nuevo enlace de activación |
| Olvidé mi contraseña | `/olvide_contrasena.php` y `/nueva_contrasena.php` | Todos | Pedir el código y definir la contraseña nueva con él |
| Inicio | `/panel.php` | Con sesión | Resumen (tareas, en revisión, avisos sin leer, solicitudes, documentos) y accesos rápidos |
| Tareas | `/gestion_tareas.php` | Con sesión | Crear tareas y listarlas por estado (el Estándar ve las suyas; el Administrador, todas) |
| Detalle de tarea | `/tarea_detalle.php?id=N` | Dueño o Administrador | Cambiar el estado (solo las transiciones permitidas a su rol), fijar el costo, convertirlo a otra moneda y eliminar la tarea (con el permiso `eliminar_tareas`) |
| Solicitudes | `/gestion_solicitudes.php` | Con sesión | Pedir el permiso `eliminar_tareas` y ver las propias; el Administrador aprueba o rechaza (con motivo) las pendientes |
| Documentos | `/gestion_documentos.php` | Con sesión | Subir, descargar y eliminar documentos |
| Notificaciones | `/mis_notificaciones.php` | Con sesión | Avisos leídos y no leídos, marcar como leídos, activar o desactivar el aviso por correo |
| Reportes | `/ver_reportes.php` | Con sesión | Los dos reportes con rango de fechas (el Estándar ve solo lo suyo) |
| Mi cuenta | `/mi_cuenta.php` | Con sesión | Cambiar la propia contraseña |
| Usuarios | `/gestion_usuarios.php` | Administrador | Crear usuarios Administrador o Estándar, cambiar el rol, activar cuentas pendientes, desactivar, reactivar y forzar el restablecimiento de contraseña |
| Cola de correos | `/ver_cola_correos.php` | Administrador | Estado, intentos y último error de cada correo |
| Historial de auditoría | `/historial_auditoria.php` | Administrador | Ver sección «Auditoría» |

### Crear usuarios Administrador y Estándar desde la web

1. Entra con un Administrador. Si todavía no hay ninguno, crea el primero con los datos de ejemplo (abajo) o con el paso «Primer Administrador» de «Cómo provocar cada criterio».
2. Menú **Administración → Usuarios → Nuevo usuario**: correo, contraseña inicial y rol (**Estándar** o **Administrador**).
3. La cuenta queda **activa de inmediato**, sin enlace de activación, porque la crea un Administrador. El alta queda en el historial como `usuario.crear`.

Una cuenta creada desde «Crear cuenta» queda pendiente hasta que se abre el enlace del correo. Si el correo no llega, un Administrador la activa en **Usuarios → Acciones → Activar cuenta** (queda en el historial como `usuario.activar`).

### Datos de ejemplo

`bin/datos_ejemplo.php` crea cuatro usuarios con la contraseña `Demo12345` (`demo-admin@ejemplo.test`, Administrador; `demo-ana@ejemplo.test`, `demo-beto@ejemplo.test` y `demo-carla@ejemplo.test`, Estándar) y provoca, por los endpoints reales, un evento de cada tipo para el historial de auditoría. Se puede ejecutar varias veces:

```
docker compose exec app php bin/datos_ejemplo.php
```

## Cómo provocar cada criterio

En PowerShell, define primero estas variables. Los tokens salen de `login.php` (campo `token`). Cambia los correos por los tuyos.

```
$BASE = "http://localhost:8085"
$TOKEN = "token-de-cualquier-usuario"
$TOKEN_E = "token-de-un-usuario-estandar"
$TOKEN_A = "token-de-un-administrador"
```

### Primer Administrador

Todo usuario nace como Estándar e inactivo. Para tener un Administrador: regístrate, activa la cuenta (ver más abajo) y súbela de rol en MySQL:

```
sql "UPDATE usuarios SET rol='administrador' WHERE correo='admin@ejemplo.com'"
```

### Registro y activación (RF-CA-01, 02, 14, 15, 16, 17)

Registrar un usuario (queda inactivo y el correo queda en la cola):

```
curl.exe -i -X POST -d "correo=ana@ejemplo.com" -d "password=Clave1234" "$BASE/registro.php"
```

Correo duplicado: repite el mismo comando, se rechaza.

Contraseña corta o sin números (5 caracteres): se rechaza con mensaje.

```
curl.exe -i -X POST -d "correo=otra@ejemplo.com" -d "password=ab1cd" "$BASE/registro.php"
```

Correo mal formado: se rechaza con mensaje.

```
curl.exe -i -X POST -d "correo=no-es-correo" -d "password=Clave1234" "$BASE/registro.php"
```

Iniciar sesión antes de activar: responde 403, «La cuenta no está activa».

```
curl.exe -i -X POST -d "correo=ana@ejemplo.com" -d "password=Clave1234" "$BASE/login.php"
```

Enviar el correo de activación y abrir el enlace que llega (o leerlo de la cola, ver «Cómo funciona el correo»):

```
docker compose exec app php bin/enviar_correos.php
```

Abrir el enlace una segunda vez, o después de vencido, se rechaza y el estado no cambia.

Reenviar el enlace. La respuesta es idéntica exista o no el correo, y el reenvío invalida el enlace anterior:

```
curl.exe -i -X POST -d "correo=ana@ejemplo.com" "$BASE/reenviar.php"
curl.exe -i -X POST -d "correo=noexiste@ejemplo.com" "$BASE/reenviar.php"
```

Contraseña guardada con hash y sal (RF-CA-02): el valor no coincide con la contraseña. Registra dos usuarios con la misma contraseña y compara:

```
sql "SELECT correo, password_hash FROM usuarios"
```

### Sesión (RF-CA-03, 07, 18, 19)

Iniciar sesión. La respuesta trae el campo `token`:

```
curl.exe -i -X POST -d "correo=ana@ejemplo.com" -d "password=Clave1234" "$BASE/login.php"
```

Contraseña incorrecta y correo inexistente: los dos devuelven 401 con el mismo mensaje.

```
curl.exe -i -X POST -d "correo=ana@ejemplo.com" -d "password=Incorrecta1" "$BASE/login.php"
curl.exe -i -X POST -d "correo=noexiste@ejemplo.com" -d "password=Incorrecta1" "$BASE/login.php"
```

Consultar el usuario autenticado. Sin cabecera se rechaza:

```
curl.exe -i -H "Authorization: Bearer $TOKEN" "$BASE/yo.php"
curl.exe -i "$BASE/yo.php"
```

Vencimiento: una sesión deja de servir (401) 12 horas después de iniciada, o las que indique `SESION_HORAS`.

Bloqueo: falla cinco veces seguidas con la contraseña incorrecta. El sexto intento, aun con la contraseña correcta, responde 423 durante 15 minutos. Un inicio de sesión correcto pone el contador en cero.

Cerrar sesión. Después, la misma credencial se rechaza:

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN" "$BASE/logout.php"
curl.exe -i -H "Authorization: Bearer $TOKEN" "$BASE/yo.php"
```

### Roles y administración (RF-CA-04, 05, 06, 08, 20, 21)

La exigencia de rol de cada operación está en un solo lugar: `src/permisos.php`, constante `PERM_OPERACIONES`. El rechazo ocurre en el servidor, aunque la petición se construya a mano.

Con el token de un usuario Estándar, todas estas se rechazan:

```
curl.exe -i -H "Authorization: Bearer $TOKEN_E" "$BASE/usuarios.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -d "id=1" -d "rol=administrador" "$BASE/usuario_rol.php"
```

Con el token de un Administrador:

```
curl.exe -i -H "Authorization: Bearer $TOKEN_A" "$BASE/usuarios.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A" -d "id=2" -d "rol=administrador" "$BASE/usuario_rol.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A" -d "id=2" -d "accion=desactivar" "$BASE/usuario_estado.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A" -d "id=2" -d "accion=reactivar" "$BASE/usuario_estado.php"
```

Valores de `rol`: `administrador` o `estandar`. Valores de `accion`: `desactivar` o `reactivar`.

- Un usuario desactivado no inicia sesión y su sesión abierta deja de servir (probar con `yo.php`).
- Un Administrador no puede desactivarse a sí mismo: usa su propio id en `usuario_estado.php`.
- El listado nunca incluye hashes ni tokens.

### Contraseñas (RF-CA-09 a 13, 22)

Recuperación. La respuesta es idéntica exista o no el correo:

```
curl.exe -i -X POST -d "correo=ana@ejemplo.com" "$BASE/recuperar.php"
curl.exe -i -X POST -d "correo=noexiste@ejemplo.com" "$BASE/recuperar.php"
```

Ejecuta `docker compose exec app php bin/enviar_correos.php` (o lee el código en `correos_en_cola`). Úsalo para definir la contraseña nueva:

```
curl.exe -i -X POST -d "codigo=CODIGO" -d "password=Nueva12345" "$BASE/restablecer.php"
```

- Usar el código una segunda vez, o vencido, se rechaza y la contraseña no cambia.
- La contraseña vieja ya no inicia sesión; la nueva sí.
- Una credencial emitida antes del cambio se rechaza.

Restablecimiento forzado por un Administrador (el usuario recibe el código por la cola):

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A" -d "id=2" "$BASE/usuario_reset.php"
```

Cambio de contraseña con sesión. Con la actual incorrecta se rechaza:

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN" -d "actual=Incorrecta1" -d "nueva=Nueva12345" "$BASE/cambiar_password.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN" -d "actual=Clave1234" -d "nueva=Nueva12345" "$BASE/cambiar_password.php"
```

### Correo por cola (RF-NOT-08, 09, 12, 13)

La versión completa (reintentos, estado fallido y consulta del Administrador) está en «Notificaciones», apartado «Cola de correos».

1. Registra un usuario: la operación termina bien, aunque no haya SMTP.
2. Comprueba que el correo quedó pendiente:

```
sql "SELECT id, destinatario, estado FROM correos_en_cola"
```

3. Con un SMTP válido en `.env`, recrea la aplicación y ejecuta el enviador dos veces. El correo se entrega una sola vez:

```
docker compose up -d --force-recreate app
docker compose exec app php bin/enviar_correos.php
docker compose exec app php bin/enviar_correos.php
```

### Reinicio de la aplicación (RD-09)

Los usuarios, las solicitudes y las tareas viven en MySQL, dentro de un volumen. Ejecuta `docker compose down` (sin `-v`), luego `docker compose up -d`, y vuelve a listarlos (`usuarios.php`, `tareas.php`, `solicitudes.php`).

## Gestión de permisos (RF-GP-01 a 07)

Un usuario Estándar solicita el permiso `eliminar_tareas`; un Administrador lo aprueba o rechaza. Transiciones: Pendiente → Aprobada → Aplicada y Pendiente → Rechazada, declaradas en `src/estados_solicitud.php`. Las solicitudes de los ejemplos se numeran 1, 2, 3 en una base limpia.

**RF-GP-01.** Crear solicitud (nace pendiente):

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -d "permiso=eliminar_tareas" "$BASE/solicitud_crear.php"
```

**RF-GP-02.** El Administrador lista las pendientes; el Estándar recibe 200 con solo sus propias solicitudes:

```
curl.exe -i -H "Authorization: Bearer $TOKEN_A" "$BASE/solicitudes.php"
curl.exe -i -H "Authorization: Bearer $TOKEN_E" "$BASE/solicitudes.php"
```

**RF-GP-03 y 05.** Aprobar. Antes de aprobar el Estándar no puede eliminar (403); después pasa el chequeo de permiso (200 si la tarea existe, 404 si no):

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -d "id=1" "$BASE/tarea_eliminar.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A" -d "id=1" "$BASE/solicitud_aprobar.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -d "id=1" "$BASE/tarea_eliminar.php"
sql "SELECT id, estado, resuelto_por, resuelto_en FROM solicitudes_permiso"
```

**RF-GP-04.** Rechazar. Sin motivo responde 422; con motivo se completa:

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -d "permiso=eliminar_tareas" "$BASE/solicitud_crear.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A" -d "id=2" "$BASE/solicitud_rechazar.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A" -d "id=2" -d "motivo=No procede" "$BASE/solicitud_rechazar.php"
```

**RF-GP-06.** Aprobar dos veces responde 409 y el estado no cambia. Aprobar una rechazada también:

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A" -d "id=1" "$BASE/solicitud_aprobar.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A" -d "id=2" "$BASE/solicitud_aprobar.php"
```

**RF-GP-07.** El Administrador crea su propia solicitud e intenta aprobarla (403):

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A" -d "permiso=eliminar_tareas" "$BASE/solicitud_crear.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A" -d "id=3" "$BASE/solicitud_aprobar.php"
```

**RD-09.** Ejecuta `docker compose down` (sin `-v`) y `docker compose up -d`, y vuelve a listar con `solicitudes.php`: las solicitudes siguen ahí.

## Módulo de negocio: Tareas (RF-NEG-02 a 06, 09)

La entidad central es `tareas` (`database/tareas.sql`). Los estados, las transiciones permitidas, las prohibidas y el estado terminal están declarados en un solo lugar: `src/estados_tarea.php`. La tabla de transiciones está en `docs/maquina-de-estados.md`. La lógica vive en `src/tareas.php` y no depende de la máquina de estados de Gestión de permisos (`src/estados_solicitud.php`). Cada cambio de estado se resuelve en un solo punto: la función `tarea_mover`.

Todas las operaciones exigen sesión válida (se rechazan con 401 sin ella) y están declaradas en `PERM_OPERACIONES` de `src/permisos.php`. Las variables `$BASE`, `$TOKEN_E` y `$TOKEN_A` son las definidas arriba.

### Cómo provocar cada funcionalidad

**1. Crear tarea** (nace pendiente). Sin título responde 422:

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -d "titulo=Mi tarea" "$BASE/tarea_crear.php"
```

**2. Listar tareas** (el Estándar ve las suyas; el Administrador, todas):

```
curl.exe -i -H "Authorization: Bearer $TOKEN_E" "$BASE/tareas.php"
```

**3. Ver una tarea.** Un id que no existe responde 404:

```
curl.exe -i -H "Authorization: Bearer $TOKEN_E" "$BASE/tarea_ver.php?id=1"
```

**4. Cambiar el estado.** Transición permitida (200):

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -d "id=1" -d "estado=en_progreso" "$BASE/tarea_estado.php"
```

Transición prohibida (409, el estado no cambia): con una tarea nueva en `pendiente` (por ejemplo la 2), intenta completarla:

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -d "id=2" -d "estado=completada" "$BASE/tarea_estado.php"
```

Condición de la transición: un Estándar no puede completar una tarea en `en_revision` (409); un Administrador sí:

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -d "id=1" -d "estado=en_revision" "$BASE/tarea_estado.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -d "id=1" -d "estado=completada" "$BASE/tarea_estado.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A" -d "id=1" -d "estado=completada" "$BASE/tarea_estado.php"
```

Estado terminal: la tarea 1 ya está `completada`. Intenta moverla a cualquier estado; responde 409 siempre y el estado no cambia:

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A" -d "id=1" -d "estado=en_progreso" "$BASE/tarea_estado.php"
```

**5. Eliminar tarea** (exige el permiso `eliminar_tareas` de Gestión de permisos). Sin el permiso aprobado responde 403:

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -d "id=1" "$BASE/tarea_eliminar.php"
```

Para obtenerlo: el Estándar crea la solicitud (`solicitud_crear.php`), un Administrador la aprueba (`solicitud_aprobar.php`) y entonces la eliminación responde 200 (o 404 si la tarea no existe).

**6. Costo y conversión de moneda** (usa la API externa, ver sección «API externa»):

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A" -d "id=2" -d "costo=100" -d "moneda=USD" "$BASE/tarea_costo.php"
curl.exe -i -H "Authorization: Bearer $TOKEN_A" "$BASE/tarea_ver.php?id=2&convertir=DOP"
```
## Manejador de documentos (RF-DOC-01 a 05)

Todas las operaciones exigen sesión válida (401 sin ella) y están declaradas en `PERM_OPERACIONES` de `src/permisos.php`. El rechazo ocurre en el servidor. La lógica vive en `src/documentos.php`. Los archivos se guardan en un volumen con nombre, fuera de la imagen, y los registros en MySQL, que tiene su propio volumen.

Crea un archivo de prueba y uno vacío:

```
Set-Content -Path prueba.txt -Value "Contenido de prueba"
New-Item -ItemType File -Path vacio.txt -Force
```

`$TOKEN` es el del dueño del documento y `$TOKEN_E2` el de otro usuario Estándar.

**RF-DOC-01. Subir** (el campo se llama `archivo`). Responde 201 con nombre, tipo, tamaño, fecha y quién lo subió:

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN" -F "archivo=@prueba.txt" "$BASE/documento_subir.php"
sql "SELECT * FROM documentos"
```

Archivo ausente o vacío (RD-07): rechazo controlado, sin excepción sin manejar:

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN" "$BASE/documento_subir.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN" -F "archivo=@vacio.txt" "$BASE/documento_subir.php"
```

Sin sesión se rechaza:

```
curl.exe -i -X POST -F "archivo=@prueba.txt" "$BASE/documento_subir.php"
```

**RF-DOC-02. Listar.** El Estándar ve solo los suyos y sin eliminados; el Administrador ve los de todos:

```
curl.exe -i -H "Authorization: Bearer $TOKEN" "$BASE/documentos.php"
curl.exe -i -H "Authorization: Bearer $TOKEN_E2" "$BASE/documentos.php"
curl.exe -i -H "Authorization: Bearer $TOKEN_A" "$BASE/documentos.php"
```

**RF-DOC-03. Descargar.** El dueño y el Administrador lo logran (200); otro usuario Estándar recibe un rechazo:

```
curl.exe -i -H "Authorization: Bearer $TOKEN" -o descargado.txt "$BASE/documento_descargar.php?id=1"
Get-Content descargado.txt
curl.exe -i -H "Authorization: Bearer $TOKEN_E2" "$BASE/documento_descargar.php?id=1"
```

**RF-DOC-04. Eliminar de forma lógica.** Otro usuario Estándar es rechazado y el documento sigue ahí:

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E2" -d "id=1" "$BASE/documento_eliminar.php"
```

El dueño lo elimina (200). Deja de aparecer en el listado, pero el registro sigue en la base de datos con `eliminado_en` lleno:

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN" -d "id=1" "$BASE/documento_eliminar.php"
curl.exe -i -H "Authorization: Bearer $TOKEN" "$BASE/documentos.php"
sql "SELECT id, nombre, eliminado_en FROM documentos"
```

**RF-DOC-05. Persistencia.** Con un documento subido y sin eliminar, ejecuta `docker compose down` (sin `-v`) y `docker compose up -d`. Después inicia sesión de nuevo con el mismo usuario, lista con `documentos.php` y descarga el documento: sigue ahí.

## Notificaciones

Toda notificación llega por dos canales: una fila en la bandeja interna (tabla `notificaciones`) y un correo que se **encola** en `correos_en_cola` (sale cuando se ejecuta el enviador, ver «Cómo funciona el correo»). El aviso y su correo se guardan en la misma transacción que el evento: si la operación se rechaza, no queda ninguno. La lógica vive en `src/notificaciones.php`; las tablas, en `database/notificaciones.sql`. Las tres operaciones exigen sesión válida (401 sin ella) y están en `PERM_OPERACIONES`.

Si tu volumen de MySQL se creó antes de esta versión, las tablas nuevas no existen todavía (los scripts de inicio solo corren con un volumen vacío). Créalas sin borrar datos:

```
Get-Content database\notificaciones.sql -Raw | docker compose exec -T db sh -c 'MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysql -u root gestor_tareas'
```

Las variables son las de «Cómo provocar cada criterio». `$TOKEN_A2` es el de un segundo Administrador.

**Resumen:**

- **Cómo provocar cada evento:** ver «Eventos que notifican» (crear, aprobar y rechazar una solicitud; mover una tarea a `en_revision`).
- **Cómo ejecutar el procesador de la cola:** `docker compose exec app php bin/enviar_correos.php` (ver «Cola de correos»).
- **Cómo provocar un fallo de envío:** `docker compose exec -e SMTP_HOST=127.0.0.1 -e SMTP_PORT=2525 app php bin/enviar_correos.php --id=ID_CORREO` (servidor de correo apagado; ver «Cola de correos»).
- **Máximo de intentos: 3.** Al tercer fallo el correo queda `fallido` con su último error.

### Eventos que notifican

| Evento | Quién recibe | Tipo |
|---|---|---|
| Un usuario crea una solicitud de permiso (RF-NOT-01) | Todos los Administradores activos, menos el que la creó | `solicitud_creada` |
| Un Administrador aprueba una solicitud (RF-NOT-02) | El solicitante | `solicitud_aprobada` |
| Un Administrador rechaza una solicitud (RF-NOT-02) | El solicitante, con el motivo | `solicitud_rechazada` |
| Una tarea pasa a `en_revision` (RF-NOT-03, evento del negocio) | Todos los Administradores activos, menos quien la movió | `tarea_en_revision` |

**RF-NOT-01.** El Estándar crea una solicitud; cada Administrador activo tiene una notificación nueva sin leer y el Estándar ninguna:

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -d "permiso=eliminar_tareas" "$BASE/solicitud_crear.php"
curl.exe -i -H "Authorization: Bearer $TOKEN_A" "$BASE/notificaciones.php"
curl.exe -i -H "Authorization: Bearer $TOKEN_E" "$BASE/notificaciones.php"
sql "SELECT usuario_id, tipo, leida FROM notificaciones"
```

**RF-NOT-02.** Aprobar o rechazar (usa el id que devolvió la solicitud). El solicitante ve el resultado y, si se rechaza, el motivo:

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A" -d "id=ID" -d "motivo=No procede" "$BASE/solicitud_rechazar.php"
curl.exe -i -H "Authorization: Bearer $TOKEN_E" "$BASE/notificaciones.php"
```

**RF-NOT-03. Evento del negocio: tarea enviada a revisión.** Cuando el trabajo de una tarea termina y pasa a `en_revision`, los Administradores reciben el aviso de que tienen una revisión pendiente (solo ellos pueden completarla). Una transición rechazada (409) no notifica.

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -d "titulo=Informe mensual" "$BASE/tarea_crear.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -d "id=ID_TAREA" -d "estado=en_progreso" "$BASE/tarea_estado.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -d "id=ID_TAREA" -d "estado=en_revision" "$BASE/tarea_estado.php"
curl.exe -i -H "Authorization: Bearer $TOKEN_A" "$BASE/notificaciones.php?leida=0"
```

### Consultar y marcar (RF-NOT-04, 05)

Cada usuario ve solo las suyas; `leida` indica si ya la leyó. Filtro opcional `?leida=0` (sin leer) o `?leida=1` (leídas):

```
curl.exe -i -H "Authorization: Bearer $TOKEN_E" "$BASE/notificaciones.php"
curl.exe -i -H "Authorization: Bearer $TOKEN_E" "$BASE/notificaciones.php?leida=0"
```

Marcar como leída una propia (200). Repetirlo no da error:

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -d "id=ID_NOTIF" "$BASE/notificacion_leer.php"
```

Marcar la de otro usuario responde 404 y la notificación sigue sin leer. Sin sesión, las tres operaciones responden 401:

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A" -d "id=ID_NOTIF_DEL_ESTANDAR" "$BASE/notificacion_leer.php"
curl.exe -i "$BASE/notificaciones.php"
```

### Dos canales y desactivar el correo (RF-NOT-06, 07)

Con el canal de correo activo (por defecto), cada notificación encola un correo para su destinatario:

```
sql "SELECT id, destinatario, asunto, estado FROM correos_en_cola ORDER BY id DESC LIMIT 5"
```

Ver y cambiar la preferencia (`correo=0` desactiva, `correo=1` activa). La bandeja interna no se puede desactivar:

```
curl.exe -i -H "Authorization: Bearer $TOKEN_A2" "$BASE/notificaciones_preferencias.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A2" -d "correo=0" "$BASE/notificaciones_preferencias.php"
```

Con el correo desactivado, crea otra solicitud con el Estándar: el segundo Administrador tiene la notificación en `notificaciones.php`, pero no se encola ningún correo para él (el primer Administrador sí recibe el suyo). Los correos de activación y de recuperación de contraseña no dependen de esta preferencia.

### Cola de correos (RF-NOT-08 a 13)

Ninguna operación envía correo: lo deja en `correos_en_cola` con estado `pendiente` y `intentos = 0`, y termina aunque el servidor de correo no responda (RF-NOT-08). Un proceso aparte, `bin/enviar_correos.php`, toma los pendientes y los envía (RF-NOT-09). La lógica vive en `cola_procesar` de `src/cola.php`.

**Máximo de intentos: 3** (constante `COLA_MAX_INTENTOS` en `src/cola.php`). Cada intento suma 1 a `intentos` y guarda `ultimo_intento_en`. Si el envío falla, se guarda el mensaje en `ultimo_error` y el correo vuelve a `pendiente`; al tercer fallo queda `fallido` y no se vuelve a intentar ni se borra (RF-NOT-10). Un correo enviado pasa a `enviado` con `enviado_en` y nunca se vuelve a tomar (RF-NOT-12).

| Columna | Qué guarda |
|---|---|
| `estado` | `pendiente`, `enviado` o `fallido` |
| `intentos` | Intentos de envío realizados (máximo 3) |
| `creado_en`, `ultimo_intento_en`, `enviado_en` | Cuándo se encoló, cuándo se intentó por última vez y cuándo salió |
| `ultimo_error` | Mensaje del último fallo (queda aunque un reintento posterior salga bien) |

**Ejecutar el procesador** (todos los pendientes, o uno solo con `--id`):

```
docker compose exec app php bin/enviar_correos.php
docker compose exec app php bin/enviar_correos.php --id=ID_CORREO
```

Si `SMTP_HOST` está vacío (como en `.env.example`), el procesador avisa «SMTP_HOST no está definido» y no toca la cola: los correos siguen pendientes y el enlace de activación se lee en la base (ver «Cómo funciona el correo»).

**Provocar un fallo de envío (servidor de correo apagado).** Apunta el procesador, solo para esa ejecución, a un puerto donde no escucha ningún servidor. No hace falta tocar `.env`. Toma el id de un correo pendiente y ejecuta el mismo comando cuatro veces:

```
sql "SELECT id, destinatario, estado, intentos FROM correos_en_cola WHERE estado='pendiente' ORDER BY id DESC LIMIT 5"
docker compose exec -e SMTP_HOST=127.0.0.1 -e SMTP_PORT=2525 app php bin/enviar_correos.php --id=ID_CORREO
sql "SELECT id, estado, intentos, ultimo_intento_en, ultimo_error FROM correos_en_cola WHERE id=ID_CORREO"
```

Resultado esperado: tras la 1.ª y la 2.ª ejecución, `pendiente` con `intentos` 1 y 2; tras la 3.ª, `fallido` con `intentos = 3`; la 4.ª no hace nada. En todas, `ultimo_error` dice `SMTP Error: Could not connect to SMTP host. Failed to connect to server`. Sin `--id`, el mismo comando lleva al fallo a todos los pendientes.

**Consultar la cola (RF-NOT-11).** Solo el Administrador (el Estándar recibe 403; sin sesión, 401). Filtro opcional `?estado=pendiente|enviado|fallido`. La respuesta trae `max_intentos`, un resumen por estado y, por cada correo, destinatario, asunto, estado, intentos, fechas y último error. No incluye el cuerpo, que lleva enlaces de activación y códigos de recuperación:

```
curl.exe -i -H "Authorization: Bearer $TOKEN_A" "$BASE/correos_cola.php"
curl.exe -i -H "Authorization: Bearer $TOKEN_A" "$BASE/correos_cola.php?estado=fallido"
curl.exe -i -H "Authorization: Bearer $TOKEN_E" "$BASE/correos_cola.php"
```

**Sin duplicados (RF-NOT-12).** Cada correo se reclama con una sola sentencia `UPDATE ... WHERE estado = 'pendiente'` antes de enviarlo, así que dos ejecuciones seguidas (o simultáneas) no lo envían dos veces. Con un SMTP válido en `.env`, ejecuta el procesador dos veces: la segunda informa `Enviados: 0`. Único caso límite: si el proceso muere justo después de que el servidor acepta el correo y antes de marcarlo `enviado`, el correo se puede volver a tomar pasados 10 minutos.

**Credenciales (RF-NOT-13).** `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS` y `SMTP_FROM` solo se leen de variables de entorno (`.env`, que no se versiona). En `.env.example` van vacías.

## Reportes

Dos reportes con agregación hecha en MySQL (`GROUP BY`, `COUNT`, `SUM`): devuelven valores agrupados, no el listado de registros. La lógica vive en `src/reportes.php`. Los dos:

- exigen sesión válida (401 sin ella) y están en `PERM_OPERACIONES`;
- exigen un rango de fechas `desde` y `hasta` con formato `AAAA-MM-DD`, **ambas incluidas**, sobre la fecha de creación del registro. Sin alguna de ellas, con una fecha que no existe o con `desde` posterior a `hasta` responden 422. Un rango sin datos responde 200 con `filas` vacío;
- respetan el rol: el Administrador ve los datos de todos; un Estándar, solo los suyos. El alcance sale de la sesión: ningún parámetro (`usuario_id`, `solicitante_id`…) permite pedir datos de otro usuario;
- traen `registros_resumidos`, el total de registros del rango, para comparar con la cantidad de filas.

### Reporte del Core: solicitudes de permiso por mes y estado (RF-REP-01)

Cuántas solicitudes de permiso se crearon en cada mes del rango, por estado. Cada fila es `{periodo: "AAAA-MM", estado, total}`; `por_estado` trae los totales del rango completo. Las solicitudes aprobadas aparecen como `aplicada`: al aprobarlas, el permiso se aplica en la misma operación.

```
curl.exe -i -H "Authorization: Bearer $TOKEN_A" "$BASE/reporte_solicitudes.php?desde=2026-11-01&hasta=2026-11-30"
curl.exe -i -H "Authorization: Bearer $TOKEN_E" "$BASE/reporte_solicitudes.php?desde=2026-11-01&hasta=2026-11-30"
```

### Reporte del negocio: tasa de finalización de tareas (RF-REP-02)

**Pregunta que responde:** «En este período, ¿qué proporción de las tareas que creó cada usuario llegó a completarse, y cuántas siguen atascadas en revisión?»

Una fila por usuario con tareas en el rango:

| Campo | Qué es |
|---|---|
| `usuario` | Correo de quien creó las tareas |
| `total` | Tareas creadas en el rango |
| `pendientes`, `en_progreso`, `en_revision`, `completadas` | Cuántas están hoy en cada estado |
| `porcentaje_completadas` | `completadas / total × 100`, con un decimal |
| `costo_completado` | Suma del costo de las completadas, **por moneda** (`{"USD": 150.00, "DOP": 5000.00}`); `{}` si no hay costos. Las monedas no se mezclan |

Las filas vienen ordenadas de mayor a menor porcentaje de finalización.

```
curl.exe -i -H "Authorization: Bearer $TOKEN_A" "$BASE/reporte_tareas.php?desde=2026-11-01&hasta=2026-11-30"
curl.exe -i -H "Authorization: Bearer $TOKEN_E" "$BASE/reporte_tareas.php?desde=2026-11-01&hasta=2026-11-30"
```

### Comprobar cada criterio

- **Agregación (RF-REP-03):** compara la cantidad de `filas` con `registros_resumidos`, o con `sql "SELECT COUNT(*) FROM tareas WHERE creado_en BETWEEN '2026-11-01' AND '2026-11-30 23:59:59'"`. Con datos de varios usuarios o estados, hay menos filas que registros.
- **Rol (RF-REP-04):** con `$TOKEN_E` el reporte de tareas tiene una sola fila (la del Estándar) y el de solicitudes solo cuenta las suyas. Añadir `&usuario_id=1` no cambia el resultado.
- **Rango de fechas (RF-REP-05):** crea tareas y solicitudes, mueve algunas al mes anterior y consulta los dos meses por separado:

```
sql "UPDATE tareas SET creado_en = creado_en - INTERVAL 1 MONTH WHERE id IN (1, 2)"
sql "UPDATE solicitudes_permiso SET creada_en = creada_en - INTERVAL 1 MONTH WHERE id IN (1, 2)"
curl.exe -H "Authorization: Bearer $TOKEN_A" "$BASE/reporte_tareas.php?desde=2026-10-01&hasta=2026-10-31"
curl.exe -H "Authorization: Bearer $TOKEN_A" "$BASE/reporte_tareas.php?desde=2026-11-01&hasta=2026-11-30"
```

Cada rango cuenta solo los registros creados en él, así que los dos resultados son distintos.

## Auditoría

El historial de auditoría (pieza 6 del Core) guarda **quién cambió qué y cuándo**. Cada registro tiene el usuario que actuó (id y correo), la acción, la entidad, su identificador, la fecha y hora, el valor anterior y el valor nuevo (RF-AUD-01). La lógica vive en `src/auditoria.php`; la tabla, en `database/auditoria.sql`.

### Decisiones de diseño

| Decisión | Cómo se resolvió |
|---|---|
| Que nunca quede un cambio sin su registro | El registro se escribe **en la misma transacción** que el cambio. `AuditoriaMysql::registrar()` rechaza escribir si no hay una transacción abierta. Si el registro falla, el cambio se deshace. |
| Valor anterior y nuevo | JSON (`valor_anterior`, `valor_nuevo`) con solo los campos relevantes. `{}` significa «no existía» (por ejemplo, al subir un documento). |
| Nunca contraseñas ni códigos (RF-AUD-05) | Un filtro central, `aud_sin_sensibles()`, quita todo campo cuyo nombre contenga `password`, `contrasena`, `hash`, `codigo`, `token`, `secreto` o `clave`. Los restablecimientos guardan datos no secretos: intentos fallidos, bloqueo, sesiones abiertas e `iniciado_por`. |
| Quién inició un restablecimiento | El código de recuperación guarda su origen (`tokens.origen`). `iniciado_por` es `propio_usuario` o `administrador`. |
| RD-03: el Core no depende del negocio | El Core define la interfaz `RegistroAuditoria`. Los módulos la obtienen con `aud_registro($db)` y la llaman. `src/auditoria.php` no carga ni menciona ningún módulo. El módulo de Tareas la usa para auditar sus cambios de estado (`tarea.cambiar_estado`). |
| Fecha y hora (RD-11) | `creado_en` lo pone MySQL con la zona de la conexión `db()`, la misma de toda la aplicación (America/Santo_Domingo, -04:00). |
| Inmutabilidad (RF-AUD-06) | No existe ninguna función, endpoint ni pantalla que modifique o borre registros. Además, dos triggers (`auditoria_sin_modificar` y `auditoria_sin_borrar`) rechazan cualquier `UPDATE` o `DELETE`, incluso escrito a mano. La tabla no tiene clave foránea a `usuarios`, para que borrar un usuario no borre su historial. |
| Persistencia (RD-09) | La tabla vive en el volumen `datos_db`: sobrevive a `docker compose down` (sin `-v`). |

Si tu volumen de MySQL se creó antes de esta versión, crea la tabla y los triggers sin borrar datos:

```
Get-Content database\auditoria.sql -Raw | docker compose exec -T db sh -c 'MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysql -u root gestor_tareas'
```

### Acciones registradas

| Acción | Entidad | Lo provoca | Valor anterior → valor nuevo |
|---|---|---|---|
| `solicitud.aprobar` | `solicitud_permiso` | `solicitud_aprobar.php` (RF-AUD-02) | estado `pendiente` → `aplicada`, con permiso, solicitante y `resuelto_por` |
| `solicitud.rechazar` | `solicitud_permiso` | `solicitud_rechazar.php` (RF-AUD-02) | estado `pendiente` → `rechazada`, con el motivo |
| `documento.subir` | `documento` | `documento_subir.php` (RF-AUD-03) | `{}` → nombre, tipo, tamaño, dueño |
| `documento.eliminar` | `documento` | `documento_eliminar.php` (RF-AUD-03) | `eliminado_en: null` → fecha de eliminación |
| `usuario.cambiar_rol` | `usuario` | `usuario_rol.php` (RF-AUD-04) | rol anterior → rol nuevo |
| `usuario.desactivar` / `usuario.reactivar` | `usuario` | `usuario_estado.php` (RF-AUD-04) | `activo` ↔ `desactivado` |
| `usuario.restablecer_contrasena` | `usuario` | `usuario_reset.php` (Administrador) o `restablecer.php` (el usuario con el código) (RF-AUD-05) | datos no secretos de la credencial + `iniciado_por` |
| `usuario.crear` | `usuario` | Pantalla «Usuarios» → Nuevo usuario | `{}` → correo, rol, estado `activo` |
| `usuario.activar` | `usuario` | Pantalla «Usuarios» → Activar cuenta | estado `pendiente` → `activo` |
| `tarea.cambiar_estado` | `tarea` | `tarea_estado.php` (módulo de negocio, RD-03) | estado anterior → estado nuevo |

### Cómo provocar cada evento

Usa las variables de «Cómo provocar cada criterio» (`$BASE`, `$TOKEN_A` de un Administrador, `$TOKEN_E` de un Estándar). Cambia los ids por los que devuelve cada comando. Para ver el último registro después de cada paso:

```
sql "SELECT id, usuario_correo, accion, entidad, entidad_id, valor_anterior, valor_nuevo, creado_en FROM auditoria ORDER BY id DESC LIMIT 1"
```

**1. Aprobar y rechazar una solicitud (RF-AUD-02).** El Estándar crea dos solicitudes; el Administrador aprueba la primera y rechaza la segunda:

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -d "permiso=eliminar_tareas" "$BASE/solicitud_crear.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A" -d "id=ID_SOLICITUD_1" "$BASE/solicitud_aprobar.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -d "permiso=eliminar_tareas" "$BASE/solicitud_crear.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A" -d "id=ID_SOLICITUD_2" -d "motivo=No procede" "$BASE/solicitud_rechazar.php"
```

**2. Subir y eliminar un documento (RF-AUD-03):**

```
Set-Content -Path acta.txt -Value "Acta de reunion"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -F "archivo=@acta.txt" "$BASE/documento_subir.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -d "id=ID_DOCUMENTO" "$BASE/documento_eliminar.php"
```

**3. Cambiar un rol, desactivar y reactivar un usuario (RF-AUD-04).** `ID_USUARIO` es otro usuario, no el Administrador que actúa:

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A" -d "id=ID_USUARIO" -d "rol=administrador" "$BASE/usuario_rol.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A" -d "id=ID_USUARIO" -d "accion=desactivar" "$BASE/usuario_estado.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A" -d "id=ID_USUARIO" -d "accion=reactivar" "$BASE/usuario_estado.php"
```

**4. Restablecer una contraseña como Administrador (RF-AUD-05).**
- Al restablecer, queda un registro con `iniciado_por: administrador` y el Administrador como usuario que actuó.
- Cuando el usuario usa el código, queda otro registro con él como usuario que actuó y el mismo `iniciado_por: administrador`.

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_A" -d "id=ID_USUARIO" "$BASE/usuario_reset.php"
sql "SELECT cuerpo FROM correos_en_cola WHERE destinatario='correo-del-usuario@ejemplo.com' ORDER BY id DESC LIMIT 1\G"
curl.exe -i -X POST -d "codigo=CODIGO" -d "password=Nueva12345" "$BASE/restablecer.php"
```

**5. Restablecer una contraseña como el propio usuario (RF-AUD-05).** El registro tiene `iniciado_por: propio_usuario`:

```
curl.exe -i -X POST -d "correo=correo-del-usuario@ejemplo.com" "$BASE/recuperar.php"
sql "SELECT cuerpo FROM correos_en_cola WHERE destinatario='correo-del-usuario@ejemplo.com' ORDER BY id DESC LIMIT 1\G"
curl.exe -i -X POST -d "codigo=CODIGO" -d "password=Otra123456" "$BASE/restablecer.php"
```

Comprueba que ningún registro contiene una contraseña ni un código. Cambia `CODIGO` por el código que usaste; las dos consultas deben dar 0:

```
sql "SELECT COUNT(*) FROM auditoria WHERE CONCAT(valor_anterior, valor_nuevo) LIKE '%Nueva12345%' OR CONCAT(valor_anterior, valor_nuevo) LIKE '%Otra123456%' OR CONCAT(valor_anterior, valor_nuevo) LIKE '%password%'"
sql "SELECT COUNT(*) FROM auditoria WHERE CONCAT(valor_anterior, valor_nuevo) LIKE '%CODIGO%'"
```

### Cómo consultar el historial (RF-AUD-07)

Solo el Administrador puede consultarlo.
- **Filtros** (opcionales y combinables): `usuario_id`, `entidad`, `desde` y `hasta` (`AAAA-MM-DD`; el día `hasta` se incluye completo).
- **Paginación:** `pagina` y `por_pagina` (de 1 a 100; por defecto 20).
- **Respuesta:** trae `total`, `paginas` y `registros`, del más nuevo al más antiguo.

```
curl.exe -i -H "Authorization: Bearer $TOKEN_A" "$BASE/auditoria.php"
curl.exe -i -H "Authorization: Bearer $TOKEN_A" "$BASE/auditoria.php?usuario_id=ID_USUARIO"
curl.exe -i -H "Authorization: Bearer $TOKEN_A" "$BASE/auditoria.php?entidad=documento"
curl.exe -i -H "Authorization: Bearer $TOKEN_A" "$BASE/auditoria.php?desde=2026-11-01&hasta=2026-11-30"
curl.exe -i -H "Authorization: Bearer $TOKEN_A" "$BASE/auditoria.php?entidad=usuario&pagina=1&por_pagina=5"
```

Valores de `entidad`: `solicitud_permiso`, `documento`, `usuario`, `tarea`. Usa el mes actual en `desde` y `hasta` para ver lo que acabas de provocar; un rango de otro mes devuelve `total: 0`.

Un **Estándar** recibe 403, también si llama al servicio directamente (RD-06). Sin sesión, la respuesta es 401:

```
curl.exe -i -H "Authorization: Bearer $TOKEN_E" "$BASE/auditoria.php"
```

Un **filtro inválido** responde 422 con un mensaje propio, sin trazas (RD-07, RD-08). Por ejemplo, una fecha mal formada, un rango invertido o un usuario no numérico:

```
curl.exe -i -H "Authorization: Bearer $TOKEN_A" "$BASE/auditoria.php?desde=01/11/2026"
curl.exe -i -H "Authorization: Bearer $TOKEN_A" "$BASE/auditoria.php?desde=2026-12-01&hasta=2026-11-01"
curl.exe -i -H "Authorization: Bearer $TOKEN_A" "$BASE/auditoria.php?usuario_id=abc"
```

### Pantalla «Historial de auditoría»

1. Abre http://localhost:8085/entrar.php e inicia sesión con un Administrador.
2. En el menú, entra en **Historial de auditoría**. El menú de un Estándar no la muestra, y si escribe la dirección recibe 403.
3. Filtra por usuario, entidad y rango de fechas. **Limpiar** quita los filtros.
4. **Ver cambios** muestra el valor anterior y el nuevo lado a lado, y resalta lo que cambió.

### Inmutabilidad (RF-AUD-06)

Ni la aplicación ni una consulta escrita a mano pueden modificar o borrar el historial. MySQL responde `ERROR 1644 (45000)`:

```
sql "UPDATE auditoria SET accion='otra' WHERE id=1"
sql "DELETE FROM auditoria WHERE id=1"
```

### Persistencia (RD-09)

Ejecuta `docker compose down` (sin `-v`) y después `docker compose up -d`. Vuelve a consultar `auditoria.php`: los registros siguen ahí.

## Revisión final

Correcciones de la revisión final. Las cubre `tests/RevisionFinalTest.php`.

### Aplicar el cambio de esquema a una base que ya existe

`database/notificaciones.sql` agrega la columna `usuarios.nombre` (aditiva: no borra ni modifica datos, y no hace nada si la columna ya existe). En una base nueva se aplica sola. En el volumen `datos_db` que ya tienes, ejecútalo una vez con el proyecto levantado:

```
Get-Content database\notificaciones.sql -Raw | docker compose exec -T db sh -c 'MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysql -u root gestor_tareas'
sql "SHOW COLUMNS FROM usuarios LIKE 'nombre'"
```

### Cada Estándar solo opera sus tareas

`tarea_ver.php`, `tarea_estado.php`, `tarea_costo.php`, `tarea_eliminar.php` y `tarea_editar.php` responden **404** si la tarea es de otro usuario (la misma respuesta que una inexistente). El Administrador opera todas. Con la tarea 1 creada por E1:

```
curl.exe -i -H "Authorization: Bearer $TOKEN_E2" "$BASE/tarea_ver.php?id=1"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E2" -d "id=1" -d "estado=en_progreso" "$BASE/tarea_estado.php"
curl.exe -i -H "Authorization: Bearer $TOKEN_A" "$BASE/tarea_ver.php?id=1"
```

Las dos primeras responden 404 y la tarea no cambia; la tercera, 200.

### Editar título y descripción de una tarea

`POST tarea_editar.php` con `id`, `titulo` y, opcional, `descripcion` (sin el campo se conserva; vacío la borra). Título de 1 a 190 caracteres, descripción hasta 5000; si no, 422. El cambio queda en la auditoría como `tarea.editar`. En la web: pantalla de la tarea, «Editar título y descripción».

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -d "id=1" -d "titulo=Título corregido" -d "descripcion=Detalle" "$BASE/tarea_editar.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -d "id=1" -d "titulo=" "$BASE/tarea_editar.php"
```

### Nombre del perfil

`POST perfil_nombre.php` con `nombre` (1 a 100 caracteres). Responde 200 con el perfil (`id`, `correo`, `nombre`, `rol`, nunca el hash), 422 si está vacío o es demasiado largo, 401 sin sesión. Queda en la auditoría como `usuario.cambiar_nombre`. En la web: «Mi cuenta», junto al cambio de contraseña (que pide la contraseña actual).

```
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -d "nombre=José Pérez" "$BASE/perfil_nombre.php"
curl.exe -i -X POST -H "Authorization: Bearer $TOKEN_E" -d "nombre=" "$BASE/perfil_nombre.php"
```

## Pruebas

Un solo comando ejecuta **toda** la suite de PHPUnit desde un clon limpio. Se ejecuta fuera de Docker, con XAMPP (MySQL encendido en `localhost`, usuario `root` sin contraseña), en la carpeta del proyecto:

```
php bin\probar.php
```

Crea la base `gestor_tareas_test` si no existe, importa las tablas y lanza PHPUnit.

- `tests/SolicitudesTest.php`: Gestión de permisos, llama al servicio `src/solicitudes.php` directamente.
- `tests/TareasEstadosTest.php`: una prueba por cada fila de las tablas de `docs/maquina-de-estados.md`, una por la condición de la transición y una por el estado terminal.
- `tests/IntegracionTareasPermisosTest.php`: integración con Gestión de permisos y Tareas reales, sin dobles.
- `tests/NotificacionesTest.php`: una o más pruebas por cada criterio CN-00 a CN-11 de `docs/criterios-notificaciones-reportes.md` (RF-NOT-01 a 07).
- `tests/ColaCorreosTest.php`: cola de correos, una o más pruebas por cada RF-NOT-08 a 13. El envío real se sustituye por una función que funciona o falla a propósito.
- `tests/ReportesTest.php`: reportes, una o más pruebas por cada criterio CR-01 a CR-05 (RF-REP-01 a 05), con datos de fechas fijas en dos meses.
- `tests/AuditoriaTest.php`: historial de auditoría (Asignación 4), una prueba por cada tipo de evento (RF-AUD-02 a 05) que verifica todos los campos, una de que un Estándar no consulta el historial, dos de inmutabilidad (código y triggers), y filtros, último día del rango, filtros inválidos, paginación y atomicidad.
- `tests/Hallazgo1EntradasTest.php`, `tests/Hallazgo2ZonaHorariaTest.php`, `tests/Hallazgo3CoreNegocioTest.php` y `tests/Hallazgo5CodificacionTest.php`: una prueba de regresión por cada hallazgo corregido en la Asignación 3 (ver `docs/bitacora-asignacion-3.md`).
- `tests/RevisionFinalTest.php`: revisión final: acceso solo a las tareas propias, edición de tareas, vencimiento de la sesión y nombre del perfil (sección «Revisión final»).

Si tu base `gestor_tareas_test` se creó con una versión anterior del proyecto y faltan columnas (por ejemplo `tareas.costo`), bórrala una vez; `bin\probar.php` la vuelve a crear completa:

```
C:\xampp\mysql\bin\mysql.exe -u root -e "DROP DATABASE gestor_tareas_test"
```

### Pruebas de regresión de la Asignación 3

Cada prueba falla sobre el commit anterior a su corrección y pasa en el tag `asignacion-3`. Para comprobarlo (con la suite ya ejecutada una vez, para que exista `gestor_tareas_test`), toma el commit anterior a la corrección y agrégale solo el archivo de prueba:

| Hallazgo | Commit de la corrección | Archivos de prueba |
|---|---|---|
| 1 | `70f448f` | `tests/Hallazgo1EntradasTest.php`, `tests/fixtures/hallazgo1_entrada_arreglo.php` |
| 2 | `08632cb` | `tests/Hallazgo2ZonaHorariaTest.php` |
| 3 | `aeddc50` | `tests/Hallazgo3CoreNegocioTest.php` |
| 5 | `56f5ad1` | `tests/Hallazgo5CodificacionTest.php` |

Ejemplo con el hallazgo 1, en un clon limpio (cambia el commit y los archivos para los demás; el último comando vuelve al tag y descarta los archivos agregados):

```
git checkout 70f448f~1
git checkout 70f448f -- tests/Hallazgo1EntradasTest.php tests/fixtures/hallazgo1_entrada_arreglo.php
php vendor/bin/phpunit tests/Hallazgo1EntradasTest.php
git checkout -f asignacion-3
```

La salida real de cada comprobación (antes y después) está en `docs/evidencias/hallazgo-N-prueba-antes.txt` y `hallazgo-N-prueba-despues.txt`.

### Defectos

Cada línea indica la prueba que detecta el defecto y el comportamiento que comprueba.

- **Defecto 1** (la transición prohibida `pendiente → completada` pasa a ser permitida): `test_pendiente_no_puede_pasar_a_completada_y_el_estado_no_cambia`.
- **Defecto 2** (el estado terminal `completada` deja de ser terminal): `test_de_completada_no_sale_ninguna_transicion`.
- **Defecto 3** (`en_revision → completada` sin verificar que quien la ejecuta sea Administrador): `test_un_estandar_no_puede_completar_una_tarea_en_revision`.
- **Defecto 4** (`tarea_eliminar` sin consultar a Gestión de permisos): `test_eliminar_tarea_se_rechaza_mientras_la_solicitud_no_esta_aprobada`.
