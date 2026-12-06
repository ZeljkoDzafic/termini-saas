<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// db/schema.sql sekcija 06 "Scheduling i hitna pomoc".
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('organization_id')->references('id')->on('organizations');
            $table->text('name');
            $table->text('category');
            $table->integer('duration_min');
            $table->integer('buffer_before_min')->default(0);
            $table->integer('buffer_after_min')->default(0);
            $table->text('booking_mode');
            $table->jsonb('required_capabilities')->default('[]');
            $table->boolean('public')->default(false);
            $table->boolean('emergency')->default(false);
            $table->smallInteger('emergency_reserve_slots_per_day')->default(0);
        });
        DB::statement('ALTER TABLE services ADD CONSTRAINT services_duration_min_check CHECK (duration_min > 0)');
        DB::statement("
            ALTER TABLE services ADD CONSTRAINT services_booking_mode_check
              CHECK (booking_mode IN ('direct','indirect','staff_only'))
        ");
        DB::statement('
            ALTER TABLE services ADD CONSTRAINT services_emergency_reserve_slots_per_day_check
              CHECK (emergency_reserve_slots_per_day >= 0)
        ');

        DB::statement("
            CREATE TABLE appointments (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              location_id uuid NOT NULL REFERENCES locations(id),
              patient_identity_id uuid REFERENCES patient_identities(id),
              provider_id uuid REFERENCES providers(id),
              service_id uuid REFERENCES services(id),
              slot tstzrange NOT NULL,
              status appointment_status NOT NULL DEFAULT 'requested',
              source text NOT NULL DEFAULT 'staff',
              triage_summary jsonb,
              created_at timestamptz NOT NULL DEFAULT now(),
              CHECK (lower(slot) < upper(slot))
            )
        ");

        DB::statement('
            CREATE TABLE appointment_resources (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              appointment_id uuid NOT NULL REFERENCES appointments(id) ON DELETE CASCADE,
              resource_id uuid NOT NULL REFERENCES resources(id),
              slot tstzrange NOT NULL,
              active boolean NOT NULL DEFAULT true,
              EXCLUDE USING gist (resource_id WITH =, slot WITH &&) WHERE (active)
            )
        ');

        DB::statement('
            CREATE TABLE provider_busy_intervals (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              provider_id uuid NOT NULL REFERENCES providers(id),
              appointment_id uuid REFERENCES appointments(id),
              slot tstzrange NOT NULL,
              active boolean NOT NULL DEFAULT true,
              EXCLUDE USING gist (provider_id WITH =, slot WITH &&) WHERE (active)
            )
        ');

        Schema::create('triage_assessments', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('organization_id')->nullable()->references('id')->on('organizations');
            $table->foreignUuid('patient_identity_id')->nullable()->references('id')->on('patient_identities');
            $table->binary('input_enc')->nullable();
            $table->jsonb('output');
            $table->text('urgency');
            $table->text('model_name')->nullable();
            $table->text('model_version')->nullable();
            $table->text('prompt_version')->nullable();
            $table->foreignUuid('reviewed_by')->nullable()->references('id')->on('users');
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });

        DB::statement("
            CREATE TABLE waitlist_entries (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
              service_id uuid NOT NULL REFERENCES services(id),
              location_id uuid REFERENCES locations(id),
              preferred_range tstzrange,
              priority smallint NOT NULL DEFAULT 0,
              status text NOT NULL DEFAULT 'waiting'
                CHECK (status IN ('waiting','offered','booked','expired','cancelled')),
              created_at timestamptz NOT NULL DEFAULT now()
            )
        ");

        DB::statement("
            CREATE TABLE emergency_duty_shifts (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              location_id uuid NOT NULL REFERENCES locations(id),
              provider_id uuid REFERENCES providers(id),
              slot tstzrange NOT NULL,
              walk_in_only boolean NOT NULL DEFAULT true,
              contact_phone text,
              published boolean NOT NULL DEFAULT false,
              note jsonb NOT NULL DEFAULT '{}',
              created_at timestamptz NOT NULL DEFAULT now(),
              CHECK (lower(slot) < upper(slot)),
              EXCLUDE USING gist (location_id WITH =, slot WITH &&) WHERE (published)
            )
        ");

        // Namjerno bez patient_identity_id i bez koordinata pacijenta (vidi napomenu u
        // db/schema.sql) - ustavno pravilo o minimalnoj kolicini podataka (Ustav §7).
        Schema::create('emergency_routing_logs', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->timestampTz('occurred_at')->useCurrent();
            $table->string('requested_language', 8)->nullable();
            $table->decimal('radius_km', 6, 2)->nullable();
            $table->integer('results_count')->nullable();
            $table->foreignUuid('served_location_id')->nullable()->references('id')->on('locations');
            $table->boolean('red_flag')->default(false);
            $table->text('outcome')->nullable();
            $table->jsonb('context')->default('{}');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('emergency_routing_logs');
        DB::statement('DROP TABLE IF EXISTS emergency_duty_shifts');
        DB::statement('DROP TABLE IF EXISTS waitlist_entries');
        Schema::dropIfExists('triage_assessments');
        DB::statement('DROP TABLE IF EXISTS provider_busy_intervals');
        DB::statement('DROP TABLE IF EXISTS appointment_resources');
        DB::statement('DROP TABLE IF EXISTS appointments');
        Schema::dropIfExists('services');
    }
};
