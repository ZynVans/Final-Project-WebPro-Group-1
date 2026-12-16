-- Untuk database lab_loans yang SUDAH ada (tanpa menghapus data).
USE lab_loans;

CREATE TABLE IF NOT EXISTS holidays (
  holiday_date DATE NOT NULL PRIMARY KEY,
  name VARCHAR(150) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS holiday_sync (
  year SMALLINT UNSIGNED NOT NULL PRIMARY KEY,
  synced_at DATETIME NOT NULL
) ENGINE=InnoDB;
