<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// db/schema.sql sekcija 04 "Resursi".
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resources', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('organization_id')->references('id')->on('organizations');
            $table->foreignUuid('location_id')->references('id')->on('locations');
            $table->text('resource_type');
            $table->text('name');
            $table->jsonb('capabilities')->default('[]');
            $table->boolean('active')->default(true);
        });
        DB::statement("
            ALTER TABLE resources ADD CONSTRAINT resources_resource_type_check
              CHECK (resource_type IN ('chair','room','equipment'))
        ");

        // tstzrange + EXCLUDE USING gist nije podrzano od Schema Builder-a; ovo je
        // rezervacioni exclusion constraint koji sprjecava preklapanje termina istog resursa.
        DB::statement('
            CREATE TABLE resource_blocks (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              resource_id uuid NOT NULL REFERENCES resources(id),
              slot tstzrange NOT NULL,
              reason text,
              created_by uuid REFERENCES users(id),
              created_at timestamptz NOT NULL DEFAULT now(),
              EXCLUDE USING gist (resource_id WITH =, slot WITH &&)
            )
        ');
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS resource_blocks');
        Schema::dropIfExists('resources');
    }
};
