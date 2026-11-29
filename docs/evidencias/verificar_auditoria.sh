#!/usr/bin/env bash
# Verificación de la Asignación 4 desde un clon limpio (se ejecuta después de verificar_frentes.sh,
# en el mismo entorno). Sigue la sección «Auditoría» del README.
# Uso: COMPOSE_PROJECT_NAME=... bash verificar_auditoria.sh <carpeta del clon>
CLON="$1"; BASE="http://localhost:8085"; CLAVE="Clave1234"
cd "$CLON" || exit 1
OK=0; FALLA=0
sqln() { printf '%s' "$1" | docker compose exec -T db sh -c 'MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysql -N -B --default-character-set=utf8mb4 -u root gestor_tareas' 2>&1 | grep -v '^mysql: \[Warning\]'; }
comprobar() { if [ "$2" = "1" ]; then OK=$((OK+1)); echo "  OK     $1"; else FALLA=$((FALLA+1)); echo "  FALLA  $1   ($3)"; fi; }
cod() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
cuerpo() { curl -s "$@"; }
token() { curl -s -X POST -d "correo=$1" -d "password=$2" "$BASE/login.php" | sed -n 's/.*"token":"\([a-f0-9]*\)".*/\1/p'; }
idde() { sed -n 's/.*"id":\([0-9]*\).*/\1/p'; }
codigo() { sqln "SELECT cuerpo FROM correos_en_cola WHERE destinatario='$1' ORDER BY id DESC LIMIT 1" | grep -oE '[a-f0-9]{64}' | head -1; }
registro() { sqln "SELECT CONCAT_WS(' | ', usuario_id, usuario_correo, accion, entidad, entidad_id, valor_anterior, valor_nuevo, creado_en) FROM auditoria WHERE accion='$1' ORDER BY id DESC LIMIT 1"; }

TA=$(token admin@ejemplo.com $CLAVE); TE=$(token ana@ejemplo.com $CLAVE)
CARLA=carla@ejemplo.com
curl -s -o /dev/null -X POST -d "correo=$CARLA" -d "password=$CLAVE" "$BASE/registro.php"
ENL=$(sqln "SELECT cuerpo FROM correos_en_cola WHERE destinatario='$CARLA' ORDER BY id DESC LIMIT 1" | grep -o 'http[^ \]*' | head -1); curl -s -o /dev/null "$ENL"
IDC=$(sqln "SELECT id FROM usuarios WHERE correo='$CARLA'")
ANTES=$(sqln "SELECT COUNT(*) FROM auditoria")
HOY=$(docker compose exec -T app php -r 'require "/var/www/html/src/helpers.php"; echo date("Y-m-d");')

