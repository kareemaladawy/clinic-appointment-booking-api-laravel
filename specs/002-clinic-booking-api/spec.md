# Feature Specification: Clinic Booking API

**Feature Branch**: `002-clinic-booking-api` (spec directory; branch is the user's choice)

**Created**: 2026-12-20

**Status**: Draft

**Input**: User description: "Build the backend for a small clinic chain: patients register and
log in, browse doctors and their free slots, and book, reschedule or cancel appointments; doctors
manage their availability; admins manage doctors and see everything. It is a versioned REST API
(/v1) on PostgreSQL in NestJS. Design a normalised schema, write every schema change as a
migration, add indexes and justify them with query plans, and use transactions so the same slot
can never be booked twice. Take a look at product-specs-and-phases.txt and
acceptance-criteria.txt for reference"

## Context

This feature builds on [001-project-foundation](../001-project-foundation/spec.md), which
already provides configuration validation, structured logging, correlation ids, the error
envelope, health checks, migration tooling and CI. This feature adds the business capability:
accounts, roles, doctors, availability and appointments.

Reference material: [product-specs-and-phases.txt](../../product-specs-and-phases.txt) and
[acceptance-criteria.txt](../../acceptance-criteria.txt). Every acceptance criterion in that
file maps to at least one scenario or success criterion below.

The user explicitly asked for a relational database, schema migrations, indexes backed by
query plans and transactional booking. Those are stated as constraints and deliverables here.
Everything else stays at the level of behavior.

## Clarifications

### Session 2026-12-20

- Q: Can a patient hold two active appointments whose times overlap (for example with two
  different doctors)? → A: No. Same-time bookings are prohibited for a patient, on booking and
  on reschedule.
- Q: Which pagination style do list endpoints use? → A: Cursor pagination.

## Actors

- **Patient**: registers themselves, browses doctors and free slots, and manages their own
  appointments.
- **Doctor**: an account created by an admin. Manages their own availability slots and sees
  their own schedule.
- **Admin**: creates and manages doctors and specialties, and can view all appointments.
- **Visitor**: an unauthenticated caller. Can only register, log in and refresh a session.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Patients register, log in and keep a session (Priority: P1)

A new patient registers with an email and password, then logs in. They receive a short-lived
access credential that identifies them and their role, plus a longer-lived refresh credential.
When the access credential expires, they exchange the refresh credential for a new pair. The
old refresh credential then stops working. When they log out, their refresh credential is
revoked. A failed login never reveals whether the email is registered.

**Why this priority**: every other story needs an authenticated caller with a known role.

**Independent Test**: register, log in, decode the access credential and check its user id and
role. Refresh and confirm the old refresh credential is rejected. Log out and confirm the
refresh credential no longer works. Log in with a wrong password and with an unknown email and
confirm both responses are identical.

**Acceptance Scenarios**:

1. **Given** an unused email and a valid password, **When** a visitor registers, **Then** a
   patient account is created and the response contains no password or password hash.
2. **Given** an email that is already registered, **When** a visitor registers with it,
   **Then** the request is rejected with a conflict error and a stable error code.
3. **Given** a registered patient, **When** they log in with the correct password, **Then**
   they receive an access credential that decodes to their user id and the patient role and
   expires after the configured lifetime (15 minutes in the reference setup), plus a refresh
   credential.
4. **Given** a registered patient, **When** they log in with a wrong password, **Then** they
   receive 401 with the same code and message as for an unknown email.
5. **Given** a valid refresh credential, **When** it is exchanged, **Then** a new access and
   refresh pair is issued and the used refresh credential is revoked.
6. **Given** a revoked, expired or unknown refresh credential, **When** it is exchanged,
   **Then** the request is rejected with 401.
7. **Given** a logged-in user, **When** they log out, **Then** their refresh credential is
   revoked and can no longer be exchanged.
8. **Given** an invalid email format or a password outside the allowed length, **When** a
   visitor registers, **Then** they receive a validation error naming the invalid field.
9. **Given** repeated login or registration attempts from one source beyond the configured
   limit, **When** another attempt is made, **Then** it is rejected with 429 and a stable code
   until the window resets.

---

### User Story 2 - Every endpoint enforces roles and ownership (Priority: P1)

Each endpoint declares which roles may call it. Patients can see only their own appointments,
doctors only their own slots and schedule, and admins everything. A caller with no credential,
an expired credential or a tampered credential is rejected as unauthenticated. A caller with
the wrong role is rejected as forbidden. A caller asking for someone else's resource never
receives its data.

**Why this priority**: clinic data is personal health information. A leak is the worst
failure this system can have.

**Independent Test**: with a patient credential, call a doctor-only and an admin-only endpoint
and expect 403. Call any protected endpoint without a credential and expect 401. As patient A,
request patient B's appointment and expect 404 with no appointment data. (The reference
criterion allows 403 or 404; 404 is chosen so callers can't tell whether the id exists.)

**Acceptance Scenarios**:

1. **Given** no credential, or an expired or tampered one, **When** any protected endpoint is
   called, **Then** the response is 401 with a stable code.
2. **Given** a patient credential, **When** a doctor-only or admin-only endpoint is called,
   **Then** the response is 403 with a stable code.
3. **Given** patient A's credential, **When** A requests, cancels or reschedules patient B's
   appointment, **Then** the response is 404 and contains none of B's data.
4. **Given** doctor X's credential, **When** X tries to delete doctor Y's slot, **Then** the
   response is 404 and the slot is unchanged.
5. **Given** an admin credential, **When** any appointment or slot is requested, **Then** it
   is returned.

---

### User Story 3 - Admins create doctors and specialties (Priority: P1)

An admin creates specialties (for example Cardiology) and creates doctor accounts. Creating a
doctor creates a login for them with the doctor role and a doctor profile with a display name
and one specialty. Admins can update a doctor's display name and specialty.

**Why this priority**: without doctors there is nothing to book.

**Independent Test**: as admin, create a specialty and a doctor, then log in as that doctor
and confirm the credential carries the doctor role. Confirm a patient cannot create either.

**Acceptance Scenarios**:

1. **Given** an admin, **When** they create a specialty with a unique name, **Then** it is
   created. A duplicate name is rejected with a conflict and a stable code.
2. **Given** an admin and an existing specialty, **When** they create a doctor with an unused
   email, an initial password, a display name and the specialty, **Then** a doctor account and
   profile are created together, or neither is created if any part fails.
3. **Given** a doctor-creation request naming a specialty that does not exist, **When** it is
   processed, **Then** it is rejected with a validation error naming the specialty field.
4. **Given** an admin, **When** they update a doctor's display name or specialty, **Then**
   the change is saved and appears in doctor listings.

---

### User Story 4 - Doctors manage their availability (Priority: P1)

A doctor creates availability slots, each with a start and end time, and deletes slots they no
longer offer. A slot cannot overlap another of the same doctor's slots, cannot be in the past,
and must end after it starts. A slot that has an active booking cannot be deleted. A doctor can
list their own slots with each slot's booking state.

**Why this priority**: free slots are the inventory patients book against.

**Independent Test**: as a doctor, create a slot, try to create an overlapping one (rejected),
list own slots, delete a free slot, and try to delete a booked slot (rejected).

**Acceptance Scenarios**:

1. **Given** a doctor, **When** they create a future slot that ends after it starts and
   overlaps none of their slots, **Then** the slot is created.
2. **Given** a doctor with an existing slot, **When** they create a slot that overlaps it
   even partially, **Then** the request is rejected with 409 and a stable code. Slots that
   only touch (one ends exactly when the next starts) are allowed.
3. **Given** a slot whose end is not after its start, or whose start is in the past, **When**
   it is created, **Then** the request is rejected with a validation error naming the field.
4. **Given** a free slot, **When** its doctor deletes it, **Then** it disappears from every
   free-slot listing.
5. **Given** a slot with an active booking, **When** its doctor tries to delete it, **Then**
   the request is rejected with 409 and a stable code, and the booking is unaffected.
6. **Given** two overlapping slot creations for the same doctor submitted at the same moment,
   **When** both are processed, **Then** exactly one succeeds.

---

### User Story 5 - Anyone logged in can browse doctors and free slots (Priority: P1)

Any authenticated user lists doctors, optionally filtered by specialty, and lists one doctor's
free slots in a date range. A free slot is one that starts in the future and has no active
booking. Both lists use cursor pagination with a bounded page size and return pagination
metadata.

**Why this priority**: patients must find a slot before they can book it.

**Independent Test**: list doctors with and without a specialty filter. Request
`size=1000` and confirm no more than the documented maximum is returned with metadata. List a
doctor's free slots for a range and confirm booked, deleted and past slots are absent.

**Acceptance Scenarios**:

1. **Given** doctors in several specialties, **When** a user lists doctors filtered by one
   specialty, **Then** only doctors in that specialty are returned.
2. **Given** a page size above the maximum, **When** a list is requested, **Then** at most
   the maximum number of items is returned, and the response includes the page size, whether
   more items exist, and a cursor for the next page (absent on the last page).
3. **Given** a next-page cursor from a previous response, **When** the same list is requested
   with it, **Then** the following items are returned with no duplicates or gaps, even if
   items were added before the cursor position in the meantime.
4. **Given** a doctor with free, booked, past and deleted slots, **When** a user lists that
   doctor's free slots for a range, **Then** only future slots without an active booking in
   that range are returned, ordered by start time.
5. **Given** a slot whose booking was cancelled, **When** free slots are listed, **Then**
   that slot appears as free again.
6. **Given** a range whose end is before its start, or which is longer than the maximum
   range, **When** free slots are requested, **Then** a validation error names the invalid
   parameter.
7. **Given** an unknown doctor id, **When** its free slots are requested, **Then** the
   response is 404.
8. **Given** an unknown filter or sort field, **When** a list is requested, **Then** a
   validation error names the field.
9. **Given** a malformed or tampered cursor, or a cursor reused with different filters or
   sort, **When** a list is requested, **Then** a validation error names the cursor
   parameter.

---

### User Story 6 - Patients book a slot, and a slot is never double-booked (Priority: P1)

A patient books a free slot. The system guarantees that a slot has at most one active booking,
even when many patients try to book it at the same instant. Exactly one request succeeds. Every
other request receives 409 with the standard error body. A client that retries a booking with
the same idempotency key gets the original result back instead of a second booking or an error.

**Why this priority**: this is the core promise of the product and the hardest correctness
guarantee.

**Independent Test**: fire 20 concurrent booking requests from different patients for one
free slot. Confirm exactly 1 success, 19 responses with status 409, and exactly one active
booking for that slot in storage.

**Acceptance Scenarios**:

1. **Given** a free future slot, **When** a patient books it, **Then** an active appointment
   is created and returned with doctor and slot details.
2. **Given** a slot that already has an active booking, **When** another patient books it,
   **Then** the response is 409 with a stable "slot already booked" code.
3. **Given** 20 simultaneous booking requests for the same free slot, **When** they are
   processed, **Then** exactly 1 succeeds, 19 receive 409, and storage holds exactly one
   active appointment for that slot.
4. **Given** a slot in the past, or a deleted or unknown slot, **When** a patient tries to
   book it, **Then** the request is rejected with a stable code (past: 422; unknown or
   deleted: 404).
5. **Given** a booking request repeated with the same idempotency key and the same body,
   **When** it is processed again, **Then** the original response is returned and no second
   appointment exists.
6. **Given** the same idempotency key reused with a different body, **When** it is processed,
   **Then** it is rejected with a stable code.
7. **Given** a doctor or admin credential, **When** the booking endpoint is called, **Then**
   the response is 403.
8. **Given** a patient with an active appointment, **When** they book another slot whose time
   overlaps it, with the same or a different doctor, **Then** the response is 409 with a
   stable "patient time conflict" code and no appointment is created. Slots that only touch
   (one ends exactly when the next starts) are allowed.
9. **Given** one patient sending simultaneous bookings for two overlapping slots with
   different doctors, **When** both are processed, **Then** at most one succeeds and the
   other receives 409.

---

### User Story 7 - Patients cancel and reschedule atomically (Priority: P1)

A patient cancels an upcoming appointment, which frees the slot for others. A patient
reschedules an upcoming appointment to another free slot. Rescheduling is all-or-nothing: it
never leaves the patient with zero bookings or two bookings. If the target slot is taken, the
reschedule fails and the original appointment stays active.

**Why this priority**: changing plans is part of the core booking loop, and a half-finished
reschedule would lose a patient their appointment.

**Independent Test**: book slot A, reschedule to free slot B, and confirm A is free and B is
booked. Then try to reschedule to a slot another patient holds and confirm 409 with the
original appointment still active. Cancel and confirm the slot is listed as free again.

**Acceptance Scenarios**:

1. **Given** an active future appointment, **When** its patient cancels it, **Then** its
   status becomes cancelled with a cancellation time, and its slot appears as free.
2. **Given** an already cancelled appointment, or one whose slot has started, **When** its
   patient tries to cancel it, **Then** the request is rejected with 409 and a stable code.
3. **Given** an active future appointment and a different free future slot, **When** the
   patient reschedules to it, **Then** the original appointment is cancelled, a new active
   appointment exists for the new slot, and the old slot is free. All of this happens as one
   step.
4. **Given** a target slot that already has an active booking, **When** the patient
   reschedules to it, **Then** the response is 409 and the original appointment is still
   active and unchanged.
5. **Given** two simultaneous reschedules by different patients to the same free slot,
   **When** both are processed, **Then** exactly one succeeds and the other patient's
   original appointment is still active.
6. **Given** a cancel or reschedule repeated with the same idempotency key, **When** it is
   processed again, **Then** the original response is returned with no further change.
7. **Given** a patient with appointments A and B, **When** they reschedule A to a slot that
   overlaps B, **Then** the response is 409 with the "patient time conflict" code and A is
   still active. Overlap with A itself (the appointment being replaced) does not count.

---

### User Story 8 - Each role sees the right list of appointments (Priority: P2)

Any authenticated user lists "their" appointments, and the system decides what that means from
the caller's role. A patient sees their own bookings. A doctor sees the bookings on their own
slots. An admin sees all bookings. Each entry includes the doctor, specialty, slot times and
status. The list is paginated, can be filtered by status and date range, and an admin can also
filter by doctor or patient.

**Why this priority**: important for everyday use, but booking works without it.

**Independent Test**: create bookings for two patients with two doctors. As each patient,
each doctor and the admin, list appointments and confirm each sees exactly the expected set,
with details included and no per-row lookups needed by the client.

**Acceptance Scenarios**:

1. **Given** bookings for several patients, **When** a patient lists appointments, **Then**
   only their own are returned.
2. **Given** bookings across several doctors, **When** a doctor lists appointments, **Then**
   only bookings on their slots are returned, including the patient's identity.
3. **Given** an admin, **When** they list appointments filtered by doctor, patient, status or
   date range, **Then** all matching appointments are returned.
4. **Given** any caller, **When** they fetch a single appointment they are allowed to see,
   **Then** it is returned with doctor, specialty and slot details.

---

### User Story 9 - Engineers can trust and evolve the schema (Priority: P2)

The team needs evidence that the data model is sound and fast at realistic volume, and that
the schema can change without downtime. The schema is normalised, created only by ordered
migration files, and every index is justified by a recorded query plan. A data generator loads
realistic volume, and a documented three-step change shows how to add a required column to a
live table.

**Why this priority**: the user explicitly asked for this, but it supports the product rather
than being user-facing.

**Independent Test**: run all migrations on an empty database, roll them back and re-apply
them. Load the reference volume and run the free-slots and my-appointments queries with
query-plan output, before and after the index migration, and compare.

**Acceptance Scenarios**:

1. **Given** an empty database, **When** all migrations run in order, **Then** the full
   schema exists, and rolling back and re-applying succeeds.
2. **Given** the reference data volume, **When** the free-slots query plan is captured after
   the index migration, **Then** it uses an index scan, and the recorded timing is lower than
   the timing captured before.
3. **Given** the three-step slug change, **When** it is applied to a populated table, **Then**
   every doctor ends up with a unique, non-empty slug, and at no point is the table locked
   for the duration of the backfill.

---

### Edge Cases

- **Slot starts while a booking request is in flight:** booking is checked against the time
  at which the booking is committed. A slot that has started cannot be booked.
- **Reschedule to the same slot:** rejected with a validation error. It is not a no-op.
- **Reschedule of a past or cancelled appointment:** rejected with 409 and a stable code.
- **Doctor deletes a slot while a patient books it:** exactly one wins. Either the slot is
  deleted and the booking fails with 404, or the booking succeeds and the deletion fails with
  409.
- **Slot whose past bookings were all cancelled:** can be deleted. The cancelled history stays
  viewable.
- **Refresh credential reused after rotation:** rejected with 401.
- **Password reset or email change:** out of scope (see Assumptions).
- **Patient account requesting a doctor's slot list for a range that includes the past:**
  past slots are simply excluded. It is not an error.
- **Cursor pointing past the last item** (for example the last item was deleted): returns an
  empty page with no next cursor, not an error.
- **Patient time conflict with a cancelled appointment:** cancelled appointments never block a
  new booking.
- **Malformed ids** (wrong format) in a path: rejected with a validation error, not 500.
- **Login timing:** a login for an unknown email takes about as long as one with a wrong
  password, so timing does not reveal which emails exist.

## Requirements *(mandatory)*

### Functional Requirements

#### Accounts & sessions

- **FR-001**: Visitors MUST be able to register as patients with an email and a password.
  Emails MUST be unique case-insensitively. Passwords MUST be 8 to 72 characters.
- **FR-002**: Passwords MUST be stored only as a slow, salted one-way hash. The cost factor
  MUST come from configuration.
- **FR-003**: Login MUST return a short-lived access credential carrying the user id and role,
  with a configured lifetime (15 minutes in the reference setup), and a random refresh
  credential.
- **FR-004**: Refresh credentials MUST be stored only as a hash, with an expiry and a
  revocation time. Raw refresh credentials MUST never be stored or logged.
- **FR-005**: Exchanging a refresh credential MUST rotate it: issue a new pair and revoke the
  used one. Revoked, expired or unknown refresh credentials MUST be rejected with 401.
- **FR-006**: Logout MUST revoke the presented refresh credential.
- **FR-007**: Login MUST return the same status, code and message for an unknown email and a
  wrong password, and MUST perform a password-hash comparison in both cases.
- **FR-008**: Login, registration and refresh MUST be rate limited per source, across all
  running instances, with limits from configuration. Exceeding a limit MUST return 429.

#### Access control

- **FR-009**: Three roles MUST exist: patient, doctor and admin. Every user has exactly one
  role.
- **FR-010**: Every endpoint except register, login, refresh and health MUST require a valid
  access credential. Missing, expired or tampered credentials MUST return 401.
- **FR-011**: Every protected endpoint MUST declare its allowed roles. A caller with another
  role MUST receive 403.
- **FR-012**: Ownership MUST be enforced for "my own appointment" (patients) and "my own
  slot" (doctors). A non-owner MUST receive 404 and no resource data. Admins bypass
  ownership.

#### Specialties & doctors

- **FR-013**: Admins MUST be able to create specialties with a unique name. Any authenticated
  user MUST be able to list specialties.
- **FR-014**: Admins MUST be able to create a doctor, which creates a doctor-role account and a
  doctor profile (display name, one specialty) in a single all-or-nothing operation.
- **FR-015**: Admins MUST be able to update a doctor's display name and specialty.
- **FR-016**: Any authenticated user MUST be able to list doctors, filtered by specialty, and
  view one doctor's profile.

#### Availability slots

- **FR-017**: Doctors MUST be able to create slots for themselves with a start and end time.
  The end MUST be after the start, the start MUST be in the future, and the duration MUST be
  between 5 minutes and 8 hours.
- **FR-018**: A doctor's slots MUST NOT overlap. This MUST be enforced by the data store
  itself, so concurrent creations cannot produce an overlap. Overlap MUST return 409.
- **FR-019**: Doctors MUST be able to delete their own slots. Deleting a slot with an active
  booking MUST return 409. Deleting a slot with only cancelled bookings MUST succeed and keep
  that booking history.
- **FR-020**: Doctors MUST be able to list their own slots, including each slot's booking
  state.
- **FR-021**: Any authenticated user MUST be able to list a doctor's free slots for a date
  range. A free slot starts in the future, has not been deleted, and has no active booking.
  Results are ordered by start time. The range MUST be at most 31 days.

#### Appointments

- **FR-022**: Patients MUST be able to book a free slot. Doctors and admins MUST NOT book.
- **FR-023**: A slot MUST have at most one active appointment at any time. This MUST be
  enforced by the data store itself, not only by application checks. A booking that loses a
  race MUST return 409 with the standard error body.
- **FR-023a**: A patient MUST NOT hold two active appointments whose slot times overlap, with
  any doctor. This MUST be checked on booking and on reschedule (ignoring the appointment
  being replaced), MUST hold under concurrent requests from the same patient, and MUST return
  409 with a "patient time conflict" code. Touching slots are not an overlap.
- **FR-024**: Booking, cancellation and rescheduling MUST each run as one transaction. Any
  failure MUST leave no partial change.
- **FR-025**: Patients MUST be able to cancel their own active future appointments. A
  cancellation MUST record the status and cancellation time and free the slot.
- **FR-026**: Patients MUST be able to reschedule their own active future appointment to a
  different free future slot of any doctor. The old appointment is cancelled and a new one
  booked in one transaction. If the target slot is taken, the result MUST be 409 and the
  original appointment MUST remain active.
- **FR-027**: Booking, cancellation and rescheduling MUST honor an idempotency key supplied by
  the client. A repeat with the same key and body MUST replay the original response. A repeat
  with the same key and a different body MUST be rejected with a stable code.
- **FR-028**: The appointment list MUST be scoped by role: patients see their own, doctors see
  those on their slots, admins see all. Each entry MUST include doctor display name,
  specialty, slot start and end, status, and (for doctors and admins) the patient identity.
- **FR-029**: Authorized callers MUST be able to fetch a single appointment by id, subject to
  FR-012.
- **FR-030**: Appointment status MUST be one of a fixed set: active or cancelled.

#### Lists, errors, versioning

- **FR-031**: Every list endpoint MUST use cursor pagination with a page size parameter
  (default 20, maximum 100). Larger requests MUST be clamped to 100. Every list response MUST
  include the page size, a has-more flag and an opaque next-page cursor (absent on the last
  page). Total counts are not returned.
- **FR-031a**: Cursors MUST be opaque to clients, tamper-evident, and bound to the list's sort
  and filters. Ordering MUST be stable (a unique tie-breaker after the sort field), so paging
  never skips or repeats items. Malformed, tampered or mismatched cursors MUST return a
  validation error naming the cursor parameter.
- **FR-032**: List filters and sort fields MUST be allowlisted per endpoint. Unknown fields
  MUST return a validation error naming the field.
- **FR-033**: All business routes MUST live under `/v1`.
- **FR-034**: All errors MUST use the envelope from feature 001, with a stable code for every
  distinct failure in this spec: duplicate email, invalid credentials, invalid or revoked
  refresh credential, rate limited, forbidden, not found, slot overlap, slot in the past, slot
  has active booking, slot already booked, patient time conflict, appointment not active,
  appointment already started, idempotency key mismatch, invalid cursor, and validation
  failure.
- **FR-035**: Validation failures MUST return 400 or 422 and name every invalid field.

#### Data & schema

- **FR-036**: The data model MUST cover users, refresh credentials, specialties, doctors,
  slots and appointments, and MUST be in third normal form: no repeated groups and no fact
  stored twice.
- **FR-037**: The schema MUST be created and changed only through ordered, reversible
  migration files. Seed data MUST be separate from migrations.
- **FR-038**: Integrity MUST be enforced in the data store: foreign keys, NOT NULL, unique
  rules, a check that every slot's end is after its start, the per-doctor non-overlap rule,
  and the one-active-appointment-per-slot rule.
- **FR-039**: All times MUST be stored with time zone, in UTC.
- **FR-040**: Indexes MUST be derived from the read patterns. At minimum: one matching the
  free-slots query (doctor, then start time), one supporting a patient's appointment list,
  and an index backing the one-active-appointment-per-slot rule. Each index MUST be justified
  by a before/after query plan.
- **FR-041**: A doctor slug MUST be introduced as a zero-downtime change in three migrations:
  add the column as optional, backfill it in batches from the display name outside the
  migration, then make it required and unique.

#### Tooling & documentation deliverables

- **FR-042**: A seed script MUST create one admin, three doctors and two weeks of slots for
  local development.
- **FR-043**: A volume generator MUST create about 200 doctors, 500,000 slots and 200,000
  appointments.
- **FR-044**: A concurrency script MUST fire 20 parallel booking requests for one slot and
  print the count of successes and of each failure status.
- **FR-045**: The repository MUST include:
  - an endpoint reference (method, path, allowed roles, request, response, status codes),
    written before implementation;
  - an entity diagram with a third-normal-form check;
  - a decision record on relational versus non-relational storage, naming one part that a
    document or key-value store could suit;
  - a recorded pagination decision (style, maximum, envelope, reasons);
  - query plans with before and after timings for the free-slots and my-appointments queries,
    plus the cost of each index and one index considered and rejected;
  - an explanation of why the slug change takes three steps;
  - a comparison of REST, GraphQL and gRPC for this API;
  - a README with setup steps, the entity diagram and example calls for the main flow.

#### Tests

- **FR-046**: Unit tests MUST cover slot-overlap detection, pagination parameter and cursor
  parsing, credential expiry, the role check and the booking, cancel and reschedule business
  rules, including the patient time-conflict rule.
- **FR-047**: Integration tests MUST start from a migrated empty database and exercise the
  HTTP API: register and login, role denial, ownership denial, booking, double booking (409),
  patient time conflict (409, including concurrent requests), cancel, reschedule (success,
  taken target and time conflict), pagination clamping, cursor paging without gaps or
  duplicates, invalid cursors and idempotent replay.
- **FR-048**: The whole suite MUST run with one command and reset the database between tests.

### Key Entities

- **User**: an account that can log in. Email (unique), password hash, role, created time.
- **Refresh credential**: a revocable session token belonging to one user. Stored hash, expiry,
  revocation time.
- **Specialty**: a medical field, such as Cardiology. Unique name.
- **Doctor**: the bookable profile of a user with the doctor role. One user, one specialty,
  display name, and later a unique slug.
- **Slot**: a period a doctor is available. Doctor, start, end, and a deletion marker if
  removed. A doctor's slots never overlap.
- **Appointment**: a patient's booking of a slot. Slot, patient, status (active or
  cancelled), created time, cancellation time. A slot has at most one active appointment, and
  may have any number of cancelled ones. A patient's active appointments never overlap in
  time.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: In the 20-way concurrent booking test, 100% of runs produce exactly 1 success and
  19 conflict responses, and exactly one active booking for the slot.
