<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// db/schema.sql sekcija 05 "Pacijent i klinicki zapis".
// Tabele koje koriste custom ENUM tipove (clinical_record_status) idu kroz DB::statement()
// jer Schema Builder ne zna kreirati kolonu tog tipa; obicne tabele idu kroz Blueprint.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_identities', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('user_id')->nullable()->unique()->references('id')->on('users');
            $table->binary('legal_name_enc')->nullable();
            $table->binary('date_of_birth_enc')->nullable();
            $table->binary('national_id_hash')->nullable();
            $table->binary('contact_enc')->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });

        Schema::create('organization_patient_records', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('organization_id')->references('id')->on('organizations');
            $table->foreignUuid('patient_identity_id')->references('id')->on('patient_identities');
            $table->text('local_record_number')->nullable();
            $table->text('status')->default('active');
            $table->jsonb('alerts_summary')->default('[]');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['organization_id', 'patient_identity_id']);
        });

        // Nije tenant-owned (vidi napomenu u db/schema.sql): staratelj je globalni odnos.
        DB::statement('
            CREATE TABLE guardianships (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
              guardian_patient_identity_id uuid REFERENCES patient_identities(id),
              guardian_user_id uuid REFERENCES users(id),
              relationship text NOT NULL,
              valid_range daterange NOT NULL DEFAULT daterange(current_date, NULL),
              evidence_object_key text,
              created_at timestamptz NOT NULL DEFAULT now(),
              CHECK (guardian_patient_identity_id IS NOT NULL OR guardian_user_id IS NOT NULL)
            )
        ');

        DB::statement("
            CREATE TABLE encounters (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
              provider_id uuid NOT NULL REFERENCES providers(id),
              location_id uuid REFERENCES locations(id),
              started_at timestamptz NOT NULL,
              ended_at timestamptz,
              status clinical_record_status NOT NULL DEFAULT 'draft',
              signed_at timestamptz
            )
        ");

        DB::statement("
            CREATE TABLE clinical_notes (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
              encounter_id uuid REFERENCES encounters(id),
              author_provider_id uuid REFERENCES providers(id),
              note_type text NOT NULL,
              content_enc bytea NOT NULL,
              status clinical_record_status NOT NULL DEFAULT 'draft',
              supersedes_id uuid REFERENCES clinical_notes(id),
              created_at timestamptz NOT NULL DEFAULT now(),
              signed_at timestamptz
            )
        ");

        Schema::create('allergies', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('organization_id')->references('id')->on('organizations');
            $table->foreignUuid('patient_identity_id')->references('id')->on('patient_identities');
            $table->text('substance_code')->nullable();
            $table->text('substance_text');
            $table->text('criticality')->nullable();
            $table->text('reaction')->nullable();
            $table->text('verification_status')->default('unconfirmed');
            $table->foreignUuid('recorded_by')->nullable()->references('id')->on('providers');
            $table->timestampTz('recorded_at')->useCurrent();
        });

        DB::statement("
            CREATE TABLE medications (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
              encounter_id uuid REFERENCES encounters(id),
              author_provider_id uuid REFERENCES providers(id),
              medication_code text,
              medication_text text NOT NULL,
              dosage_text text,
              medication_status text NOT NULL DEFAULT 'active'
                CHECK (medication_status IN ('active','completed','stopped')),
              record_status clinical_record_status NOT NULL DEFAULT 'draft',
              effective_at timestamptz NOT NULL DEFAULT now(),
              supersedes_id uuid REFERENCES medications(id)
            )
        ");

        DB::statement("
            CREATE TABLE conditions (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
              encounter_id uuid REFERENCES encounters(id),
              author_provider_id uuid REFERENCES providers(id),
              condition_code text,
              condition_text text NOT NULL,
              clinical_status text NOT NULL DEFAULT 'active'
                CHECK (clinical_status IN ('active','resolved','remission')),
              onset_date date,
              record_status clinical_record_status NOT NULL DEFAULT 'draft',
              effective_at timestamptz NOT NULL DEFAULT now(),
              supersedes_id uuid REFERENCES conditions(id)
            )
        ");

        DB::statement("
            CREATE TABLE observations (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
              encounter_id uuid REFERENCES encounters(id),
              author_provider_id uuid REFERENCES providers(id),
              observation_code text,
              observation_text text,
              value_text text,
              value_numeric numeric,
              unit text,
              record_status clinical_record_status NOT NULL DEFAULT 'draft',
              effective_at timestamptz NOT NULL DEFAULT now(),
              supersedes_id uuid REFERENCES observations(id)
            )
        ");

        DB::statement("
            CREATE TABLE tooth_events (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
              encounter_id uuid REFERENCES encounters(id),
              author_provider_id uuid REFERENCES providers(id),
              dentition text NOT NULL CHECK (dentition IN ('primary','permanent')),
              tooth_code varchar(4) NOT NULL,
              surfaces text[] NOT NULL DEFAULT '{}',
              event_type text NOT NULL,
              clinical_code text,
              payload jsonb NOT NULL DEFAULT '{}',
              record_status clinical_record_status NOT NULL DEFAULT 'draft',
              effective_at timestamptz NOT NULL DEFAULT now(),
              supersedes_id uuid REFERENCES tooth_events(id)
            )
        ");

        DB::statement("
            CREATE TABLE treatment_plans (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
              encounter_id uuid REFERENCES encounters(id),
              author_provider_id uuid REFERENCES providers(id),
              title text NOT NULL,
              description jsonb NOT NULL DEFAULT '{}',
              status text NOT NULL DEFAULT 'proposed'
                CHECK (status IN ('proposed','accepted','in_progress','completed','cancelled')),
              record_status clinical_record_status NOT NULL DEFAULT 'draft',
              created_at timestamptz NOT NULL DEFAULT now(),
              supersedes_id uuid REFERENCES treatment_plans(id)
            )
        ");

        DB::statement("
            CREATE TABLE procedures (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
              encounter_id uuid REFERENCES encounters(id),
              tooth_event_id uuid REFERENCES tooth_events(id),
              treatment_plan_id uuid REFERENCES treatment_plans(id),
              author_provider_id uuid REFERENCES providers(id),
              procedure_code text,
              procedure_text text NOT NULL,
              status text NOT NULL DEFAULT 'completed'
                CHECK (status IN ('planned','in_progress','completed','cancelled')),
              performed_at timestamptz,
              record_status clinical_record_status NOT NULL DEFAULT 'draft',
              supersedes_id uuid REFERENCES procedures(id)
            )
        ");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS procedures');
        DB::statement('DROP TABLE IF EXISTS treatment_plans');
        DB::statement('DROP TABLE IF EXISTS tooth_events');
        DB::statement('DROP TABLE IF EXISTS observations');
        DB::statement('DROP TABLE IF EXISTS conditions');
        DB::statement('DROP TABLE IF EXISTS medications');
        Schema::dropIfExists('allergies');
        DB::statement('DROP TABLE IF EXISTS clinical_notes');
        DB::statement('DROP TABLE IF EXISTS encounters');
        DB::statement('DROP TABLE IF EXISTS guardianships');
        Schema::dropIfExists('organization_patient_records');
        Schema::dropIfExists('patient_identities');
    }
};