echo "== Eventos auditados (README «Cómo provocar cada evento») =="
S1=$(cuerpo -X POST -H "Authorization: Bearer $TE" -d permiso=eliminar_tareas "$BASE/solicitud_crear.php" | idde)
curl -s -o /dev/null -X POST -H "Authorization: Bearer $TA" -d id=$S1 "$BASE/solicitud_aprobar.php"
echo "  $(registro solicitud.aprobar)"
comprobar "RF-AUD-02 aprobar: pendiente → aplicada, actúa el Administrador" "$(registro solicitud.aprobar | grep -q 'admin@ejemplo.com | solicitud.aprobar | solicitud_permiso | '$S1' | .*pendiente.*aplicada' && echo 1)"
S2=$(cuerpo -X POST -H "Authorization: Bearer $TE" -d permiso=eliminar_tareas "$BASE/solicitud_crear.php" | idde)
curl -s -o /dev/null -X POST -H "Authorization: Bearer $TA" -d id=$S2 -d 'motivo=No procede' "$BASE/solicitud_rechazar.php"
echo "  $(registro solicitud.rechazar)"
comprobar "RF-AUD-02 rechazar: con el motivo" "$(registro solicitud.rechazar | grep -q "solicitud_permiso | $S2 | .*rechazada.*No procede" && echo 1)"
printf 'Acta de reunion' > acta_verificacion.txt
D=$(cuerpo -X POST -H "Authorization: Bearer $TE" -F "archivo=@acta_verificacion.txt" "$BASE/documento_subir.php" | sed -n 's/.*"documento":{"id":\([0-9]*\).*/\1/p'); rm -f acta_verificacion.txt
echo "  $(registro documento.subir)"
comprobar "RF-AUD-03 subir: {} → nombre, tipo, tamaño, dueño" "$(registro documento.subir | grep -q "documento | $D | {} | .*acta_verificacion.txt" && echo 1)"
curl -s -o /dev/null -X POST -H "Authorization: Bearer $TE" -d id=$D "$BASE/documento_eliminar.php"
echo "  $(registro documento.eliminar)"
comprobar "RF-AUD-03 eliminar: eliminado_en null → fecha" "$(registro documento.eliminar | grep -q '"eliminado_en": null.*"eliminado_en": "20' && echo 1)"
curl -s -o /dev/null -X POST -H "Authorization: Bearer $TA" -d id=$IDC -d rol=administrador "$BASE/usuario_rol.php"
echo "  $(registro usuario.cambiar_rol)"
comprobar "RF-AUD-04 rol: estandar → administrador" "$(registro usuario.cambiar_rol | grep -q "usuario | $IDC | {\"rol\": \"estandar\"} | {\"rol\": \"administrador\"}" && echo 1)"
curl -s -o /dev/null -X POST -H "Authorization: Bearer $TA" -d id=$IDC -d accion=desactivar "$BASE/usuario_estado.php"
curl -s -o /dev/null -X POST -H "Authorization: Bearer $TA" -d id=$IDC -d accion=reactivar "$BASE/usuario_estado.php"
echo "  $(registro usuario.desactivar)"; echo "  $(registro usuario.reactivar)"
comprobar "RF-AUD-04 desactivar: activo → desactivado" "$(registro usuario.desactivar | grep -q '"estado": "activo"} | {.*"desactivado"' && echo 1)"
comprobar "RF-AUD-04 reactivar: desactivado → activo" "$(registro usuario.reactivar | grep -q '"estado": "desactivado"} | {"estado": "activo"}' && echo 1)"
curl -s -o /dev/null -X POST -H "Authorization: Bearer $TA" -d id=$IDC "$BASE/usuario_reset.php"
C1=$(codigo $CARLA)
echo "  $(registro usuario.restablecer_contrasena)"
comprobar "RF-AUD-05 forzado: actúa el Administrador, iniciado_por administrador" "$(registro usuario.restablecer_contrasena | grep -q 'admin@ejemplo.com | usuario.restablecer_contrasena.*"iniciado_por": "administrador"' && echo 1)"
curl -s -o /dev/null -X POST -d "codigo=$C1" -d password=Nueva12345 "$BASE/restablecer.php"
comprobar "RF-AUD-05 el usuario usa el código: actúa él, iniciado_por administrador" "$(registro usuario.restablecer_contrasena | grep -q "$CARLA | usuario.restablecer_contrasena.*\"iniciado_por\": \"administrador\"" && echo 1)"
curl -s -o /dev/null -X POST -d "correo=$CARLA" "$BASE/recuperar.php"; C2=$(codigo $CARLA)
curl -s -o /dev/null -X POST -d "codigo=$C2" -d password=Otra123456 "$BASE/restablecer.php"
echo "  $(registro usuario.restablecer_contrasena)"
comprobar "RF-AUD-05 propio: iniciado_por propio_usuario" "$(registro usuario.restablecer_contrasena | grep -q '"iniciado_por": "propio_usuario"' && echo 1)"
SECR=$(sqln "SELECT COUNT(*) FROM auditoria WHERE CONCAT(valor_anterior, valor_nuevo) LIKE '%Nueva12345%' OR CONCAT(valor_anterior, valor_nuevo) LIKE '%Otra123456%' OR CONCAT(valor_anterior, valor_nuevo) LIKE '%$C1%' OR CONCAT(valor_anterior, valor_nuevo) LIKE '%$C2%' OR CONCAT(valor_anterior, valor_nuevo) LIKE '%password%' OR CONCAT(valor_anterior, valor_nuevo) LIKE '%\$2y\$%'")
comprobar "ningún registro contiene contraseña, hash ni código (encontrados: $SECR)" "$([ "$SECR" = 0 ] && echo 1)"
comprobar "RF-AUD-01: ningún registro con un campo vacío" "$([ "$(sqln "SELECT COUNT(*) FROM auditoria WHERE usuario_id IS NULL OR usuario_correo='' OR accion='' OR entidad='' OR entidad_id IS NULL OR valor_anterior IS NULL OR valor_nuevo IS NULL OR creado_en IS NULL")" = 0 ] && echo 1)"

