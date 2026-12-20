<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Migration 3 (research B12): indexes derived from the read queries in data-model.md §8. They
 * are split out of migration 2 only so docs/query-plans.md can capture plans before and after;
 * both migrations ship in the same release. Each also covers its table's FK column.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Free slots and a doctor's own slots: equality on doctor, range on start, keyset order.
        DB::statement('CREATE INDEX idx_slots_doctor_id_starts_at_id ON slots (doctor_id, starts_at, id)');
        // A patient's appointment list and the patient time-conflict EXISTS check.
        DB::statement('CREATE INDEX idx_appointments_patient_id_status ON appointments (patient_id, status)');
        // Doctor and admin lists join slots -> appointments across all statuses.
        DB::statement('CREATE INDEX idx_appointments_slot_id ON appointments (slot_id)');
        // Doctor list filtered by specialty, in keyset order.
        DB::statement('
            CREATE INDEX idx_doctors_specialty_id_display_name_user_id
              ON doctors (specialty_id, display_name, user_id)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX idx_doctors_specialty_id_display_name_user_id');
        DB::statement('DROP INDEX idx_appointments_slot_id');
        DB::statement('DROP INDEX idx_appointments_patient_id_status');
        DB::statement('DROP INDEX idx_slots_doctor_id_starts_at_id');
    }
};
