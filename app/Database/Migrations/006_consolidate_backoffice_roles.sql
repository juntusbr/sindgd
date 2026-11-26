UPDATE users
SET role = 'operador_sindicato'
WHERE role IN ('sindicato', 'contador', 'empresa');

ALTER TABLE users
    MODIFY role ENUM('super_admin', 'admin_sindicato', 'operador_sindicato') NOT NULL DEFAULT 'operador_sindicato';
