<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Migration 1 (specs/002-clinic-booking-api/data-model.md §3, §7): accounts and refresh tokens.
 * Primary keys are supplied by the app (UUIDv7), so no column has a DEFAULT except the audit
 * timestamps (Constitution: schema rules).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("CREATE TYPE user_role AS ENUM ('patient', 'doctor', 'admin')");

        DB::statement('
            CREATE TABLE users (
              id            uuid         NOT NULL,
              email         varchar(254) NOT NULL,
              password_hash varchar(128) NOT NULL,
              role          user_role    NOT NULL,
              created_at    timestamptz  NOT NULL DEFAULT now(),
              updated_at    timestamptz  NOT NULL DEFAULT now(),
              CONSTRAINT pk_users PRIMARY KEY (id),
              CONSTRAINT uq_users_email UNIQUE (email),
              CONSTRAINT chk_users_email_lowercase CHECK (email = lower(email))
            )');

        DB::statement('
            CREATE TABLE refresh_tokens (
              id         uuid        NOT NULL,
              user_id    uuid        NOT NULL,
              token_hash bytea       NOT NULL,
              expires_at timestamptz NOT NULL,
              revoked_at timestamptz NULL,
              created_at timestamptz NOT NULL DEFAULT now(),
              CONSTRAINT pk_refresh_tokens PRIMARY KEY (id),
              CONSTRAINT fk_refresh_tokens_user_id FOREIGN KEY (user_id)
                REFERENCES users (id) ON DELETE CASCADE,
              CONSTRAINT uq_refresh_tokens_token_hash UNIQUE (token_hash),
              CONSTRAINT chk_refresh_tokens_token_hash_length CHECK (octet_length(token_hash) = 32),
              CONSTRAINT chk_refresh_tokens_expiry CHECK (expires_at > created_at)
            )');
        DB::statement('CREATE INDEX idx_refresh_tokens_user_id ON refresh_tokens (user_id)');
    }

    public function down(): void
    {
        DB::statement('DROP TABLE refresh_tokens');
        DB::statement('DROP TABLE users');
        DB::statement('DROP TYPE user_role');
    }
};
