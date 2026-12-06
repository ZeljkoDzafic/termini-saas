<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// db/schema.sql sekcija 07 "Dijeljenje i saglasnost".
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('practice_relationships', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('organization_id')->references('id')->on('organizations');
            $table->foreignUuid('patient_identity_id')->references('id')->on('patient_identities');
            $table->text('status');
            $table->text('verification_method')->nullable();
            $table->timestampTz('verified_at')->nullable();
            $table->unique(['organization_id', 'patient_identity_id']);
        });

        // uuid[]/text[] i consent_status enum kolone nisu podrzane od Schema Builder-a.
        DB::statement("
            CREATE TABLE consent_grants (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
              recipient_organization_id uuid NOT NULL REFERENCES organizations(id),
              source_organization_ids uuid[] NOT NULL DEFAULT '{}',
              scopes text[] NOT NULL,
              purpose text NOT NULL,
              status consent_status NOT NULL DEFAULT 'active',
              valid_from timestamptz NOT NULL DEFAULT now(),
              valid_until timestamptz,
              revoked_at timestamptz,
              notice_version text NOT NULL,
              created_at timestamptz NOT NULL DEFAULT now()
            )
        ");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS consent_grants');
        Schema::dropIfExists('practice_relationships');
    }
};
