<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql (sekcija "Migracija 0001_01_01_000309"): interni, od provajdera nezavisan model uplate PRETPLATE platforme (driver
// manual | stripe | monri | fake). Biznis vidi samo svoje (tenant_isolation); platforma (potvrda uplate, webhook, podsjetnik) kroz
// platform_admin_access. `amount_minor` je NULL za uplate koje je potvrdio provajder bez iznosa u dogadjaju (Stripe pretplata). Vidi docs/PAYMENTS.md.
return new class extends Migration
{
    private const string ORG = "NULLIF(current_setting('termini.organization_id', true), '')::uuid";

    /**
     * @return list<string>
     */
    public static function statements(): array
    {
        return [
            "CREATE TABLE subscription_payments (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  plan_code text NOT NULL,
  driver text NOT NULL CHECK (driver IN ('manual','stripe','monri','fake')),
  status text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','paid','failed','cancelled','refunded')),
  amount_minor bigint CHECK (amount_minor IS NULL OR amount_minor > 0),
  currency char(3),
  reference_number text NOT NULL UNIQUE,
  provider_reference text,
  due_on date,
  paid_at timestamptz,
  confirmed_by_user_id uuid REFERENCES users(id) ON DELETE SET NULL,
  confirmation_note text,
  last_reminded_at timestamptz,
  refunded_amount_minor bigint NOT NULL DEFAULT 0 CHECK (refunded_amount_minor >= 0),
  created_at timestamptz NOT NULL DEFAULT now(),
  updated_at timestamptz NOT NULL DEFAULT now()
)",
            'CREATE INDEX subscription_payments_org_idx ON subscription_payments (organization_id, status)',
            'CREATE INDEX subscription_payments_due_idx ON subscription_payments (driver, status, due_on)',
            "CREATE UNIQUE INDEX subscription_payments_one_pending_idx ON subscription_payments (organization_id) WHERE status = 'pending' AND driver = 'manual'",
            'ALTER TABLE subscription_payments ENABLE ROW LEVEL SECURITY',
            'ALTER TABLE subscription_payments FORCE ROW LEVEL SECURITY',
            'CREATE POLICY tenant_isolation ON subscription_payments USING (organization_id = '.self::ORG.') WITH CHECK (organization_id = '.self::ORG.')',
            "CREATE POLICY platform_admin_access ON subscription_payments USING (current_setting('termini.platform_admin', true) = 'on') WITH CHECK (current_setting('termini.platform_admin', true) = 'on')",
        ];
    }

    public function up(): void
    {
        foreach (self::statements() as $statement) {
            DB::statement($statement);
        }
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS subscription_payments');
    }
};
