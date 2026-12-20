# API Reference

Every business endpoint, with its method, path, allowed roles, request, response and status codes.
This reference was written before implementation (FR-045). The OpenAPI document generated from the request
(FormRequest) and response (JsonResource) classes is served at `/docs/api` (JSON at `/docs/api.json`) outside
production, and the design contract is
[specs/002-clinic-booking-api/contracts/openapi.yaml](../specs/002-clinic-booking-api/contracts/openapi.yaml).
Error codes are listed in
[specs/002-clinic-booking-api/contracts/error-codes.md](../specs/002-clinic-booking-api/contracts/error-codes.md).

## Conventions

- All routes are under `/v1`. JSON in and out. Times are ISO-8601. Requests must include an
  offset or `Z`. Responses are always UTC `Z`.
- **Auth**: `Authorization: Bearer <accessToken>` unless the route is marked *public*.
- **Middleware order**: `auth.jwt` → `role:` (deny by default) → `uuid.params` → `owns:` →
  `idempotent` → request validation (FormRequest). Public auth routes use `rate.limit:` instead
  of `auth.jwt`. See [routes/api.php](../routes/api.php).
- **Non-owners** get the same 404 as a missing id. Admins bypass ownership.
- **Lists** take `?size=&cursor=` and return
  `{ data: [...], page: { size, hasMore, nextCursor } }`. `size` defaults to 20 and values
  above 100 are clamped to 100.
- **Idempotent** routes accept an optional `Idempotency-Key` header. A replayed response
  carries `Idempotency-Replayed: true`.
- Every error uses the 001 envelope `{ statusCode, code, message, correlationId, details? }`.
  The *Errors* column below lists only feature-specific codes. Every protected route can
  also return 401 `AUTHENTICATION_REQUIRED`, 403 `INSUFFICIENT_ROLE`, 400
  `VALIDATION_FAILED` and 500 `INTERNAL_ERROR`.

## Auth

| Method | Path | Roles | Request | Success | Errors |
| --- | --- | --- | --- | --- | --- |
| POST | `/v1/auth/register` | public, rate-limited | `{ email, password }` | 201 `UserResponse` | 409 `EMAIL_ALREADY_REGISTERED`, 429 `RATE_LIMITED` |
| POST | `/v1/auth/login` | public, rate-limited | `{ email, password }` | 200 `TokenPairResponse` | 401 `INVALID_CREDENTIALS`, 429 |
| POST | `/v1/auth/refresh` | public, rate-limited | `{ refreshToken }` | 200 `TokenPairResponse` | 401 `INVALID_REFRESH_TOKEN`, 429 |
| POST | `/v1/auth/logout` | public | `{ refreshToken }` | 204 (always) | none |

## Specialties

| Method | Path | Roles | Request | Success | Errors |
| --- | --- | --- | --- | --- | --- |
| GET | `/v1/specialties` | patient, doctor, admin | `?size&cursor` (sort `name` asc) | 200 page of `SpecialtyResponse` | 400 `INVALID_CURSOR` |
| POST | `/v1/specialties` | admin | `{ name }` | 201 `SpecialtyResponse` | 409 `SPECIALTY_NAME_TAKEN` |

## Doctors

| Method | Path | Roles | Request | Success | Errors |
| --- | --- | --- | --- | --- | --- |
| GET | `/v1/doctors` | patient, doctor, admin | `?specialtyId&size&cursor` (sort `displayName` asc) | 200 page of `DoctorResponse` | 400 `INVALID_CURSOR` |
| GET | `/v1/doctors/{doctorId}` | patient, doctor, admin | none | 200 `DoctorResponse` | 404 `DOCTOR_NOT_FOUND` |
| POST | `/v1/doctors` | admin | `{ email, password, displayName, specialtyId }` | 201 `DoctorResponse` | 409 `EMAIL_ALREADY_REGISTERED`, 422 `UNKNOWN_SPECIALTY` |
| PATCH | `/v1/doctors/{doctorId}` | admin | `{ displayName?, specialtyId? }` (at least one) | 200 `DoctorResponse` | 404 `DOCTOR_NOT_FOUND`, 422 `UNKNOWN_SPECIALTY` |
| GET | `/v1/doctors/{doctorId}/slots` | patient, doctor, admin | `?from&to&size&cursor` (`to > from`, at most 31 days; free future slots only, sort `startsAt` asc) | 200 page of `SlotResponse` | 404 `DOCTOR_NOT_FOUND`, 400 `INVALID_CURSOR` |

`doctorId` is the doctor's user id. The slug is returned in `DoctorResponse` but isn't
routable in this feature.

## Slots (doctor availability)

