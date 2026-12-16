-- Esquema para Toolforge ToolsDB (MariaDB) - Wiki Loves Monuments
CREATE TABLE IF NOT EXISTS wlm_photos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  edition SMALLINT UNSIGNED NOT NULL,
  country VARCHAR(100) NOT NULL DEFAULT 'Desconocido',
  id_monumento VARCHAR(64) NOT NULL DEFAULT '',
  nombre_monumento VARCHAR(255) NOT NULL DEFAULT 'Monumento',
  tipo_monumento VARCHAR(100) NOT NULL DEFAULT 'Patrimonio',
  autor VARCHAR(128) NOT NULL DEFAULT 'Anónimo',
  lat DECIMAL(9, 6) NOT NULL,
  lon DECIMAL(9, 6) NOT NULL,
  url_commons VARCHAR(512) NOT NULL,
  miniatura VARCHAR(512) NOT NULL DEFAULT '',
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_photo_edition (edition, url_commons(255)),
  KEY idx_edition_country (edition, country),
  KEY idx_edition_coords (edition, lat, lon),
  KEY idx_monument (id_monumento)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