- **SC-002**: In 100% of tested reschedules to a taken slot, the patient keeps their original
  booking. No test run ever ends with a patient holding zero or two bookings from one
  reschedule.
- **SC-002a**: In 100% of tests, including concurrent ones, no patient ends up with two
  active appointments that overlap in time.
- **SC-003**: 100% of cross-role and cross-owner requests in the test suite are denied, and
  none returns another user's data.
- **SC-004**: Wrong-password and unknown-email logins are indistinguishable in status, code
  and message in 100% of tests.
- **SC-005**: At the reference volume (200 doctors, 500,000 slots, 200,000 appointments), 95%
  of free-slot and my-appointment list requests complete in under 300 ms.
- **SC-006**: At the reference volume, booking, cancelling and rescheduling complete in under
  200 ms for 95% of requests.
- **SC-007**: The recorded free-slots query plan uses an index after the index migration, and
  its recorded timing is at least 10 times faster than before.
- **SC-008**: A request for 1,000 items on any list returns at most 100, with pagination
  metadata, in 100% of tests.
- **SC-009**: Migrating an empty database and running the single test command passes every
  unit and integration test.
- **SC-010**: A patient can go from registration to a confirmed booking in 5 API calls or
  fewer (register, log in, list doctors, list free slots, book).

## Assumptions

