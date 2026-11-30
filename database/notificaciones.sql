CREATE TABLE IF NOT EXISTS notificaciones (
  id INT AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT NOT NULL,
  tipo VARCHAR(50) NOT NULL,
  mensaje VARCHAR(500) NOT NULL,
  referencia_id INT NULL,
  leida TINYINT(1) NOT NULL DEFAULT 0,
  creada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  leida_en DATETIME NULL,
  INDEX idx_notif_usuario_leida (usuario_id, leida),
  CONSTRAINT fk_notif_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS preferencias_notificacion (
  usuario_id INT PRIMARY KEY,
  correo_activo TINYINT(1) NOT NULL DEFAULT 1,
  actualizada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_pref_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Cola de correos completa (RF-NOT-10, 11, 12). Idempotente: cada columna se agrega solo si falta.
ALTER TABLE correos_en_cola MODIFY estado ENUM('pendiente','enviado','fallido') NOT NULL DEFAULT 'pendiente';

SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE correos_en_cola ADD COLUMN intentos INT NOT NULL DEFAULT 0', 'DO 0') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'correos_en_cola' AND column_name = 'intentos');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE correos_en_cola ADD COLUMN ultimo_intento_en DATETIME NULL', 'DO 0') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'correos_en_cola' AND column_name = 'ultimo_intento_en');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE correos_en_cola ADD COLUMN ultimo_error VARCHAR(1000) NULL', 'DO 0') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'correos_en_cola' AND column_name = 'ultimo_error');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE correos_en_cola ADD COLUMN reclamado_en DATETIME NULL', 'DO 0') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'correos_en_cola' AND column_name = 'reclamado_en');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE correos_en_cola ADD INDEX idx_cola_estado (estado)', 'DO 0') FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'correos_en_cola' AND index_name = 'idx_cola_estado');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

-- Revisión final: nombre visible del perfil (editable por el propio usuario). Aditivo e idempotente.
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE usuarios ADD COLUMN nombre VARCHAR(100) NULL', 'DO 0') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'usuarios' AND column_name = 'nombre');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;
