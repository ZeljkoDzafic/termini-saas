<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// RLS za `document_links`: tabela je dijete `documents` (vec pod RLS-om), pa je jedini put do nje kroz dokument u kontekstu biznisa (DocumentLinker,
// Document::links()). Nema javnog ni cross-tenant citanja, pa je dovoljna obicna `tenant_isolation` politika. Ostale tabele bez RLS-a imaju javne ili
// platformske citaoce i ostaju razvrstane u docs/product/RLS-COVERAGE.md (svaka trazi zasebnu cross-tenant politiku i provjeru pod ogranicenom ulogom).
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE document_links ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE document_links FORCE ROW LEVEL SECURITY');
        DB::statement("
            CREATE POLICY tenant_isolation ON document_links
              USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
              WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
        ");
    }

    public function down(): void
    {
        DB::statement('DROP POLICY IF EXISTS tenant_isolation ON document_links');
        DB::statement('ALTER TABLE document_links NO FORCE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE document_links DISABLE ROW LEVEL SECURITY');
    }
};
