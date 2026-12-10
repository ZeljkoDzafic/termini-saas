<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcije 06 (booking_links, appointments) + RLS sekcija.
//
// Kratki linkovi i QR kodovi za online zakazivanje po lokaciji i (opciono) po usluzi, sa UTM
// oznakama za pracenje izvora (izlog, Instagram, vizit-karta...). Anonimni posjetilac nema tenant
// kontekst, pa pored tenant_isolation politike postoji SELECT politika `code_lookup` koja vidi
// ISKLJUCIVO red ciji kod posjetilac vec poznaje (sesijski parametar termini.booking_link_code,
// postavlja ga BookingLinkResolver u transakciji). Brojac klikova se azurira tek pod tenant
// kontekstom nadjenog reda.
//
// appointments.booking_link_id i appointments.utm biljeze odakle je termin stigao; utm je kopija
// u trenutku rezervacije (izmjena linka ne prepisuje historiju).
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE booking_links (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              location_id uuid NOT NULL REFERENCES locations(id) ON DELETE CASCADE,
              service_id uuid REFERENCES services(id) ON DELETE CASCADE,
              code text NOT NULL UNIQUE CHECK (code ~ '^[a-z0-9]{6,12}$'),
              label text NOT NULL,
              utm_source text CHECK (utm_source IS NULL OR utm_source ~ '^[A-Za-z0-9_.+ -]{1,100}$'),
              utm_medium text CHECK (utm_medium IS NULL OR utm_medium ~ '^[A-Za-z0-9_.+ -]{1,100}$'),
              utm_campaign text CHECK (utm_campaign IS NULL OR utm_campaign ~ '^[A-Za-z0-9_.+ -]{1,100}$'),
              active boolean NOT NULL DEFAULT true,
              click_count integer NOT NULL DEFAULT 0 CHECK (click_count >= 0),
              last_clicked_at timestamptz,
              created_by_user_id uuid REFERENCES users(id),
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE INDEX booking_links_org_idx ON booking_links (organization_id, location_id, created_at)');

        DB::statement('ALTER TABLE booking_links ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE booking_links FORCE ROW LEVEL SECURITY');
        DB::statement(<<<'SQL'
            CREATE POLICY tenant_isolation ON booking_links
              USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
              WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
            SQL);
        DB::statement(<<<'SQL'
            CREATE POLICY code_lookup ON booking_links FOR SELECT
              USING (code = NULLIF(current_setting('termini.booking_link_code', true), ''))
            SQL);

        DB::statement('ALTER TABLE appointments ADD COLUMN booking_link_id uuid REFERENCES booking_links(id) ON DELETE SET NULL');
        DB::statement('ALTER TABLE appointments ADD COLUMN utm jsonb');
        DB::statement('CREATE INDEX appointments_booking_link_idx ON appointments (booking_link_id) WHERE booking_link_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX appointments_booking_link_idx');
        DB::statement('ALTER TABLE appointments DROP COLUMN utm');
        DB::statement('ALTER TABLE appointments DROP COLUMN booking_link_id');
        DB::statement('DROP TABLE booking_links');
    }
};
