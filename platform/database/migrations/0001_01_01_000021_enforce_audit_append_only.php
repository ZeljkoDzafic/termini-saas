<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 11 "Audit (particionisano)".
//
// ZASTO OVA MIGRACIJA POSTOJI (2026-08-14):
//
// Migracija 0001_01_01_000011 provodi append-only obavezu (Ustav §4, AGENTS.md pravilo 3) sa
// `REVOKE UPDATE, DELETE ON access_audit_logs FROM PUBLIC`. To je tacno onoliko jako koliko
// aplikaciona rola NIJE vlasnik tabele — jer vlasnik ima sve privilegije implicitno i revoke nad
// `PUBLIC` ga ne dodiruje.
//
// Od odluke u docs/operations/DEPLOYMENT.md § Jedna aplikaciona rola, aplikacija radi kao rola
// koja JESTE vlasnik (jedna rola za sve, migracije kroz obican `artisan migrate`). Izmjereno na
// PostgreSQL 17, pod tom rolom:
//
//   INSERT INTO access_audit_logs (...);            -- INSERT 0 1
//   UPDATE access_audit_logs SET action = 'x';      -- UPDATE 1   <- proslo
//   DELETE FROM access_audit_logs;                  -- DELETE 1   <- proslo
//
// Dakle sam REVOKE je u toj postavci bio bez ikakvog efekta, a ustavna garancija je tiho pala na
// aplikacioni sloj (AccessAuditLog model baca LogicException, ali sirovi SQL i `DB::table(...)`
// ga zaobilaze).
//
// Trigger vazi bez obzira na vlasnistvo i privilegije, pa vraca garanciju u bazu. Dvije prakticne
// prednosti nad REVOKE pristupom:
//   1. Row-level trigger na PARTICIONISANOJ tabeli PostgreSQL automatski primjenjuje i na svaku
//      particiju kreiranu KASNIJE — za razliku od privilegija, koje se ne nasljedjuju i koje
//      `audit:ensure-partitions` mora rucno ponavljati nad svakom novom particijom.
//   2. Greska imenuje razlog, umjesto generickog "permission denied".
//
// Sta trigger NE stiti: `DROP TRIGGER`, `ALTER TABLE ... DISABLE TRIGGER`, `DROP TABLE`. Vlasnik
// to moze — kao sto moze i `DISABLE ROW LEVEL SECURITY`. Ta granica je svjesno prihvacena i
// obrazlozena u DEPLOYMENT.md § Sta se ovom odlukom svjesno prihvata.
//
// REVOKE iz migracije 11 se NE uklanja: ostaje ispravan i koristan cim aplikacija ikad prestane
// biti vlasnik tabele. Dva sloja se ne iskljucuju.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            CREATE OR REPLACE FUNCTION access_audit_logs_append_only() RETURNS trigger AS $$
            BEGIN
              RAISE EXCEPTION 'access_audit_logs je append-only (Ustav §4): % nije dozvoljen', TG_OP
                USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql
        ");

        DB::statement('DROP TRIGGER IF EXISTS access_audit_logs_no_update_delete ON access_audit_logs');

        DB::statement('
            CREATE TRIGGER access_audit_logs_no_update_delete
              BEFORE UPDATE OR DELETE ON access_audit_logs
              FOR EACH ROW EXECUTE FUNCTION access_audit_logs_append_only()
        ');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS access_audit_logs_no_update_delete ON access_audit_logs');
        DB::statement('DROP FUNCTION IF EXISTS access_audit_logs_append_only()');
    }
};
