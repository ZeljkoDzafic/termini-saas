<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 09 (service_packages, client_packages, package_redemptions, vouchers,
// voucher_transactions, payments.method) + RLS sekcija. Spec 003 T-09 / P4-03: paketi termina i
// poklon bonovi.
//
//   - service_packages: ponuda biznisa (npr. 5 termina za cijenu 4), sa rokom vazenja u danima;
//   - client_packages: prodan paket jednom klijentu; session_value (cijena / broj termina) je iznos
//     koji svako iskoristenje pokriva na racunu;
//   - vouchers: poklon bon sa kodom i saldom (jedinstven kod po biznisu);
//   - package_redemptions i voucher_transactions su DNEVNICI samo za dopisivanje (trigger odbija
//     UPDATE i DELETE, kao inventory_movements): svaka prodaja, iskoristenje, povrat, istek i
//     otkazivanje je red; stanje na paketu/bonu je izvedeno i mijenja ga samo servis pod zakljucavanjem;
//   - payments.method: dodani 'voucher' i 'package' (iskoristenje je placanje na racunu; prihod se
//     priznaje pri iskoristenju, a prodaja bona/paketa nije racun nego obaveza prema klijentu).
return new class extends Migration
{
    private const array TABLES = ['service_packages', 'client_packages', 'package_redemptions', 'vouchers', 'voucher_transactions'];

    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE service_packages (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              service_id uuid REFERENCES services(id),
              name text NOT NULL,
              sessions integer NOT NULL CHECK (sessions BETWEEN 2 AND 100),
              price numeric(10,2) NOT NULL CHECK (price > 0),
              currency char(3) NOT NULL DEFAULT 'BAM',
              validity_days integer CHECK (validity_days IS NULL OR validity_days BETWEEN 1 AND 3650),
              active boolean NOT NULL DEFAULT true,
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE INDEX service_packages_org_idx ON service_packages (organization_id, active, name)');

        DB::statement(<<<'SQL'
            CREATE TABLE client_packages (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              service_package_id uuid NOT NULL REFERENCES service_packages(id),
              patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
              service_id uuid REFERENCES services(id),
              name text NOT NULL,
              sessions_total integer NOT NULL CHECK (sessions_total > 0),
              sessions_remaining integer NOT NULL,
              session_value numeric(10,2) NOT NULL CHECK (session_value > 0),
              currency char(3) NOT NULL DEFAULT 'BAM',
              status text NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'exhausted', 'expired', 'cancelled')),
              expires_at timestamptz,
              created_by_user_id uuid REFERENCES users(id),
              created_at timestamptz NOT NULL DEFAULT now(),
              CHECK (sessions_remaining BETWEEN 0 AND sessions_total)
            )
            SQL);
        DB::statement('CREATE INDEX client_packages_client_idx ON client_packages (organization_id, patient_identity_id, status)');

        DB::statement(<<<'SQL'
            CREATE TABLE package_redemptions (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              client_package_id uuid NOT NULL REFERENCES client_packages(id),
              type text NOT NULL CHECK (type IN ('sale', 'redeem', 'restore', 'expire', 'cancel')),
              sessions integer NOT NULL CHECK (sessions <> 0),
              balance_after integer NOT NULL CHECK (balance_after >= 0),
              invoice_id uuid REFERENCES invoices(id),
              payment_id uuid REFERENCES payments(id),
              note text,
              created_by_user_id uuid REFERENCES users(id),
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE INDEX package_redemptions_package_idx ON package_redemptions (client_package_id, created_at)');

        DB::statement(<<<'SQL'
            CREATE TABLE vouchers (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              code text NOT NULL,
              initial_amount numeric(10,2) NOT NULL CHECK (initial_amount > 0),
              balance numeric(10,2) NOT NULL CHECK (balance >= 0),
              currency char(3) NOT NULL DEFAULT 'BAM',
              status text NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'redeemed', 'expired', 'cancelled')),
              expires_at timestamptz,
              recipient_name text,
              buyer_patient_identity_id uuid REFERENCES patient_identities(id),
              note text,
              created_by_user_id uuid REFERENCES users(id),
              created_at timestamptz NOT NULL DEFAULT now(),
              UNIQUE (organization_id, code),
              CHECK (balance <= initial_amount)
            )
            SQL);
        DB::statement('CREATE INDEX vouchers_org_status_idx ON vouchers (organization_id, status, expires_at)');

        DB::statement(<<<'SQL'
            CREATE TABLE voucher_transactions (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              voucher_id uuid NOT NULL REFERENCES vouchers(id),
              type text NOT NULL CHECK (type IN ('issue', 'redeem', 'expire', 'cancel')),
              amount numeric(10,2) NOT NULL CHECK (amount <> 0),
              balance_after numeric(10,2) NOT NULL CHECK (balance_after >= 0),
              invoice_id uuid REFERENCES invoices(id),
              payment_id uuid REFERENCES payments(id),
              note text,
              created_by_user_id uuid REFERENCES users(id),
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE INDEX voucher_transactions_voucher_idx ON voucher_transactions (voucher_id, created_at)');

        foreach (['package_redemptions', 'voucher_transactions'] as $ledger) {
            DB::statement("CREATE FUNCTION {$ledger}_append_only() RETURNS trigger AS \$\$
                BEGIN
                  RAISE EXCEPTION '{$ledger} je dnevnik: izmjena i brisanje nisu dozvoljeni, koristite korekciju';
                END;
                \$\$ LANGUAGE plpgsql");
            DB::statement("CREATE TRIGGER {$ledger}_append_only BEFORE UPDATE OR DELETE ON {$ledger} FOR EACH ROW EXECUTE FUNCTION {$ledger}_append_only()");
        }

        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_method_check');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method_check
            CHECK (method IN ('card','cash','bank_transfer','insurance','wallet','voucher','package'))");

        foreach (self::TABLES as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement(<<<SQL
                CREATE POLICY tenant_isolation ON {$table}
                  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
                  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
                SQL);
        }
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_method_check');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method_check
            CHECK (method IN ('card','cash','bank_transfer','insurance','wallet'))");

        DB::statement('DROP TABLE voucher_transactions');
        DB::statement('DROP FUNCTION voucher_transactions_append_only()');
        DB::statement('DROP TABLE vouchers');
        DB::statement('DROP TABLE package_redemptions');
        DB::statement('DROP FUNCTION package_redemptions_append_only()');
        DB::statement('DROP TABLE client_packages');
        DB::statement('DROP TABLE service_packages');
    }
};
