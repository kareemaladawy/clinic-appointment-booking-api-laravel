<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Migration 2 (data-model.md §3, §7): specialties, doctors, slots and appointments, with the
 * integrity rules the database must enforce itself (FR-038):
 * - ex_slots_doctor_id_period: a doctor's live slots never overlap (research B3);
 * - uq_appointments_slot_id_active: at most one active appointment per slot (research B1).
 * Read-path indexes come separately in migration 3, so query plans can be compared (B12).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Needed for the `doctor_id WITH =` part of the GiST exclusion constraint.
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
        DB::statement("CREATE TYPE appointment_status AS ENUM ('active', 'cancelled')");

        DB::statement("
            CREATE TABLE specialties (
              id         uuid         NOT NULL,
              name       varchar(100) NOT NULL,
              created_at timestamptz  NOT NULL DEFAULT now(),
              CONSTRAINT pk_specialties PRIMARY KEY (id),
              CONSTRAINT chk_specialties_name_not_blank CHECK (btrim(name) <> '')
            )");
        DB::statement('CREATE UNIQUE INDEX uq_specialties_name_lower ON specialties (lower(name))');

        DB::statement("
            CREATE TABLE doctors (
              user_id      uuid         NOT NULL,
              specialty_id uuid         NOT NULL,
              display_name varchar(100) NOT NULL,
              created_at   timestamptz  NOT NULL DEFAULT now(),
              updated_at   timestamptz  NOT NULL DEFAULT now(),
              CONSTRAINT pk_doctors PRIMARY KEY (user_id),
              CONSTRAINT fk_doctors_user_id FOREIGN KEY (user_id)
                REFERENCES users (id) ON DELETE RESTRICT,
              CONSTRAINT fk_doctors_specialty_id FOREIGN KEY (specialty_id)
                REFERENCES specialties (id) ON DELETE RESTRICT,
              CONSTRAINT chk_doctors_display_name_not_blank CHECK (btrim(display_name) <> '')
            )");

        DB::statement("
            CREATE TABLE slots (
              id         uuid        NOT NULL,
              doctor_id  uuid        NOT NULL,
              starts_at  timestamptz NOT NULL,
              ends_at    timestamptz NOT NULL,
              deleted_at timestamptz NULL,
              created_at timestamptz NOT NULL DEFAULT now(),
              CONSTRAINT pk_slots PRIMARY KEY (id),
              CONSTRAINT fk_slots_doctor_id FOREIGN KEY (doctor_id)
                REFERENCES doctors (user_id) ON DELETE RESTRICT,
              CONSTRAINT chk_slots_ends_after_starts CHECK (ends_at > starts_at),
              CONSTRAINT chk_slots_duration
                CHECK (ends_at - starts_at BETWEEN interval '5 minutes' AND interval '8 hours'),
              CONSTRAINT ex_slots_doctor_id_period EXCLUDE USING gist (
                doctor_id WITH =,
                tstzrange(starts_at, ends_at, '[)') WITH &&
              ) WHERE (deleted_at IS NULL)
            )");

        DB::statement("
            CREATE TABLE appointments (
              id           uuid               NOT NULL,
              slot_id      uuid               NOT NULL,
              patient_id   uuid               NOT NULL,
              status       appointment_status NOT NULL,
              created_at   timestamptz        NOT NULL DEFAULT now(),
              cancelled_at timestamptz        NULL,
              CONSTRAINT pk_appointments PRIMARY KEY (id),
              CONSTRAINT fk_appointments_slot_id FOREIGN KEY (slot_id)
                REFERENCES slots (id) ON DELETE RESTRICT,
              CONSTRAINT fk_appointments_patient_id FOREIGN KEY (patient_id)
                REFERENCES users (id) ON DELETE RESTRICT,
              CONSTRAINT chk_appointments_cancelled_at_matches_status
                CHECK ((status = 'cancelled') = (cancelled_at IS NOT NULL))
            )");
        DB::statement("
            CREATE UNIQUE INDEX uq_appointments_slot_id_active
              ON appointments (slot_id) WHERE status = 'active'");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE appointments');
        DB::statement('DROP TABLE slots');
        DB::statement('DROP TABLE doctors');
        DB::statement('DROP TABLE specialties');
        DB::statement('DROP TYPE appointment_status');
        // btree_gist stays installed: it is shared database infrastructure, and dropping it would
        // break any other object that uses it.
    }
};
