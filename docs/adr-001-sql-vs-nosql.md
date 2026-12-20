# ADR-001: A relational database (PostgreSQL) for the booking domain

- **Status:** accepted
- **Date:** 2026-12-20

## Context

The API stores accounts, doctors, specialties, availability slots and appointments. Its
hardest requirement is correctness under concurrency: a slot is never booked twice, a doctor's
slots never overlap, and a reschedule never leaves a patient with zero or two bookings.

## Decision

Use PostgreSQL as the system of record.

## Why this domain fits a relational database

- **The data is relational.** Appointments reference slots, slots reference doctors, doctors
  reference users and specialties. Every read the product needs ("my appointments with doctor,
  specialty and slot times") is a join over keys, done in one query.
- **The core guarantees are constraints, not code.** A partial unique index
  (`appointments (slot_id) WHERE status = 'active'`) makes double booking impossible, and a GiST
  exclusion constraint makes overlapping slots impossible, even for writers that bypass the
  application. Most document stores can't express either rule across documents.
- **Multi-step writes must be atomic.** Reschedule cancels one row and inserts another. A
  transaction makes that all-or-nothing, with row locks to serialize per-patient work.
- **Normalisation keeps facts in one place.** A slot's time lives only on the slot, so it can't
  drift between copies (see the 3NF check in [data-model.md](data-model.md)).
- **The read patterns are known and indexable.** Composite B-tree indexes serve the free-slot and
  my-appointments queries in under a millisecond at 500,000 slots
  ([query-plans.md](query-plans.md)).

## Where a non-relational store could fit

- **An audit trail of booking events** (booked, cancelled, rescheduled, slot deleted) is
  append-only and schema-flexible. Nobody updates it and nothing joins against it, and it's read
  by aggregate id or time range. A document store or an append-only log (for example
  Elasticsearch, or a Kafka topic with compaction off) fits it well and keeps that write volume
  off the primary database.
- **Key-value data that is already in Redis:** rate-limit counters, idempotency records and the
  dummy password hash are short-lived and need no relational guarantees.

## Consequences

- Schema changes go through migrations, and changes to large tables need the multi-step,
  zero-downtime pattern ([zero-downtime-slug.md](zero-downtime-slug.md)).
- Horizontal write scaling relies on vertical scaling and read replicas, then partitioning
  `slots`/`appointments` by time if volume grows by orders of magnitude.
