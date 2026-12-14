<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Models\FiscalItemCode;
use App\Models\FiscalOutbox;
use App\Models\FiscalReceipt;
use App\Models\FiscalSetting;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Support\Fiscal\FiscalKind;
use Database\Factories\PriceItemFactory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * Nove fiskalne tabele: FORCE RLS + politika po organizaciji; pod ulogom bez BYPASSRLS
 * organizacija A ne vidi, ne mijenja ni ne upisuje redove organizacije B (Ustav §3).
 */
final class FiscalRlsTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    /**
     * @return array<string, array{0: string}>
     */
    public static function tables(): array
    {
        return [
            'fiscal_settings' => ['fiscal_settings'],
            'fiscal_outbox' => ['fiscal_outbox'],
            'fiscal_receipts' => ['fiscal_receipts'],
            'fiscal_item_codes' => ['fiscal_item_codes'],
            'invoice_lines' => ['invoice_lines'],
        ];
    }

    #[DataProvider('tables')]
    public function test_rls_is_forced_and_isolates_tenants(string $table): void
    {
        $orgA = $this->makeOrganization();
        $orgB = $this->makeOrganization();
        $rowA = $this->seedRow($table, $orgA);
        $rowB = $this->seedRow($table, $orgB);

        /** @var object{relrowsecurity: bool, relforcerowsecurity: bool} $flags */
        $flags = DB::selectOne('SELECT relrowsecurity, relforcerowsecurity FROM pg_class WHERE relname = ?', [$table]);
        $this->assertTrue((bool) $flags->relrowsecurity);
        $this->assertTrue((bool) $flags->relforcerowsecurity);
        $this->assertSame(1, (int) DB::scalar("SELECT count(*) FROM pg_policies WHERE tablename = ? AND policyname = 'tenant_isolation'", [$table]));

        $role = 'fisc_rls_'.substr(md5(uniqid('', true)), 0, 8);
        DB::statement('CREATE ROLE '.$role.' NOSUPERUSER NOBYPASSRLS');
        DB::statement('GRANT USAGE ON SCHEMA public TO '.$role);
        DB::statement('GRANT ALL ON ALL TABLES IN SCHEMA public TO '.$role);
        DB::statement('SET LOCAL ROLE '.$role);

        DB::statement("SELECT set_config('termini.organization_id', '', true)");
        $this->assertSame(0, (int) DB::scalar("SELECT count(*) FROM {$table}"), 'Bez tenant varijable nema redova (fail-closed).');

        DB::statement("SELECT set_config('termini.organization_id', ?, true)", [$orgA->id]);
        $this->assertSame([$rowA], array_column(DB::select("SELECT id FROM {$table}"), 'id'));
        $this->assertSame(0, DB::delete("DELETE FROM {$table} WHERE id = ?", [$rowB]), 'Tudji red se ne moze obrisati.');
        $this->assertSame(0, DB::update("UPDATE {$table} SET organization_id = organization_id WHERE id = ?", [$rowB]), 'Tudji red se ne moze mijenjati.');

        // Upis u tudju organizaciju je zabranjen (WITH CHECK).
        $this->expectException(QueryException::class);
        $this->seedRaw($table, $orgB->id, $orgB);
    }

    private function seedRow(string $table, Organization $org): string
    {
        return $this->seedRaw($table, $org->id, $org);
    }

    private function seedRaw(string $table, string $organizationId, Organization $org): string
    {
        $item = PriceItemFactory::new($org);

        $invoice = Invoice::create([
            'organization_id' => $org->id,
            'patient_identity_id' => PatientIdentity::create([])->id,
            'status' => 'issued',
            'total_amount' => '10.00',
            'currency' => 'BAM',
        ]);

        return match ($table) {
            'fiscal_settings' => FiscalSetting::create(['organization_id' => $organizationId])->id,
            'fiscal_item_codes' => FiscalItemCode::create(['organization_id' => $organizationId, 'price_item_id' => $item->id])->id,
            'invoice_lines' => InvoiceLine::create(['organization_id' => $organizationId, 'invoice_id' => $invoice->id, 'price_item_id' => $item->id, 'unit_amount' => '10.00'])->id,
            'fiscal_outbox' => $this->outbox($organizationId, $invoice)->id,
            'fiscal_receipts' => FiscalReceipt::create([
                'organization_id' => $organizationId, 'invoice_id' => $invoice->id, 'outbox_id' => $this->outbox($organizationId, $invoice)->id,
                'jurisdiction' => 'ba-srp', 'kind' => FiscalKind::Sale, 'request_id' => Str::random(32), 'fiscal_number' => 'N-'.Str::random(8),
            ])->id,
            default => throw new \InvalidArgumentException($table),
        };
    }

    private function outbox(string $organizationId, Invoice $invoice): FiscalOutbox
    {
        return FiscalOutbox::create([
            'organization_id' => $organizationId, 'invoice_id' => $invoice->id, 'kind' => FiscalKind::Sale,
            'idempotency_key' => $invoice->id.':sale:'.Str::random(6), 'request_id' => str_replace('-', '', (string) Str::uuid()),
            'status' => 'pending', 'payload' => ['kind' => 'sale'],
        ]);
    }
}
