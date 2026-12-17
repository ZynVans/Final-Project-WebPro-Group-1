CREATE DATABASE IF NOT EXISTS lab_loans CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE lab_loans;

DROP TABLE IF EXISTS api_rate_limits, api_tokens, holiday_sync, holidays, return_confirmations, loan_items, loans, items, categories, users;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('mahasiswa','admin_lab','staff') NOT NULL DEFAULT 'mahasiswa',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE api_tokens (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  label VARCHAR(100) NOT NULL,
  token_prefix VARCHAR(16) NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NOT NULL,
  last_used_at DATETIME NULL,
  revoked_at DATETIME NULL,
  INDEX idx_api_tokens_user_active (user_id, revoked_at, expires_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE api_rate_limits (
  user_id INT UNSIGNED PRIMARY KEY,
  window_started_at DATETIME NOT NULL,
  request_count INT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id INT UNSIGNED NOT NULL,
  name VARCHAR(150) NOT NULL,
  total_stock INT UNSIGNED NOT NULL DEFAULT 0,
  available_stock INT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE loans (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  status ENUM('pending','approved','borrowed','returned','rejected','cancelled') NOT NULL DEFAULT 'pending',
  borrow_date DATE NOT NULL,
  due_date DATE NOT NULL,
  due_reminder_sent_at DATETIME NULL,
  approved_by INT UNSIGNED NULL,
  qr_token_hash CHAR(64) NULL,
  qr_created_at DATETIME NULL,
  returned_by INT UNSIGNED NULL,
  returned_at DATETIME NULL,
  UNIQUE KEY uq_loans_qr_token_hash (qr_token_hash),
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (approved_by) REFERENCES users(id),
  FOREIGN KEY (returned_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE loan_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  loan_id INT UNSIGNED NOT NULL,
  item_id INT UNSIGNED NOT NULL,
  qty INT UNSIGNED NOT NULL,
  returned_qty INT UNSIGNED NOT NULL DEFAULT 0,
  checked_by INT UNSIGNED NULL,
  checked_at DATETIME NULL,
  FOREIGN KEY (loan_id) REFERENCES loans(id) ON DELETE CASCADE,
  FOREIGN KEY (item_id) REFERENCES items(id),
  FOREIGN KEY (checked_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE return_confirmations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  loan_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  checklist_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  student_confirmed_at DATETIME NULL,
  admin_confirmed_at DATETIME NULL,
  admin_id INT UNSIGNED NULL,
  created_by INT UNSIGNED NOT NULL,
  invalidated_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_return_confirmations_loan (loan_id),
  FOREIGN KEY (loan_id) REFERENCES loans(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES users(id),
  FOREIGN KEY (admin_id) REFERENCES users(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- Cache hari libur dari API eksternal (Nager.Date)
CREATE TABLE holidays (
  holiday_date DATE NOT NULL PRIMARY KEY,
  name VARCHAR(150) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE holiday_sync (
  year SMALLINT UNSIGNED NOT NULL PRIMARY KEY,
  synced_at DATETIME NOT NULL
) ENGINE=InnoDB;

-- Seed (password semua akun: password123)
INSERT INTO users (name, email, password_hash, role) VALUES
 ('Staff Utama', 'staff@lab.test',    '$2b$10$j7KmYI9OGqOVddiJeWDO1OuXHjtSeFwZU1Ztsekvau9i1VTs2xiYi', 'staff'),
 ('Admin Lab',   'adminlab@lab.test', '$2b$10$j7KmYI9OGqOVddiJeWDO1OuXHjtSeFwZU1Ztsekvau9i1VTs2xiYi', 'admin_lab'),
 ('Mahasiswa 1', 'mhs1@lab.test',     '$2b$10$j7KmYI9OGqOVddiJeWDO1OuXHjtSeFwZU1Ztsekvau9i1VTs2xiYi', 'mahasiswa'),
 ('Mahasiswa 2', 'mhs2@lab.test',     '$2b$10$j7KmYI9OGqOVddiJeWDO1OuXHjtSeFwZU1Ztsekvau9i1VTs2xiYi', 'mahasiswa');

INSERT INTO categories (name) VALUES ('Elektronika'), ('Jaringan'), ('Pengukuran');

INSERT INTO items (category_id, name, total_stock, available_stock) VALUES
 (1, 'Arduino Uno',          10, 10),
 (1, 'Breadboard',           15, 15),
 (2, 'Router Cisco',          5,  5),
 (2, 'Kabel LAN Crimping',    8,  8),
 (3, 'Oscilloscope',          3,  3),
 (3, 'Multimeter Digital',    6,  6);