- **Foundation reused:** configuration, logging, correlation ids, the error envelope, health
  checks, migrations tooling and CI come from feature 001. The reference file's `/v1/health`
  item is met by 001's `/health/live` and `/health/ready`, as the constitution requires.
- **Constraints from the user:** a relational database, schema migrations, query plans and
  transactional booking are explicit user requirements. The stack itself is fixed by the
  constitution.
- **Single clinic directory:** the "clinic chain" is not modeled as locations in this feature,
  matching the reference entity list. Adding clinics or branches is a later feature.
- **Registration data:** patients register with email and password only, matching the
  reference `users` table. Names, phone numbers and profiles are out of scope.
- **Doctors are admin-created:** doctors cannot self-register. The admin sets an initial
  password. Forcing a password change on first login is out of scope.
- **Admin accounts** are created by the seed script or operations, not through the API.
- **Admins are read-only for appointments:** they view everything but do not book, cancel or
  reschedule on a patient's behalf. Doctors cannot cancel patient bookings either; they can
  only delete free slots.
- **No cancellation cutoff:** patients can cancel or reschedule any time before the slot
  starts.
- **Rescheduling across doctors** is allowed; the target is any free future slot.
- **Slot deletion** is a soft delete when booking history exists, so cancelled appointments
  stay viewable. The planning phase decides the exact mechanism.
- **Pagination** is cursor-based (clarified 2026-12-20), with the page size parameter named
  `size` (default 20, maximum 100) so the reference test `GET /v1/doctors?size=1000` still
  applies. Cursors stay fast at the reference volume and stable while data changes, at the
  cost of no total counts and no jumping to an arbitrary page. The decision record will
  explain this.
- **Rate-limit thresholds, credential lifetimes and hash cost** come from configuration. The
  reference values (15-minute access lifetime) are defaults for the example configuration, not
  code.
- **Out of scope:** password reset, email verification, notifications and reminders,
  payments, doctor working-hour templates or recurring slots, multi-location clinics, and
  account deactivation.
