# Secure JSON API

All endpoints are under `/api/v1`. Send a personal API token in the header:

```http
Authorization: Bearer ll_<token>
Accept: application/json
```

The API returns JSON using this envelope:

```json
{"ok":true,"data":{}}
```

Errors use `{"ok":false,"error":{"code":"...","message":"..."}}` and appropriate HTTP status codes. JSON write requests must use `Content-Type: application/json` and are limited to 1 MB.

## Create and revoke a token

From the project root, create a token for an existing user (the raw token is printed only once):

```powershell
& "E:\xampp\php\php.exe" scripts\create_api_token.php mhs1@lab.test student-demo 30
```

The final argument is expiry in days (1–365). Tokens are stored as SHA-256 hashes. Revoke a token by its printed ID:

```powershell
& "E:\xampp\php\php.exe" scripts\revoke_api_token.php 1
```

Never commit or share a raw API token. Generate one token per member/client and revoke it when no longer needed.

## Inventory API — Member feature 1

| Method | Endpoint | Access |
|---|---|---|
| GET | `/api/v1/items` | Any authenticated API role; supports `q`, `category_id`, `page` |
| GET | `/api/v1/items/{id}` | Any authenticated API role |
| POST | `/api/v1/items` | `staff`, `admin_lab` |
| PUT | `/api/v1/items/{id}` | `staff`, `admin_lab` |
| DELETE | `/api/v1/items/{id}` | `staff`, `admin_lab`; conflict if loan history references it |
| GET | `/api/v1/categories` | Any authenticated API role |
| GET | `/api/v1/categories/{id}` | Any authenticated API role |
| POST/PUT/DELETE | `/api/v1/categories[/{id}]` | `staff`, `admin_lab` |
| GET | `/api/v1/inventory/availability?date=YYYY-MM-DD` | Any authenticated API role |

The availability endpoint reads the Nager.Date holiday API through the shared holiday cache and reports whether the lab is open and the current item stock.

Example PowerShell request:

```powershell
$token = "ll_PASTE_TOKEN_HERE"
Invoke-RestMethod -Method Get `
  -Uri "http://localhost:8000/api/v1/items" `
  -Headers @{ Authorization = "Bearer $token"; Accept = "application/json" }
```

## Loan API — Member feature 2

| Method | Endpoint | Access |
|---|---|---|
| GET | `/api/v1/loans` | Students see their own loans; staff roles see all |
| GET | `/api/v1/loans/{id}` | Owner or staff roles |
| POST | `/api/v1/loans` | `mahasiswa`; body includes dates and item quantities |
| PUT | `/api/v1/loans/{id}` | Owner, and only while status is `pending` |
| DELETE | `/api/v1/loans/{id}` | Owner/staff; performs a status-based cancellation (soft delete) |
| POST | `/api/v1/loans/{id}/status` | Staff roles for approve/reject/borrow/return; owner may cancel pending |

Loan creation and update validate open dates using Nager.Date and enforce ownership and stock constraints.

Example create request body:

```json
{
  "borrow_date": "2026-12-21",
  "due_date": "2026-12-24",
  "items": [
    {"item_id": 1, "qty": 1},
    {"item_id": 2, "qty": 2}
  ]
}
```

## Return API — Member feature 3

| Method | Endpoint | Access |
|---|---|---|
| GET | `/api/v1/loans/{id}/return-summary` | Owner or staff roles; reads holiday data to count late business days |
| GET | `/api/v1/loans/{id}/return-checklist` | Owner or staff roles |
| PUT | `/api/v1/loans/{id}/return-checklist` | Staff roles |
| DELETE | `/api/v1/loans/{id}/return-checklist` | Staff roles; resets checklist and invalidates any open confirmation |
| GET | `/api/v1/loans/{id}/return-confirmation` | Owner or staff roles; returns confirmation status, never raw token hash |
| POST | `/api/v1/loans/{id}/return-confirmation` | Staff roles; creates a one-time student confirmation URL and QR image |
| DELETE | `/api/v1/loans/{id}/return-confirmation` | Staff roles; invalidates active session |
| POST | `/api/v1/returns/confirm` | `mahasiswa`; token must belong to that student's loan |

The return confirmation QR is generated via the external QRServer API. Final return still requires a complete checklist and the authenticated owner’s unexpired, unused confirmation.

## Security behavior

- Bearer token is random, expires, is revocable, and only its SHA-256 hash is stored.
- Every authenticated API request is rate limited to 120 requests per user per minute; excess requests receive HTTP 429 and `Retry-After`.
- Role checks and object-level ownership checks are enforced server-side.
- Writes use prepared statements, validation, database transactions where stock/checklist state changes, and bounded JSON bodies.
- The web UI continues to use session authentication and CSRF protection; Bearer tokens are for API clients.
- API exceptions return a generic JSON 500 response; technical details go to the server error log.

## Requirement mapping (replace these labels with the actual team names)

| Member feature | Relational CRUD | External API read/use | Secure API | Hardening |
|---|---|---|---|---|
| Member 1 — Inventory | Categories and items | Nager.Date via inventory availability | `/api/v1/items`, `/api/v1/categories` | Bearer token, staff-role writes, validation, prepared statements, rate limit |
| Member 2 — Loans | Loans and loan_items; cancel is documented soft-delete | Nager.Date for booking-date validation | `/api/v1/loans` | Owner checks, role checks, stock locking, rate limit |
| Member 3 — Returns | Checklist and return confirmations; delete invalidates/resets | QRServer image API and Nager.Date late-day summary | `/api/v1/loans/{id}/return-*`, `/api/v1/returns/confirm` | One-time token, expiry, checklist hash, owner checks, transactions, rate limit |

## Manual security test checklist

1. Create a token for a student and call `GET /api/v1/items`; expect HTTP 200 JSON.
2. Call `POST /api/v1/items` with the student token; expect HTTP 403.
3. Create tokens for two students. Student A requests Student B's loan; expect HTTP 403.
4. Create a token without the Bearer header or with a random token; expect HTTP 401 JSON.
5. Revoke a token with the CLI script; reuse it; expect HTTP 401.
6. Send malformed JSON or an invalid item/date; expect HTTP 400/422 JSON and no database change.
7. Exceed 120 requests per minute for a valid token; expect HTTP 429 and `Retry-After`.
8. Try finalizing a return without a complete checklist and student confirmation; expect HTTP 409.
