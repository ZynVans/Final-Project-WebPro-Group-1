-- Menambahkan kolom pengingat email tanpa bergantung pada migrasi Telegram lama.
-- Aman dijalankan berulang kali pada database yang sudah memiliki fitur QR/checklist.
USE lab_loans;

SET @has_due_reminder = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'loans'
    AND COLUMN_NAME = 'due_reminder_sent_at'
);

SET @sql = IF(
  @has_due_reminder = 0,
  'ALTER TABLE loans ADD due_reminder_sent_at DATETIME NULL AFTER due_date',
  'SELECT 1'
);
PREPARE email_merge_stmt FROM @sql;
EXECUTE email_merge_stmt;
DEALLOCATE PREPARE email_merge_stmt;

SHOW COLUMNS FROM loans LIKE 'due_reminder_sent_at';
