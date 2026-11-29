#!/usr/bin/env bash
# Verificación desde un clon limpio: seis frentes de la revisión acumulada + comprobaciones de la Asignación 3.
# Uso: COMPOSE_PROJECT_NAME=... bash verificar_frentes.sh <carpeta del clon>
CLON="$1"; BASE="http://localhost:8085"; CLAVE="Clave1234"
cd "$CLON" || exit 1
OK=0; FALLA=0
sqln() { printf '%s' "$1" | docker compose exec -T db sh -c 'MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysql -N -B --default-character-set=utf8mb4 -u root gestor_tareas' 2>/dev/null; }
comprobar() { if [ "$2" = "1" ]; then OK=$((OK+1)); echo "  OK     $1"; else FALLA=$((FALLA+1)); echo "  FALLA  $1   ($3)"; fi; }
cod() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
cuerpo() { curl -s "$@"; }
token() { curl -s -X POST -d "correo=$1" -d "password=$2" "$BASE/login.php" | sed -n 's/.*"token":"\([a-f0-9]*\)".*/\1/p'; }
enlace() { sqln "SELECT cuerpo FROM correos_en_cola WHERE destinatario='$1' AND asunto LIKE '%ctiv%' ORDER BY id DESC LIMIT 1" | grep -o 'http[^ \]*' | head -1; }
registrar_activar() { curl -s -o /dev/null -X POST -d "correo=$1" -d "password=$CLAVE" "$BASE/registro.php"; curl -s -o /dev/null "$(enlace $1)"; }

echo "== Frente 1: registro con activación por correo, con el correo saliendo por la cola =="
R=$(cuerpo -X POST -d "correo=ana@ejemplo.com" -d "password=$CLAVE" "$BASE/registro.php")
comprobar "registro muestra 'Cuenta creada'" "$(echo "$R" | grep -q 'Cuenta creada' && echo 1)" "sin mensaje"
comprobar "el correo de activación queda en la cola (pendiente)" "$([ "$(sqln "SELECT estado FROM correos_en_cola WHERE destinatario='ana@ejemplo.com'")" = "pendiente" ] && echo 1)"
comprobar "login antes de activar → 403" "$([ "$(cod -X POST -d correo=ana@ejemplo.com -d password=$CLAVE $BASE/login.php)" = 403 ] && echo 1)"
ENL=$(enlace ana@ejemplo.com)
comprobar "abrir el enlace activa la cuenta" "$(cuerpo "$ENL" | grep -q 'fue activada' && echo 1)"
comprobar "el mismo enlace otra vez se rechaza" "$(cuerpo "$ENL" | grep -q 'no es válido' && echo 1)"
comprobar "login tras activar → 200" "$([ "$(cod -X POST -d correo=ana@ejemplo.com -d password=$CLAVE $BASE/login.php)" = 200 ] && echo 1)"

echo "== Frente 2: inicio y cierre de sesión; Estándar rechazado en operación de Administrador =="
registrar_activar admin@ejemplo.com; registrar_activar admin2@ejemplo.com; registrar_activar beto@ejemplo.com
sqln "UPDATE usuarios SET rol='administrador' WHERE correo IN ('admin@ejemplo.com','admin2@ejemplo.com')"
TA=$(token admin@ejemplo.com $CLAVE); TE=$(token ana@ejemplo.com $CLAVE); TE2=$(token beto@ejemplo.com $CLAVE)
comprobar "yo.php con token → 200" "$([ "$(cod -H "Authorization: Bearer $TE" $BASE/yo.php)" = 200 ] && echo 1)"
comprobar "Estándar en usuarios.php → 403" "$([ "$(cod -H "Authorization: Bearer $TE" $BASE/usuarios.php)" = 403 ] && echo 1)"
comprobar "Administrador en usuarios.php → 200" "$([ "$(cod -H "Authorization: Bearer $TA" $BASE/usuarios.php)" = 200 ] && echo 1)"
T=$(token beto@ejemplo.com $CLAVE); curl -s -o /dev/null -X POST -H "Authorization: Bearer $T" "$BASE/logout.php"
comprobar "tras logout el token → 401" "$([ "$(cod -H "Authorization: Bearer $T" $BASE/yo.php)" = 401 ] && echo 1)"

