<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// db/schema.sql sekcija 02 "Identitet i tenancy".
// Tabele sa citext ili text[] kolonama idu kroz DB::statement() jer ih Schema Builder ne
// pokriva; obicne tabele (samo skalarne kolone, FK, unique) idu kroz Blueprint, sa raw
// DB::statement() dodatkom samo za CHECK constraint-e koje Blueprint ne podrzava.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            CREATE TABLE users (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              email citext UNIQUE,
              phone text,
              password_hash text,
              locale varchar(10) NOT NULL DEFAULT 'bs',
              mfa_required boolean NOT NULL DEFAULT false,
              created_at timestamptz NOT NULL DEFAULT now()
            )
        ");

        Schema::create('organizations', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->text('legal_name');
            $table->text('public_name');
            $table->char('country_code', 2);
            $table->text('status')->default('pending');
            $table->timestampTz('created_at')->useCurrent();
        });

        DB::statement("
            CREATE TABLE locations (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              name text NOT NULL,
              timezone text NOT NULL DEFAULT 'Europe/Sarajevo',
              address jsonb NOT NULL DEFAULT '{}',
              active boolean NOT NULL DEFAULT true,
              latitude numeric(9,6),
              longitude numeric(9,6),
              city text,
              municipality text,
              postal_code text,
              country_code char(2),
              street text,
              geocode_status text NOT NULL DEFAULT 'pending'
                CHECK (geocode_status IN ('pending','geocoded','failed','manual')),
              geocoded_at timestamptz,
              emergency_capable boolean NOT NULL DEFAULT false,
              emergency_phone text,
              public_slug citext UNIQUE,
              public_listed boolean NOT NULL DEFAULT false,
              CHECK (
                (latitude IS NULL AND longitude IS NULL)
                OR (latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180)
              )
            )
        ");

        Schema::create('organization_memberships', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('organization_id')->references('id')->on('organizations');
            $table->foreignUuid('user_id')->references('id')->on('users');
            $table->text('role');
            $table->jsonb('permissions')->default('[]');
            $table->date('active_from')->useCurrent();
            $table->date('active_until')->nullable();
            $table->unique(['organization_id', 'user_id', 'role']);
        });

        Schema::create('location_languages', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('organization_id')->references('id')->on('organizations');
            $table->foreignUuid('location_id')->references('id')->on('locations')->cascadeOnDelete();
            $table->string('language_code', 8);
            $table->boolean('staff_available')->default(true);
            $table->unique(['location_id', 'language_code']);
        });

        Schema::create('providers', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('user_id')->nullable()->unique()->references('id')->on('users');
            $table->text('display_name');
            $table->text('professional_title')->nullable();
            $table->smallInteger('years_experience')->nullable();
            $table->text('profile_status')->default('draft');
            $table->boolean('accepting_new_patients')->default(false);
            $table->jsonb('specialties')->default('[]');
            $table->timestampTz('created_at')->useCurrent();
        });

        DB::statement("
            CREATE TABLE provider_profiles (
              provider_id uuid PRIMARY KEY REFERENCES providers(id) ON DELETE CASCADE,
              portrait_document_id uuid,
              short_bio jsonb NOT NULL DEFAULT '{}',
              full_bio jsonb NOT NULL DEFAULT '{}',
              languages text[] NOT NULL DEFAULT '{}',
              professional_interests text[] NOT NULL DEFAULT '{}',
              public_links jsonb NOT NULL DEFAULT '{}',
              field_visibility jsonb NOT NULL DEFAULT '{}',
              verified_identity boolean NOT NULL DEFAULT false,
              published_at timestamptz,
              updated_at timestamptz NOT NULL DEFAULT now()
            )
        ");

        Schema::create('provider_licenses', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('provider_id')->references('id')->on('providers')->cascadeOnDelete();
            $table->text('license_type');
            $table->binary('license_number_enc');
            $table->binary('license_number_hash');
            $table->char('country_code', 2);
            $table->text('regulator_name');
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->text('status')->default('pending');
            $table->text('evidence_object_key')->nullable();
            $table->foreignUuid('verified_by')->nullable()->references('id')->on('users');
            $table->timestampTz('verified_at')->nullable();
            $table->text('verification_note')->nullable();
            $table->text('public_number_mask')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['country_code', 'regulator_name', 'license_number_hash']);
        });
        DB::statement("
            ALTER TABLE provider_licenses ADD CONSTRAINT provider_licenses_status_check
              CHECK (status IN ('pending','verified','rejected','expired','suspended'))
        ");

        Schema::create('provider_education', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('provider_id')->references('id')->on('providers')->cascadeOnDelete();
            $table->text('education_type');
            $table->text('institution');
            $table->text('qualification');
            $table->char('country_code', 2)->nullable();
            $table->date('started_on')->nullable();
            $table->date('completed_on')->nullable();
            $table->text('verification_status')->default('pending');
            $table->text('evidence_object_key')->nullable();
            $table->smallInteger('display_order')->default(0);
        });

        Schema::create('provider_credentials', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('provider_id')->references('id')->on('providers')->cascadeOnDelete();
            $table->text('credential_type');
            $table->text('title');
            $table->text('issuer')->nullable();
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->text('verification_status')->default('pending');
            $table->text('evidence_object_key')->nullable();
            $table->boolean('public')->default(false);
        });
        DB::statement("
            ALTER TABLE provider_credentials ADD CONSTRAINT provider_credentials_credential_type_check
              CHECK (credential_type IN ('certificate','membership','course','publication','award'))
        ");

        DB::statement("
            CREATE TABLE provider_engagements (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              provider_id uuid NOT NULL REFERENCES providers(id),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              location_id uuid REFERENCES locations(id),
              relationship_type text NOT NULL,
              role text NOT NULL DEFAULT 'dentist',
              starts_on date NOT NULL,
              ends_on date,
              booking_enabled boolean NOT NULL DEFAULT true,
              accepting_new_patients boolean NOT NULL DEFAULT false,
              age_groups text[] NOT NULL DEFAULT '{}'
            )
        ");

        Schema::create('provider_languages', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('provider_id')->references('id')->on('providers')->cascadeOnDelete();
            $table->string('language_code', 8);
            $table->text('proficiency');
            $table->boolean('verified')->default(false);
            $table->text('evidence_object_key')->nullable();
            $table->boolean('public')->default(true);
            $table->unique(['provider_id', 'language_code']);
        });
        DB::statement("
            ALTER TABLE provider_languages ADD CONSTRAINT provider_languages_proficiency_check
              CHECK (proficiency IN ('native','fluent','professional','basic'))
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_languages');
        Schema::dropIfExists('provider_engagements');
        Schema::dropIfExists('provider_credentials');
        Schema::dropIfExists('provider_education');
        Schema::dropIfExists('provider_licenses');
        Schema::dropIfExists('provider_profiles');
        Schema::dropIfExists('providers');
        Schema::dropIfExists('location_languages');
        Schema::dropIfExists('organization_memberships');
        Schema::dropIfExists('locations');
        Schema::dropIfExists('organizations');
        Schema::dropIfExists('users');
    }
};