| Method | Path | Roles | Request | Success | Errors |
| --- | --- | --- | --- | --- | --- |
| POST | `/v1/slots` | doctor | `{ startsAt, endsAt }` | 201 `SlotResponse` | 409 `SLOT_OVERLAP`, 422 `SLOT_IN_PAST` |
| GET | `/v1/slots` | doctor (own slots), admin (all; optional `doctorId`) | `?from&to&doctorId&size&cursor` (sort `startsAt` asc; includes booked and past slots, excludes deleted ones) | 200 page of `OwnSlotResponse` (adds `isBooked`, `appointmentId`) | 400 `INVALID_CURSOR` |
| DELETE | `/v1/slots/{slotId}` | doctor + ownership (slot) | none | 204 | 404 `SLOT_NOT_FOUND`, 409 `SLOT_HAS_ACTIVE_BOOKING` |

For a doctor, `GET /v1/slots` is always scoped to their own id. A `doctorId` they send is
combined with that scope (AND), so it can only narrow the results.

## Appointments

| Method | Path | Roles | Request | Success | Errors |
| --- | --- | --- | --- | --- | --- |
| POST | `/v1/appointments` | patient, idempotent | `{ slotId }` | 201 `AppointmentResponse` | 404 `SLOT_NOT_FOUND`, 409 `SLOT_ALREADY_BOOKED`, 409 `PATIENT_TIME_CONFLICT`, 422 `SLOT_IN_PAST`, 409 `IDEMPOTENCY_REQUEST_IN_PROGRESS`, 422 `IDEMPOTENCY_KEY_MISMATCH` |
| GET | `/v1/appointments` | patient (own), doctor (on own slots), admin (all) | `?status&from&to&doctorId&patientId&sort&size&cursor`. `sort` is `startsAt` or `-startsAt` (default `startsAt`). `from`/`to` filter on slot start. | 200 page of `AppointmentResponse` | 400 `INVALID_CURSOR` |
| GET | `/v1/appointments/{appointmentId}` | any role + ownership (appointment) | none | 200 `AppointmentResponse` | 404 `APPOINTMENT_NOT_FOUND` |
| POST | `/v1/appointments/{appointmentId}/cancel` | patient + ownership, idempotent | none | 200 `AppointmentResponse` (cancelled) | 404 `APPOINTMENT_NOT_FOUND`, 409 `APPOINTMENT_NOT_ACTIVE`, 409 `APPOINTMENT_ALREADY_STARTED`, idempotency codes |
| POST | `/v1/appointments/{appointmentId}/reschedule` | patient + ownership, idempotent | `{ slotId }` | 200 `RescheduleResponse` `{ cancelled, booked }` | 404 `APPOINTMENT_NOT_FOUND` / `SLOT_NOT_FOUND`, 409 `APPOINTMENT_NOT_ACTIVE` / `APPOINTMENT_ALREADY_STARTED` / `SLOT_ALREADY_BOOKED` / `PATIENT_TIME_CONFLICT`, 422 `SLOT_IN_PAST` / `RESCHEDULE_SAME_SLOT`, idempotency codes |

Appointment ownership: a patient owns an appointment through `patient_id`, and a doctor owns
the appointments on their own slots. Cancel and reschedule are patient-only, so the role guard
rejects doctors before ownership is checked.

## Response shapes (summary; full schemas in OpenAPI)

- `UserResponse`: `{ id, email, role, createdAt }`. It never includes the password or hash.
- `TokenPairResponse`: `{ accessToken, accessTokenExpiresIn (seconds), refreshToken, refreshTokenExpiresAt, tokenType: "Bearer" }`
- `SpecialtyResponse`: `{ id, name }`
- `DoctorResponse`: `{ id, displayName, slug, specialty: { id, name } }`
- `SlotResponse`: `{ id, doctorId, startsAt, endsAt }`
- `OwnSlotResponse`: `SlotResponse` + `{ isBooked, appointmentId | null }`
- `AppointmentResponse`: `{ id, status, createdAt, cancelledAt | null, slot: { id, startsAt, endsAt }, doctor: { id, displayName, specialty: { id, name } }, patient?: { id, email } }`.
  The `patient` object is included for doctor and admin callers only.
- `RescheduleResponse`: `{ cancelled: AppointmentResponse, booked: AppointmentResponse }`

## Health (from 001, unchanged)

`GET /health/live` and `GET /health/ready` are public and unversioned. They satisfy the
reference file's "`/v1/health` checks the database" item. `ready` pings Postgres, the cache
Redis and the queue Redis and returns `{ status, checks: { database, redis, queue } }` with
`up`/`down` and a latency per dependency (503 when any is down).

## Laravel port additions

- `405 METHOD_NOT_ALLOWED` for a known path with the wrong method (appended to the error catalogue).
- A malformed path id (`{doctorId}`, `{slotId}`, `{appointmentId}`) is `400 VALIDATION_FAILED`
  naming the parameter.
