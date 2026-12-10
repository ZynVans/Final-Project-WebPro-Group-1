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

User management (register, login, roles: `mahasiswa`, `staff`, `admin`) is shared by all modules.

## Getting started

1. Clone the repo.
2. Copy `.env.example` to `.env` and set your database credentials.
3. Import `database/schema.sql` (creates the `lab_loans` database with seed data).
4. Start the server from the project root:

   ```
   php -S localhost:8000 -t public
   ```

5. Open `http://localhost:8000`.

Seed accounts (password `password123`):

| Role | Email |
|---|---|
| staff | staff@lab.test |
| mahasiswa | mhs1@lab.test |
| mahasiswa | mhs2@lab.test |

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
