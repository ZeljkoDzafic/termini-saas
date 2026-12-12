<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Spec 006 O02: smjena smije preci ponoc (npr. 18:00-02:00). Smjena prelazi ponoc kad je `ends_at < starts_at`; tada je `last_seating_at`
// ili uvece (>= starts_at) ili poslije ponoci (<= ends_at). Za smjene unutar jednog dana pravilo je isto kao ranije.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE table_shifts DROP CONSTRAINT IF EXISTS table_shifts_check');
        DB::statement(<<<'SQL'
            ALTER TABLE table_shifts ADD CONSTRAINT table_shifts_window_check CHECK (
              (starts_at <= ends_at AND starts_at <= last_seating_at AND last_seating_at <= ends_at)
              OR (ends_at < starts_at AND (last_seating_at >= starts_at OR last_seating_at <= ends_at))
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('DELETE FROM table_shifts WHERE ends_at < starts_at');
        DB::statement('ALTER TABLE table_shifts DROP CONSTRAINT IF EXISTS table_shifts_window_check');
        DB::statement('ALTER TABLE table_shifts ADD CONSTRAINT table_shifts_check CHECK (starts_at <= last_seating_at AND last_seating_at <= ends_at)');
    }
};
