# Contract: Error Codes Added by This Feature

The codes are appended to the `ErrorCode` enum (`src/lib/errors/error-code.enum.ts`) from 001.
The catalogue is **append-only**: never rename or remove a code, because clients localize by
it. The envelope is unchanged:
`{ statusCode, code, message, correlationId, details? }`. `details[].field` names the
offending input wherever one exists.

| Code | HTTP | When | `details[].field` |
| --- | --- | --- | --- |
| `AUTHENTICATION_REQUIRED` | 401 | Missing, malformed, expired or badly signed access token | none |
| `INSUFFICIENT_ROLE` | 403 | Authenticated, but the role isn't allowed on the route (includes routes without `@Roles`, deny by default) | none |
| `INVALID_CREDENTIALS` | 401 | Login with an unknown email **or** a wrong password. Same message for both. | none |
| `INVALID_REFRESH_TOKEN` | 401 | Refresh token unknown, revoked or expired | none |
| `RATE_LIMITED` | 429 | Auth rate limit exceeded. The response carries a `Retry-After` header. | none |
| `EMAIL_ALREADY_REGISTERED` | 409 | Register or create doctor with an existing email | `email` |
| `SPECIALTY_NAME_TAKEN` | 409 | Duplicate specialty name (case-insensitive) | `name` |
| `UNKNOWN_SPECIALTY` | 422 | `specialtyId` in a body doesn't exist | `specialtyId` |
| `DOCTOR_NOT_FOUND` | 404 | Unknown doctor id | none |
| `SLOT_NOT_FOUND` | 404 | Unknown or deleted slot, or a slot the caller doesn't own | none |
| `APPOINTMENT_NOT_FOUND` | 404 | Unknown appointment, or one the caller doesn't own | none |
| `SLOT_OVERLAP` | 409 | New slot overlaps one of the doctor's live slots (`ex_slots_doctor_id_period`) | `startsAt` |
| `SLOT_IN_PAST` | 422 | Creating a slot that starts in the past, or booking or rescheduling onto a slot that has started | `startsAt` or `slotId` |
| `SLOT_HAS_ACTIVE_BOOKING` | 409 | Deleting a slot that has an active appointment | none |
| `SLOT_ALREADY_BOOKED` | 409 | Booking or reschedule target already has an active appointment (`uq_appointments_slot_id_active`) | `slotId` |
| `PATIENT_TIME_CONFLICT` | 409 | The patient already has an active appointment that overlaps the target slot | `slotId` |
| `APPOINTMENT_NOT_ACTIVE` | 409 | Cancelling or rescheduling an appointment that is already cancelled | none |
| `APPOINTMENT_ALREADY_STARTED` | 409 | Cancelling or rescheduling once the slot's start time has passed | none |
| `RESCHEDULE_SAME_SLOT` | 422 | Reschedule target is the appointment's current slot | `slotId` |
| `IDEMPOTENCY_KEY_MISMATCH` | 422 | `Idempotency-Key` reused with a different request | `Idempotency-Key` |
| `IDEMPOTENCY_REQUEST_IN_PROGRESS` | 409 | A request with the same key is still being processed | `Idempotency-Key` |
| `INVALID_CURSOR` | 400 | Cursor malformed, signature invalid, or created for different filters or sort | `cursor` |

These codes from 001 are reused unchanged: `VALIDATION_FAILED` (400, DTO validation,
including unknown filter or sort fields and cross-field rules), `MALFORMED_REQUEST_BODY`,
`ROUTE_NOT_FOUND`, `PAYLOAD_TOO_LARGE`, `INTERNAL_ERROR` and `SERVICE_UNAVAILABLE`.

## Database error mapping

Mapping is by **constraint name**, never by message text. It lives in
`src/lib/database/pg-error.ts`: `isUniqueViolation(err, constraint)` and
`isExclusionViolation(err, constraint)`. Constraint names are constants in
`src/lib/constants/db-constraints.ts`.

| SQLSTATE | Constraint | Mapped to |
| --- | --- | --- |
| `23505` | `uq_users_email` | `EMAIL_ALREADY_REGISTERED` |
| `23505` | `uq_specialties_name_lower` | `SPECIALTY_NAME_TAKEN` |
| `23505` | `uq_appointments_slot_id_active` | `SLOT_ALREADY_BOOKED` |
| `23P01` | `ex_slots_doctor_id_period` | `SLOT_OVERLAP` |
| `23503` | `fk_doctors_specialty_id` | `UNKNOWN_SPECIALTY` |
| anything else | n/a | rethrown → `INTERNAL_ERROR` (logged in full, never returned to the client) |
