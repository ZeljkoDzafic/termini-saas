<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 08 (reviews).
//
// Recenzije klijenata poslije termina (zahtjev: PostVisitService, ocjena: ReviewService, moderacija:
// platforma). Biznis ne moze sakriti ni izmijeniti recenziju, ali smije:
//   - javno odgovoriti (business_reply, prikazuje se ispod recenzije na profilu),
//   - prijaviti recenziju platformi na provjeru (flagged_at + flag_reason).
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE reviews ADD COLUMN business_reply text CHECK (business_reply IS NULL OR char_length(business_reply) BETWEEN 1 AND 1000)');
        DB::statement('ALTER TABLE reviews ADD COLUMN business_reply_at timestamptz');
        DB::statement('ALTER TABLE reviews ADD COLUMN flagged_at timestamptz');
        DB::statement('ALTER TABLE reviews ADD COLUMN flag_reason text CHECK (flag_reason IS NULL OR char_length(flag_reason) BETWEEN 1 AND 500)');
        DB::statement('CREATE INDEX reviews_flagged_idx ON reviews (flagged_at) WHERE flagged_at IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX reviews_flagged_idx');
        DB::statement('ALTER TABLE reviews DROP COLUMN flag_reason');
        DB::statement('ALTER TABLE reviews DROP COLUMN flagged_at');
        DB::statement('ALTER TABLE reviews DROP COLUMN business_reply_at');
        DB::statement('ALTER TABLE reviews DROP COLUMN business_reply');
    }
};
