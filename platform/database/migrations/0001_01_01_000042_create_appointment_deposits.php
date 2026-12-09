<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 06 (services, locations) + 09 (appointment_deposits) + RLS sekcija.
// Spec 003 T-10 / P4-02: depozit pri online rezervaciji.
//
//   - services.deposit_type / deposit_value: po usluzi 'none', 'fixed' (iznos) ili 'percent'
//     (1-100 posto fiksne cijene usluge iz cjenovnika);
//   - locations.deposit_hold_minutes: koliko termin (status 'held') ceka uplatu prije nego se
//     oslobodi; rok za povrat depozita je postojeci locations.patient_cancel_notice_hours;
//   - appointment_deposits: jedan depozit po terminu. Uplata ide kroz postojeci gateway sloj na
//     SOPSTVENOM racunu (invoice_id, bez appointment_id da ne blokira "Napravi racun"); kad se
//     izda racun za zavrseni termin, uplata se prebacuje na njega (applied_invoice_id), a racun
//     depozita se stornira. Zivotni ciklus: pending -> paid -> applied | refund_pending ->
//     refunded | forfeited; pending -> expired.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE services ADD COLUMN deposit_type text NOT NULL DEFAULT 'none'");
        DB::statement("ALTER TABLE services ADD CONSTRAINT services_deposit_type_check CHECK (deposit_type IN ('none', 'fixed', 'percent'))");
        DB::statement('ALTER TABLE services ADD COLUMN deposit_value numeric(10,2) NOT NULL DEFAULT 0');
        DB::statement("ALTER TABLE services ADD CONSTRAINT services_deposit_value_check CHECK (
            (deposit_type = 'none' AND deposit_value = 0)
            OR (deposit_type = 'fixed' AND deposit_value > 0)
            OR (deposit_type = 'percent' AND deposit_value > 0 AND deposit_value <= 100)
        )");

        DB::statement('ALTER TABLE locations ADD COLUMN deposit_hold_minutes integer NOT NULL DEFAULT 30');
        DB::statement('ALTER TABLE locations ADD CONSTRAINT locations_deposit_hold_minutes_check CHECK (deposit_hold_minutes BETWEEN 5 AND 1440)');

        DB::statement(<<<'SQL'
            CREATE TABLE appointment_deposits (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              appointment_id uuid NOT NULL UNIQUE REFERENCES appointments(id),
              invoice_id uuid NOT NULL REFERENCES invoices(id),
              payment_id uuid REFERENCES payments(id),
              applied_invoice_id uuid REFERENCES invoices(id),
              amount numeric(10,2) NOT NULL CHECK (amount > 0),
              currency char(3) NOT NULL DEFAULT 'BAM',
              status text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'paid', 'applied', 'refund_pending', 'refunded', 'forfeited', 'expired')),
              resolution text,
              expires_at timestamptz NOT NULL,
              paid_at timestamptz,
              resolved_at timestamptz,
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE INDEX appointment_deposits_org_status_idx ON appointment_deposits (organization_id, status, expires_at)');
        DB::statement('CREATE INDEX appointment_deposits_invoice_idx ON appointment_deposits (invoice_id)');

        DB::statement('ALTER TABLE appointment_deposits ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE appointment_deposits FORCE ROW LEVEL SECURITY');
        DB::statement(<<<'SQL'
            CREATE POLICY tenant_isolation ON appointment_deposits
              USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
              WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE appointment_deposits');
        DB::statement('ALTER TABLE locations DROP COLUMN deposit_hold_minutes');
        DB::statement('ALTER TABLE services DROP COLUMN deposit_value');
        DB::statement('ALTER TABLE services DROP COLUMN deposit_type');
    }
};
