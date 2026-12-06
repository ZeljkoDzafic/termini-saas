<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 05 (treatment_consents) + RLS sekcija.
//
// Spec 002 PX-17: informisana saglasnost za zahvat, potpisana prstom (tablet u ordinaciji ili
// link na telefonu pacijenta). Tekst je snimak u trenutku slanja; ime i potpis su sifrovani;
// document_hash (SHA-256) ide i u audit. Potpisana saglasnost je NEPROMJENJIVA: trigger odbija
// svaki UPDATE i DELETE potpisanog reda (Ustav §4), isto kao za audit log.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE treatment_consents (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
              provider_id uuid REFERENCES providers(id),
              template_key text NOT NULL,
              title text NOT NULL,
              body text NOT NULL,
              status text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'signed')),
              signer_name_enc bytea,
              signature_enc bytea,
              signed_at timestamptz,
              document_hash char(64),
              created_by_user_id uuid REFERENCES users(id),
              created_at timestamptz NOT NULL DEFAULT now(),
              CHECK (status = 'pending' OR (signed_at IS NOT NULL AND signature_enc IS NOT NULL AND document_hash IS NOT NULL))
            )
            SQL);
        DB::statement('CREATE INDEX treatment_consents_patient_idx ON treatment_consents (organization_id, patient_identity_id, created_at)');
        DB::statement(<<<'SQL'
            CREATE FUNCTION treatment_consents_immutable() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
              IF OLD.status = 'signed' THEN
                RAISE EXCEPTION 'treatment_consents: potpisana saglasnost se ne mijenja niti brise (%)', OLD.id;
              END IF;
              IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
              RETURN NEW;
            END $$
            SQL);
        DB::statement('CREATE TRIGGER treatment_consents_immutable BEFORE UPDATE OR DELETE ON treatment_consents FOR EACH ROW EXECUTE FUNCTION treatment_consents_immutable()');
        DB::statement('ALTER TABLE treatment_consents ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE treatment_consents FORCE ROW LEVEL SECURITY');
        DB::statement(<<<'SQL'
            CREATE POLICY tenant_isolation ON treatment_consents
              USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
              WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE treatment_consents');
        DB::statement('DROP FUNCTION treatment_consents_immutable()');
    }
};
