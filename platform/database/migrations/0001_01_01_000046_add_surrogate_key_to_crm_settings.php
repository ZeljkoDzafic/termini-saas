<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 06 (crm_settings).
//
// Svi tenant-owned modeli (BelongsToTenant) imaju uuid kolonu `id`, a na tome se zasnivaju i
// zajednicki alati (tenant-isolation suite cita `id` svakog modela). crm_settings je nastala sa
// organization_id kao PRIMARY KEY; ovdje dobija surrogate `id`, a organization_id ostaje UNIQUE
// (jedan red po biznisu).
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE crm_settings DROP CONSTRAINT crm_settings_pkey');
        DB::statement('ALTER TABLE crm_settings ADD COLUMN id uuid NOT NULL DEFAULT gen_random_uuid()');
        DB::statement('ALTER TABLE crm_settings ADD PRIMARY KEY (id)');
        DB::statement('ALTER TABLE crm_settings ADD CONSTRAINT crm_settings_organization_id_key UNIQUE (organization_id)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE crm_settings DROP CONSTRAINT crm_settings_organization_id_key');
        DB::statement('ALTER TABLE crm_settings DROP CONSTRAINT crm_settings_pkey');
        DB::statement('ALTER TABLE crm_settings DROP COLUMN id');
        DB::statement('ALTER TABLE crm_settings ADD PRIMARY KEY (organization_id)');
    }
};
