CREATE TABLE repis_protocols (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id       INT UNSIGNED NOT NULL,
  company_id      INT UNSIGNED NOT NULL,
  exercise_year   SMALLINT UNSIGNED NOT NULL,
  protocol_number VARCHAR(80) NULL,
  situation       ENUM('pending','approved','rejected','revoked') NOT NULL DEFAULT 'pending',
  received_at     DATE NULL,
  issued_at       DATE NULL,
  notes           TEXT NULL,
  source          ENUM('manual','legacy') NOT NULL DEFAULT 'manual',
  created_by      INT UNSIGNED NULL,
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at      TIMESTAMP NULL,
  KEY (tenant_id, exercise_year),
  KEY (company_id)
);
