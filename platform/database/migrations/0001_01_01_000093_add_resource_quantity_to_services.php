<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 04 (services). ADR T-0001, korak 2 (resursi za dvoje, ista vrsta): usluga moze trebati vise
// RAZLICITIH resursa iste vrste istovremeno (npr. dvije sobe/stolice). Odnosi se na primarni resurs (`chair`);
// ostale `required_capabilities` ostaju po jedan resurs. 1 = dosadasnje ponasanje. Nema nove tabele: svaki rezervisani
// resurs je zaseban red u appointment_resources, pa EXCLUDE constraint i dalje stiti svaki resurs posebno.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE services ADD COLUMN resource_quantity smallint NOT NULL DEFAULT 1 CHECK (resource_quantity BETWEEN 1 AND 10)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE services DROP COLUMN IF EXISTS resource_quantity');
    }
};
