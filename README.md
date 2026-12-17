# Final-Project-WebPro-Group-1

A web app for borrowing laboratory equipment. Students request items, staff approve loans and record returns, and the system blocks bookings on holidays and weekends. Built for the Web Programming final project.

## Stack

- PHP 8+ (no framework, PSR-4 style autoload)
- MySQL with PDO
- Session-based login for the web UI, token auth for the JSON API

## Project structure

```
public/index.php   entry point
src/Core/          database, router, auth, CSRF, helpers
src/Modules/       one folder per feature
database/          schema.sql and seed data
.env.example       environment template
```

## Features

| Requirement | Implementation |
|---|---|
| Relational CRUD | categories, items, loans, loan_items |
| External API | Indonesian public holiday calendar, QR image generation, and Resend email notifications |
| Secure API | JSON endpoints with token auth and object-level checks |
| Security hardening | Prepared statements, CSRF tokens, RBAC, rate limiting, audit log, security headers |

User management (register, login, roles: `mahasiswa`, `admin_lab`, `staff`) is shared by all modules. Staff acts as the super admin and can promote a student to `admin_lab` or demote an `admin_lab` back to `mahasiswa`.

## Getting started

1. Clone the repo.
2. Copy `.env.example` to `.env` and set your database credentials.
3. Import `database/schema.sql` (creates the `lab_loans` database with seed data). New installs already include every feature and do not need incremental migrations.
4. For an existing database, apply only the migrations that are missing from your current version:
   - `002_holidays.sql` and `003_user_management.sql` for older installations.
   - `004_qr_loans.sql`, `005_return_checklist.sql`, and `006_return_confirmations.sql` for QR and two-party returns.
   - `007_merge_email_notifications.sql` to add `due_reminder_sent_at` without depending on the old Telegram migration. Do not run `005_email_notifications.sql` unless `004_telegram_notifications.sql` was previously applied.
5. To enable email, create a Resend account, verify a sender domain/address, then set `RESEND_API_KEY` and `MAIL_FROM` in `.env`. New-request notifications automatically go to users currently having the `staff` or `admin_lab` role in the database; promotions and demotions take effect on the next request notification. Student email addresses are taken from their existing user accounts. Never commit `.env`.
6. Schedule due reminders once daily, for example: `0 8 * * * /usr/bin/php /path/to/project/scripts/email_due_reminders.php`
7. Start the server from the project root:

   ```
   php -S localhost:8000 -t public
   ```

8. Open `http://localhost:8000`.

Seed accounts (password `password123`):

| Role | Email |
|---|---|
| staff (super admin) | staff@lab.test |
| admin lab | adminlab@lab.test |
| mahasiswa | mhs1@lab.test |
| mahasiswa | mhs2@lab.test |

## User management

1. Login as `staff@lab.test`.
2. Open **Pengguna** in the navigation or visit `/staff/users`.
3. Click **Jadikan Admin Lab** on a student account.
4. Click **Turunkan ke Mahasiswa** on an admin lab account to revoke the role.
5. Ask the user to logout and login again after the role changes.

Only `staff` can access this page and its role-change actions.

## QR peminjaman

- QR dibuat melalui external QR API setelah peminjaman disetujui; email approval juga dikirim melalui Resend jika dikonfigurasi.
- Mahasiswa dapat membuka QR dari detail peminjaman berstatus `approved` atau `borrowed`.
- Admin Lab/Staff membuka `/loans/scan` untuk memindai dengan webcam atau memasukkan kode manual seperti `LL-00045`.
- Hasil scan hanya membuka detail peminjaman; perubahan status tetap memerlukan konfirmasi dan CSRF.
- Jika QR API tidak dapat dihubungi, approval dan email tetap berjalan serta kode manual tetap dapat digunakan.
- Gambar QR disimpan sebagai cache di `storage/qr/` dan disajikan melalui route yang memeriksa pemilik atau role Admin Lab/Staff.
- Kamera browser memerlukan izin pengguna dan dijalankan melalui `localhost` atau HTTPS.

## Checklist pengembalian

- Saat status `borrowed`, Admin Lab/Staff mengisi jumlah fisik yang kembali untuk setiap jenis barang.
- Checklist menyimpan petugas dan waktu pemeriksaan pada setiap baris barang.
- Permintaan konfirmasi hanya tersedia jika semua barang sudah diperiksa dan jumlah kembali sama dengan jumlah yang dipinjam.
- Stok baru dikembalikan saat konfirmasi akhir, bukan saat checklist disimpan.

## Konfirmasi pengembalian dua pihak

- Setelah checklist lengkap, Admin Lab memilih **Minta Konfirmasi Mahasiswa** untuk membuat QR satu kali yang berlaku 5 menit.
- Mahasiswa memindai QR tersebut, login dengan akun pemilik peminjaman, memeriksa daftar barang, lalu memilih **Saya Hadir dan Setuju**.
- Sistem mencatat waktu konfirmasi mahasiswa dan hanya mengizinkan akun pemilik peminjaman.
- Admin Lab baru dapat menyelesaikan pengembalian setelah konfirmasi mahasiswa tercatat.
- Token tidak dapat digunakan ulang, sesi yang diganti atau kedaluwarsa ditolak, dan perubahan checklist membatalkan konfirmasi aktif.
- Penyelesaian akhir memvalidasi kembali konfirmasi dan checklist sebelum status serta stok diubah dalam satu transaksi.
- Untuk QR yang dibuka dari HP, `APP_URL` pada `.env` harus berisi URL HTTPS ngrok atau domain aplikasi, bukan `localhost`.

## Team

| Member | Module |
|---|---|
| Valian Athalla Syahputra | ... |
| ... | ... |
| ... | ... |

## Workflow

- `main` holds working code only. Work on a feature branch and open a pull request.
- Schema changes go through `database/schema.sql` only.
- Never commit `.env`.
