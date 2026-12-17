-- Menambahkan token QR pada peminjaman tanpa menghapus data.
USE lab_loans;

SET @has_qr_hash = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND COLUMN_NAME = 'qr_token_hash'
);
SET @sql = IF(
  @has_qr_hash = 0,
  'ALTER TABLE loans ADD qr_token_hash CHAR(64) NULL AFTER approved_by',
  'SELECT 1'
);
PREPARE qr_migration_stmt FROM @sql;
EXECUTE qr_migration_stmt;
DEALLOCATE PREPARE qr_migration_stmt;

SET @has_qr_date = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND COLUMN_NAME = 'qr_created_at'
);
SET @sql = IF(
  @has_qr_date = 0,
  'ALTER TABLE loans ADD qr_created_at DATETIME NULL AFTER qr_token_hash',
  'SELECT 1'
);
PREPARE qr_migration_stmt FROM @sql;
EXECUTE qr_migration_stmt;
DEALLOCATE PREPARE qr_migration_stmt;

SET @has_qr_index = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND INDEX_NAME = 'uq_loans_qr_token_hash'
);
SET @sql = IF(
  @has_qr_index = 0,
  'ALTER TABLE loans ADD UNIQUE KEY uq_loans_qr_token_hash (qr_token_hash)',
  'SELECT 1'
);
PREPARE qr_migration_stmt FROM @sql;
EXECUTE qr_migration_stmt;
DEALLOCATE PREPARE qr_migration_stmt;

SHOW COLUMNS FROM loans LIKE 'qr_%';
