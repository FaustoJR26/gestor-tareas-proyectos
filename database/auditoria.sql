-- Pieza 6 del Core: historial de auditoría (Asignación 4, RF-AUD-01 a 07).
-- Sin clave foránea a usuarios: si un usuario se borra, su historial no se borra con él (RF-AUD-06).
CREATE TABLE IF NOT EXISTS auditoria (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT NOT NULL,
  usuario_correo VARCHAR(190) NOT NULL,
  accion VARCHAR(60) NOT NULL,
  entidad VARCHAR(50) NOT NULL,
  entidad_id INT NOT NULL,
  valor_anterior JSON NOT NULL,
  valor_nuevo JSON NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_aud_usuario (usuario_id, creado_en),
  INDEX idx_aud_entidad (entidad, entidad_id),
  INDEX idx_aud_fecha (creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- RF-AUD-06: ni la aplicación ni una consulta escrita a mano pueden modificar o borrar registros.
CREATE TRIGGER IF NOT EXISTS auditoria_sin_modificar BEFORE UPDATE ON auditoria FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El historial de auditoria no se puede modificar (RF-AUD-06).';
CREATE TRIGGER IF NOT EXISTS auditoria_sin_borrar BEFORE DELETE ON auditoria FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El historial de auditoria no se puede borrar (RF-AUD-06).';

-- RF-AUD-05: el código de recuperación recuerda quién inició el restablecimiento.
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tokens ADD COLUMN origen ENUM(''propio_usuario'',''administrador'') NULL', 'DO 0') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'tokens' AND column_name = 'origen');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;
