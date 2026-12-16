-- Migrasi role dan akun awal untuk user management.
-- Tidak menghapus data dan tidak membuat tabel tambahan.
USE lab_loans;

-- Deteksi apakah enum masih merupakan versi lama.
SET @needs_role_migration = (
  SELECT CASE
    WHEN DATA_TYPE = 'enum' AND COLUMN_TYPE NOT LIKE '%admin_lab%' THEN 1
    ELSE 0
  END
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'users'
    AND COLUMN_NAME = 'role'
);

SET @sql = IF(
  @needs_role_migration = 1,
  'ALTER TABLE users MODIFY role VARCHAR(20) NOT NULL DEFAULT ''mahasiswa''',
  'SELECT 1'
);
PREPARE role_migration_stmt FROM @sql;
EXECUTE role_migration_stmt;
DEALLOCATE PREPARE role_migration_stmt;

-- staff lama menjadi admin_lab.
SET @sql = IF(
  @needs_role_migration = 1,
  'UPDATE users SET role = ''admin_lab'' WHERE role = ''staff''',
  'SELECT 1'
);
PREPARE role_migration_stmt FROM @sql;
EXECUTE role_migration_stmt;
DEALLOCATE PREPARE role_migration_stmt;

-- admin lama menjadi staff (super admin).
SET @sql = IF(
  @needs_role_migration = 1,
  'UPDATE users SET role = ''staff'' WHERE role = ''admin''',
  'SELECT 1'
);
PREPARE role_migration_stmt FROM @sql;
EXECUTE role_migration_stmt;
DEALLOCATE PREPARE role_migration_stmt;

ALTER TABLE users
  MODIFY role ENUM('mahasiswa', 'admin_lab', 'staff') NOT NULL DEFAULT 'mahasiswa';

-- Pastikan akun staff awal tersedia.
UPDATE users
SET name = 'Staff Utama', role = 'staff'
WHERE email = 'staff@lab.test';

INSERT INTO users (name, email, password_hash, role)
SELECT 'Staff Utama', 'staff@lab.test',
       '$2b$10$j7KmYI9OGqOVddiJeWDO1OuXHjtSeFwZU1Ztsekvau9i1VTs2xiYi', 'staff'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM users WHERE email = 'staff@lab.test');

-- Akun Admin Lab awal. Password seed: password123.
INSERT INTO users (name, email, password_hash, role)
SELECT 'Admin Lab', 'adminlab@lab.test',
       '$2b$10$j7KmYI9OGqOVddiJeWDO1OuXHjtSeFwZU1Ztsekvau9i1VTs2xiYi', 'admin_lab'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM users WHERE email = 'adminlab@lab.test');

SELECT id, name, email, role FROM users ORDER BY id;
