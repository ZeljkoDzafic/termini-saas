<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Brisanje naloga iz mobilne aplikacije (Play zahtijeva opciju unutar aplikacije): novi izvor zahtjeva `mobile_app`.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE account_deletion_requests DROP CONSTRAINT IF EXISTS account_deletion_requests_source_check');
        DB::statement("ALTER TABLE account_deletion_requests ADD CONSTRAINT account_deletion_requests_source_check CHECK (source IN ('public_page', 'portal', 'panel', 'mobile_app'))");
    }

    public function down(): void
    {
        DB::statement("UPDATE account_deletion_requests SET source = 'portal' WHERE source = 'mobile_app'");
        DB::statement('ALTER TABLE account_deletion_requests DROP CONSTRAINT IF EXISTS account_deletion_requests_source_check');
        DB::statement("ALTER TABLE account_deletion_requests ADD CONSTRAINT account_deletion_requests_source_check CHECK (source IN ('public_page', 'portal', 'panel'))");
    }
};