echo "== Frente 3: recuperación de contraseña =="
A=$(cuerpo -X POST -d correo=beto@ejemplo.com "$BASE/recuperar.php"); B=$(cuerpo -X POST -d correo=noexiste@ejemplo.com "$BASE/recuperar.php")
comprobar "respuesta idéntica exista o no el correo" "$([ "$A" = "$B" ] && echo 1)"
COD=$(sqln "SELECT cuerpo FROM correos_en_cola WHERE destinatario='beto@ejemplo.com' AND asunto NOT LIKE '%ctiv%' ORDER BY id DESC LIMIT 1" | grep -oE '[a-f0-9]{64}' | head -1)
comprobar "restablecer con el código → 200" "$([ "$(cod -X POST -d codigo=$COD -d password=Nueva12345 $BASE/restablecer.php)" = 200 ] && echo 1)"
comprobar "el código otra vez → rechazo" "$([ "$(cod -X POST -d codigo=$COD -d password=Otra123456 $BASE/restablecer.php)" != 200 ] && echo 1)"
comprobar "contraseña vieja → 401" "$([ "$(cod -X POST -d correo=beto@ejemplo.com -d password=$CLAVE $BASE/login.php)" = 401 ] && echo 1)"
comprobar "contraseña nueva → 200" "$([ "$(cod -X POST -d correo=beto@ejemplo.com -d password=Nueva12345 $BASE/login.php)" = 200 ] && echo 1)"
TE2=$(token beto@ejemplo.com Nueva12345)

echo "== Frente 4: Gestión de permisos =="
S1=$(cuerpo -X POST -H "Authorization: Bearer $TE" -d permiso=eliminar_tareas "$BASE/solicitud_crear.php" | sed -n 's/.*"id":\([0-9]*\).*/\1/p')
comprobar "crear solicitud → id $S1" "$([ -n "$S1" ] && echo 1)"
comprobar "aprobar → 200" "$([ "$(cod -X POST -H "Authorization: Bearer $TA" -d id=$S1 $BASE/solicitud_aprobar.php)" = 200 ] && echo 1)"
comprobar "aprobar otra vez → 409" "$([ "$(cod -X POST -H "Authorization: Bearer $TA" -d id=$S1 $BASE/solicitud_aprobar.php)" = 409 ] && echo 1)"
S2=$(cuerpo -X POST -H "Authorization: Bearer $TE" -d permiso=eliminar_tareas "$BASE/solicitud_crear.php" | sed -n 's/.*"id":\([0-9]*\).*/\1/p')
comprobar "rechazar sin motivo → 422" "$([ "$(cod -X POST -H "Authorization: Bearer $TA" -d id=$S2 $BASE/solicitud_rechazar.php)" = 422 ] && echo 1)"
comprobar "rechazar con motivo → 200" "$([ "$(cod -X POST -H "Authorization: Bearer $TA" -d id=$S2 -d 'motivo=No procede' $BASE/solicitud_rechazar.php)" = 200 ] && echo 1)"
comprobar "aprobar una rechazada → 409" "$([ "$(cod -X POST -H "Authorization: Bearer $TA" -d id=$S2 $BASE/solicitud_aprobar.php)" = 409 ] && echo 1)"

echo "== Frente 5: módulo de negocio (Tareas) =="
T1=$(cuerpo -X POST -H "Authorization: Bearer $TE" -d "titulo=Mi tarea" "$BASE/tarea_crear.php" | sed -n 's/.*"id":\([0-9]*\).*/\1/p')
comprobar "crear tarea → id $T1" "$([ -n "$T1" ] && echo 1)"
comprobar "pendiente → completada (prohibida) → 409" "$([ "$(cod -X POST -H "Authorization: Bearer $TE" -d id=$T1 -d estado=completada $BASE/tarea_estado.php)" = 409 ] && echo 1)"
comprobar "pendiente → en_progreso → 200" "$([ "$(cod -X POST -H "Authorization: Bearer $TE" -d id=$T1 -d estado=en_progreso $BASE/tarea_estado.php)" = 200 ] && echo 1)"
comprobar "en_progreso → en_revision → 200" "$([ "$(cod -X POST -H "Authorization: Bearer $TE" -d id=$T1 -d estado=en_revision $BASE/tarea_estado.php)" = 200 ] && echo 1)"
comprobar "RF-NOT-03: los 2 Administradores reciben el aviso" "$([ "$(sqln "SELECT COUNT(*) FROM notificaciones WHERE tipo='tarea_en_revision' AND referencia_id=$T1")" = 2 ] && echo 1)"

