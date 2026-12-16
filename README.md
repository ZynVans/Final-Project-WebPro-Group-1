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
| External API | Indonesian public holiday calendar for booking dates |
| Secure API | JSON endpoints with token auth and object-level checks |
| Security hardening | Prepared statements, CSRF tokens, RBAC, rate limiting, audit log, security headers |

User management (register, login, roles: `mahasiswa`, `admin_lab`, `staff`) is shared by all modules. Staff acts as the super admin and can promote a student to `admin_lab` or demote an `admin_lab` back to `mahasiswa`.

## Getting started

1. Clone the repo.
2. Copy `.env.example` to `.env` and set your database credentials.
3. Import `database/schema.sql` (creates the `lab_loans` database with seed data).
   - For an existing database, run `database/migrations/002_holidays.sql` if needed, then `database/migrations/003_user_management.sql`.
4. For an existing database, apply `database/migrations/004_telegram_notifications.sql` if it was not applied before, then apply `database/migrations/005_email_notifications.sql` to remove the old Telegram field. New installs use the updated `database/schema.sql` and do not need these migrations.
5. To enable email, create a Resend account, verify a sender domain/address, then set `RESEND_API_KEY`, `MAIL_FROM`, and comma-separated `STAFF_NOTIFICATION_EMAILS` in `.env`. Despite the variable name, include the email addresses of both staff and admin_lab users who should receive new-request alerts; both roles can approve or reject requests. Student email addresses are taken from their existing user accounts. Never commit `.env`.
6. Schedule due reminders once daily, for example: `0 8 * * * /usr/bin/php /path/to/project/scripts/email_due_reminders.php`
7. Start the server from the project root:

   ```
   php -S localhost:8000 -t public
   ```

5. Open `http://localhost:8000`.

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
