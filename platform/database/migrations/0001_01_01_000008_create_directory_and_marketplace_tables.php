<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// db/schema.sql sekcija 08 "Direktorijum i marketplace".
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('organization_id')->references('id')->on('organizations');
            $table->foreignUuid('location_id')->nullable()->references('id')->on('locations');
            $table->jsonb('headline')->default('{}');
            $table->jsonb('description')->default('{}');
            $table->jsonb('gallery')->default('[]');
            $table->boolean('published')->default(false);
            $table->timestampTz('verified_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });

        // Aplikacioni sloj mora provjeriti da appointment_id pripada istom
        // patient_identity_id i da je posjeta zavrsena (vidi napomenu u db/schema.sql).
        Schema::create('reviews', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('organization_id')->references('id')->on('organizations');
            $table->foreignUuid('patient_identity_id')->references('id')->on('patient_identities');
            $table->foreignUuid('appointment_id')->references('id')->on('appointments');
            $table->smallInteger('rating');
            $table->text('comment')->nullable();
            $table->boolean('verified_visit')->default(false);
            $table->text('status')->default('pending');
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });
        DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_rating_check CHECK (rating BETWEEN 1 AND 5)');
        DB::statement("
            ALTER TABLE reviews ADD CONSTRAINT reviews_status_check
              CHECK (status IN ('pending','published','rejected','removed'))
        ");

        // Sponzorisani rezultat mora biti oznacen (disclosure_label) svuda gdje se prikazuje.
        DB::statement("
            CREATE TABLE sponsored_campaigns (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              location_id uuid REFERENCES locations(id),
              budget numeric(10,2),
              period tstzrange NOT NULL,
              active boolean NOT NULL DEFAULT true,
              disclosure_label text NOT NULL DEFAULT 'Sponsored',
              created_at timestamptz NOT NULL DEFAULT now(),
              CHECK (lower(period) < upper(period))
            )
        ");

        // Praznici su podatak, ne hardkod (vidi napomenu u db/schema.sql). UNIQUE NULLS NOT
        // DISTINCT nije podrzano od Schema Builder unique() helpera.
        DB::statement("
            CREATE TABLE public_holidays (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              country_code char(2) NOT NULL,
              subdivision_code text,
              holiday_date date NOT NULL,
              name jsonb NOT NULL DEFAULT '{}',
              UNIQUE NULLS NOT DISTINCT (country_code, subdivision_code, holiday_date)
            )
        ");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS public_holidays');
        DB::statement('DROP TABLE IF EXISTS sponsored_campaigns');
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('public_profiles');
    }
};
