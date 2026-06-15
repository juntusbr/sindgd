ALTER TABLE users
    MODIFY role ENUM('super_admin', 'admin', 'admin_sindicato', 'sindicato', 'contador', 'empresa') NOT NULL DEFAULT 'empresa';

UPDATE users
SET role = 'admin_sindicato'
WHERE role = 'admin';

ALTER TABLE users
    MODIFY role ENUM('super_admin', 'admin_sindicato', 'sindicato', 'contador', 'empresa') NOT NULL DEFAULT 'empresa';

ALTER TABLE tenants
    ADD COLUMN features JSON NULL AFTER status;
