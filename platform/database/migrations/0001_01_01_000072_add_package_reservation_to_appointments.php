<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Spec 004 X19 / spec 003 T-09: termin iz paketa se rezervise pri zakazivanju i vraca pri otkazivanju.
//
//   - appointments.client_package_id: paket iz kojeg je termin rezervisan (NULL = placa se redovno);
//   - package_redemptions: novi tipovi `reserve` (-1 pri zakazivanju), `release` (+1 pri otkazivanju) i
//     `settle` (0, racun termina placen iz vec rezervisanog termina), appointment_id veze zapis sa terminom.
//     Dnevnik ostaje samo za dopisivanje (trigger iz migracije 000043 se ne dira).
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE appointments ADD COLUMN client_package_id uuid REFERENCES client_packages(id)');
        DB::statement('CREATE INDEX appointments_client_package_idx ON appointments (client_package_id) WHERE client_package_id IS NOT NULL');

        DB::statement('ALTER TABLE package_redemptions ADD COLUMN appointment_id uuid REFERENCES appointments(id)');
        DB::statement('ALTER TABLE package_redemptions DROP CONSTRAINT package_redemptions_type_check');
        DB::statement("ALTER TABLE package_redemptions ADD CONSTRAINT package_redemptions_type_check CHECK (type IN ('sale', 'redeem', 'restore', 'expire', 'cancel', 'reserve', 'release', 'settle'))");
        DB::statement('ALTER TABLE package_redemptions DROP CONSTRAINT package_redemptions_sessions_check');
        DB::statement("ALTER TABLE package_redemptions ADD CONSTRAINT package_redemptions_sessions_check CHECK (sessions <> 0 OR type = 'settle')");
    }

    public function down(): void
    {
        DB::statement('DELETE FROM package_redemptions WHERE type IN (\'reserve\', \'release\', \'settle\')');
        DB::statement('ALTER TABLE package_redemptions DROP CONSTRAINT package_redemptions_sessions_check');
        DB::statement('ALTER TABLE package_redemptions ADD CONSTRAINT package_redemptions_sessions_check CHECK (sessions <> 0)');
        DB::statement('ALTER TABLE package_redemptions DROP CONSTRAINT package_redemptions_type_check');
        DB::statement("ALTER TABLE package_redemptions ADD CONSTRAINT package_redemptions_type_check CHECK (type IN ('sale', 'redeem', 'restore', 'expire', 'cancel'))");
        DB::statement('ALTER TABLE package_redemptions DROP COLUMN appointment_id');
        DB::statement('DROP INDEX appointments_client_package_idx');
        DB::statement('ALTER TABLE appointments DROP COLUMN client_package_id');
    }
};
