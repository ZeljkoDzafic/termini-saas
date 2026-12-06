<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 10 (inventory_items, inventory_movements) + RLS sekcija.
//
// Inventar i repromaterijal ordinacije (kompoziti, anestetici, igle, rukavice, dezinfekcija...).
// `inventory_items.quantity` je trenutno stanje koje odrzava InventoryService pod zakljucavanjem
// reda; `inventory_movements` je dnevnik promjena: samo dopisivanje (trigger odbija UPDATE i
// DELETE), greska se ispravlja novom korekcijom, kao u knjigovodstvu.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE inventory_items (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              location_id uuid REFERENCES locations(id),
              name text NOT NULL,
              category text NOT NULL DEFAULT 'consumable' CHECK (category IN ('consumable', 'material', 'anesthetic', 'instrument', 'disinfection', 'protective', 'lab', 'medication', 'other')),
              unit text NOT NULL DEFAULT 'pcs' CHECK (unit IN ('pcs', 'box', 'pack', 'ml', 'g', 'carpule', 'syringe', 'pair')),
              sku text,
              supplier text,
              min_quantity numeric(12,2) NOT NULL DEFAULT 0 CHECK (min_quantity >= 0),
              quantity numeric(12,2) NOT NULL DEFAULT 0 CHECK (quantity >= 0),
              unit_cost numeric(12,2) CHECK (unit_cost IS NULL OR unit_cost >= 0),
              active boolean NOT NULL DEFAULT true,
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE INDEX inventory_items_org_idx ON inventory_items (organization_id, active, name)');

        DB::statement(<<<'SQL'
            CREATE TABLE inventory_movements (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              item_id uuid NOT NULL REFERENCES inventory_items(id),
              type text NOT NULL CHECK (type IN ('receipt', 'usage', 'adjustment', 'waste')),
              quantity numeric(12,2) NOT NULL CHECK (quantity <> 0),
              balance_after numeric(12,2) NOT NULL CHECK (balance_after >= 0),
              lot_number text,
              expires_on date,
              unit_cost numeric(12,2) CHECK (unit_cost IS NULL OR unit_cost >= 0),
              note text,
              created_by_user_id uuid REFERENCES users(id),
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE INDEX inventory_movements_item_idx ON inventory_movements (item_id, created_at)');
        DB::statement('CREATE INDEX inventory_movements_expiry_idx ON inventory_movements (organization_id, expires_on) WHERE expires_on IS NOT NULL');

        DB::statement(<<<'SQL'
            CREATE FUNCTION inventory_movements_append_only() RETURNS trigger AS $$
            BEGIN
              RAISE EXCEPTION 'inventory_movements je dnevnik: izmjena i brisanje nisu dozvoljeni, koristite korekciju';
            END;
            $$ LANGUAGE plpgsql
            SQL);
        DB::statement('CREATE TRIGGER inventory_movements_append_only BEFORE UPDATE OR DELETE ON inventory_movements FOR EACH ROW EXECUTE FUNCTION inventory_movements_append_only()');

        foreach (['inventory_items', 'inventory_movements'] as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement(<<<SQL
                CREATE POLICY tenant_isolation ON {$table}
                  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
                  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
                SQL);
        }
    }

    public function down(): void
    {
        DB::statement('DROP TABLE inventory_movements');
        DB::statement('DROP FUNCTION inventory_movements_append_only()');
        DB::statement('DROP TABLE inventory_items');
    }
};