echo "== Frente 6: un documento sobrevive a docker compose down (sin -v) =="
printf 'Contenido de prueba' > prueba_verificacion.txt
D=$(cuerpo -X POST -H "Authorization: Bearer $TE" -F "archivo=@prueba_verificacion.txt" "$BASE/documento_subir.php" | sed -n 's/.*"documento":{"id":\([0-9]*\).*/\1/p')
comprobar "subir documento → id $D" "$([ -n "$D" ] && echo 1)"
echo "  \$ docker compose down"; docker compose down 2>&1 | tail -1
echo "  volúmenes: $(docker volume ls --format '{{.Name}}' | grep "$COMPOSE_PROJECT_NAME" | tr '\n' ' ')"
echo "  \$ docker compose up -d"; docker compose up -d 2>&1 | tail -1
for i in $(seq 1 30); do [ "$(cod $BASE/yo.php)" = 401 ] && break; sleep 2; done
TE=$(token ana@ejemplo.com $CLAVE)
comprobar "tras reiniciar, el documento sigue en el listado" "$(cuerpo -H "Authorization: Bearer $TE" "$BASE/documentos.php" | grep -q 'prueba_verificacion.txt' && echo 1)"
comprobar "tras reiniciar, se descarga con su contenido" "$([ "$(cuerpo -H "Authorization: Bearer $TE" "$BASE/documento_descargar.php?id=$D")" = "Contenido de prueba" ] && echo 1)"
rm -f prueba_verificacion.txt
TA=$(token admin@ejemplo.com $CLAVE); TE2=$(token beto@ejemplo.com Nueva12345)

echo "== Correcciones de la Asignación 3 en la aplicación =="
R=$(curl -s -i -X POST -H "Authorization: Bearer $TE" -d 'id[]=1' "$BASE/notificacion_leer.php" | tr -d '\r')
comprobar "H1: id[]=1 → 422 JSON sin Warning ni rutas" "$(echo "$R" | head -1 | grep -q 422 && ! echo "$R" | grep -qi 'warning\|/var/www' && echo 1)"
AHORA=$(docker compose exec -T app php -r 'require "/var/www/html/src/helpers.php"; echo date("Y-m-d H:i");')
S3=$(cuerpo -X POST -H "Authorization: Bearer $TE2" -d permiso=eliminar_tareas "$BASE/solicitud_crear.php" | sed -n 's/.*"id":\([0-9]*\).*/\1/p')
GUARD=$(sqln "SELECT DATE_FORMAT(creada_en,'%Y-%m-%d %H:%i') FROM solicitudes_permiso WHERE id=$S3")
comprobar "H2: creada_en ($GUARD) = hora local de la app ($AHORA)" "$([ "$GUARD" = "$AHORA" ] && echo 1)"
printf 'id=%s&motivo=Falta justificaci\xf3n' "$S3" > motivo.tmp
comprobar "H5: rechazo con motivo en Windows-1252 → 200" "$([ "$(cod -X POST -H "Authorization: Bearer $TA" --data-binary @motivo.tmp $BASE/solicitud_rechazar.php)" = 200 ] && echo 1)"; rm -f motivo.tmp
comprobar "H5: motivo guardado en UTF-8" "$([ "$(sqln "SELECT motivo_rechazo FROM solicitudes_permiso WHERE id=$S3")" = "Falta justificación" ] && echo 1)"
comprobar "H3: el Core no menciona tareas" "$(! grep -qi tarea src/notificaciones.php src/reportes.php src/cola.php && echo 1)"

echo "== CE-06: sin ningún Administrador activo =="
sqln "UPDATE usuarios SET estado='desactivado' WHERE rol='administrador'"
ANTES=$(sqln "SELECT COUNT(*) FROM notificaciones")
comprobar "Estándar crea solicitud sin Administradores → 201" "$([ "$(cod -X POST -H "Authorization: Bearer $TE" -d permiso=eliminar_tareas $BASE/solicitud_crear.php)" = 201 ] && echo 1)"
comprobar "no se crea ninguna notificación" "$([ "$(sqln "SELECT COUNT(*) FROM notificaciones")" = "$ANTES" ] && echo 1)"
sqln "UPDATE usuarios SET estado='activo' WHERE rol='administrador'"

echo; echo "Resultado: $OK OK, $FALLA fallas"
