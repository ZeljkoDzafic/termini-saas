<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Spec 004 X23: naplata pretplate (recurring checkout iza flaga). `subscriptions.provider*` povezuje
// pretplatu sa pretplatom kod provajdera; `subscription_events` je dnevnik obradjenih webhookova i
// jemstvo idempotentnosti (UNIQUE provider + provider_event_id). Nije tenant tabela (nema organization_id):
// webhook stize bez tenant konteksta, a veza ide preko subscription_id.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE subscriptions ADD COLUMN provider text, ADD COLUMN provider_reference text');
        DB::statement('CREATE UNIQUE INDEX subscriptions_provider_ref_idx ON subscriptions (provider, provider_reference) WHERE provider_reference IS NOT NULL');
        DB::statement(<<<'SQL'
            CREATE TABLE subscription_events (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              subscription_id uuid REFERENCES subscriptions(id),
              provider text NOT NULL,
              provider_event_id text NOT NULL,
              type text NOT NULL,
              outcome text NOT NULL,
              received_at timestamptz NOT NULL DEFAULT now(),
              UNIQUE (provider, provider_event_id)
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS subscription_events');
        DB::statement('DROP INDEX IF EXISTS subscriptions_provider_ref_idx');
        DB::statement('ALTER TABLE subscriptions DROP COLUMN provider, DROP COLUMN provider_reference');
    }
};