echo "== Consulta (README «Cómo consultar el historial») =="
TA=$(token admin@ejemplo.com $CLAVE)
total() { cuerpo -H "Authorization: Bearer $TA" "$BASE/auditoria.php?$1" | sed -n 's/.*"total":\([0-9]*\).*/\1/p'; }
T_TODO=$(total ""); T_USR=$(total "usuario_id=$IDC"); T_DOC=$(total "entidad=documento"); T_HOY=$(total "desde=$HOY&hasta=$HOY"); T_OTRO=$(total "desde=2025-01-01&hasta=2025-01-31")
echo "  total=$T_TODO  usuario_id=$IDC → $T_USR  entidad=documento → $T_DOC  hoy → $T_HOY  enero 2025 → $T_OTRO"
comprobar "filtros con resultados distintos y correctos" "$([ "$T_USR" -lt "$T_TODO" ] && [ "$T_DOC" -lt "$T_TODO" ] && [ "$T_HOY" = "$T_TODO" ] && [ "$T_OTRO" = 0 ] && echo 1)"
comprobar "paginación: por_pagina=2 trae 2 registros" "$([ "$(cuerpo -H "Authorization: Bearer $TA" "$BASE/auditoria.php?por_pagina=2" | grep -o '"accion"' | wc -l)" = 2 ] && echo 1)"
comprobar "Estándar → 403" "$([ "$(cod -H "Authorization: Bearer $TE" $BASE/auditoria.php)" = 403 ] && echo 1)"
comprobar "sin sesión → 401" "$([ "$(cod $BASE/auditoria.php)" = 401 ] && echo 1)"
comprobar "filtro inválido (rango invertido) → 422 sin trazas" "$(R=$(curl -s -i -H "Authorization: Bearer $TA" "$BASE/auditoria.php?desde=2026-12-01&hasta=2026-11-01"); echo "$R" | head -1 | grep -q 422 && ! echo "$R" | grep -qi 'warning\|/var/www\|SELECT' && echo 1)"
comprobar "pantalla del historial: Estándar → 403" "$([ "$(cod -b "sesion=$TE" $BASE/historial_auditoria.php)" = 403 ] && echo 1)"
comprobar "pantalla del historial: Administrador → 200" "$([ "$(cod -b "sesion=$TA" $BASE/historial_auditoria.php)" = 200 ] && echo 1)"

echo "== Inmutabilidad (RF-AUD-06) =="
comprobar "UPDATE escrito a mano → ERROR 1644" "$(sqln "UPDATE auditoria SET accion='otra' WHERE id=1" | grep -q 1644 && echo 1)"
comprobar "DELETE escrito a mano → ERROR 1644" "$(sqln "DELETE FROM auditoria WHERE id=1" | grep -q 1644 && echo 1)"

echo "== Persistencia (RD-09): docker compose down (sin -v) y up -d =="
N1=$(sqln "SELECT COUNT(*) FROM auditoria"); echo "  registros antes: $N1"
docker compose down 2>&1 | tail -1; docker compose up -d 2>&1 | tail -1
for i in $(seq 1 30); do [ "$(cod $BASE/yo.php)" = 401 ] && break; sleep 2; done
N2=$(sqln "SELECT COUNT(*) FROM auditoria"); echo "  registros después: $N2"
comprobar "el historial sobrevive al reinicio" "$([ "$N1" = "$N2" ] && [ "$N2" -gt "$ANTES" ] && echo 1)"
TA=$(token admin@ejemplo.com $CLAVE)
comprobar "y se sigue consultando" "$([ "$(total "")" = "$N2" ] && echo 1)"

echo; echo "Resultado: $OK OK, $FALLA fallas"
