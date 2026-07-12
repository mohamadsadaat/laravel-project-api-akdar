# Akdar patient API

Laravel 12 API v1 for the React Native patient app. Authentication uses Sanctum personal access tokens (`Authorization: Bearer <token>`); no cookie/session authentication is used by the mobile API.

## Run locally

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan storage:link
php artisan serve
```

The seeded patient is `ahmad@akdar.test` / `Password123!`. The database is SQLite at `database/database.sqlite`. In production, set a real database, `APP_URL`, mail transport, and a persistent private storage disk.

## API conventions

- Base URL: `/api/v1`
- Timestamps are ISO 8601. The application timezone defaults to `Asia/Damascus`.
- List responses use `{ data, links, meta }`; pass `per_page` (maximum 50, 100 for vital measurements).
- Validation uses Laravel's JSON `422` response. Authentication/authorization use `401`/`403`; ownership checks intentionally return `404` to avoid disclosing another patient's data.
- Avatars are public URLs. Medical attachments are stored on the private disk and their `download_url` requires the authenticated owner.

## Authentication examples

`POST /api/v1/auth/register`

```json
{
  "name": "أحمد",
  "email": "ahmad@example.com",
  "phone": "+963991000000",
  "password": "Password123!",
  "password_confirmation": "Password123!",
  "accepted_terms": true,
  "terms_version": "v1"
}
```

`POST /api/v1/auth/login` accepts `login` (email or phone; `email` is also accepted for compatibility), `password`, and optional `device_name`.

## Mobile endpoints

All endpoints below other than `auth/register`, `auth/login`, `auth/forgot-password`, and `auth/reset-password` require a patient Bearer token.

| Area | Endpoints |
| --- | --- |
| Account | `GET/PATCH /me`, `POST /me/avatar`, `GET /dashboard`, `POST /auth/logout` |
| Directory | `GET /specialties`, `GET /doctors?search=&specialty_id=`, `GET /doctors/{doctor}`, `GET /doctors/{doctor}/availability?date=YYYY-MM-DD&duration_minutes=30` |
| Appointments | `GET /appointments?scope=upcoming|past`, `POST /appointments`, `PATCH /appointments/{appointment}/cancel`, `PATCH /appointments/{appointment}/reschedule` |
| Health records | `GET /medical-records`, `GET /medical-records/{record}`, `GET /medical-records/{record}/prescription`, `GET /attachments/{attachment}/download` |
| Activity | `GET /vital-measurements?from=&to=`, `GET /notifications`, `PATCH /notifications/{notification}/read`, `POST /notifications/read-all`, `POST /device-tokens` |

Appointment creation takes `doctor_id`, `starts_at`, `duration_minutes`, and optional `reason`. The API acquires a doctor row lock inside a database transaction and then verifies schedule rules, time off, and overlapping pending/confirmed appointments before creating or rescheduling the appointment.

Medical-record and prescription creation routes are deliberately absent from the patient API. They must be added under a separate doctor/admin surface with its own authorization policy.

## React Native integration

Use a shared API client that saves the returned token securely and sends it on every request. Replace mock dashboard, doctors, appointments, records, measurements, and notifications with the matching endpoints above. Book from the availability slot string directly; call `cancel`/`reschedule` mutation endpoints and refresh the relevant paginated query after success.
