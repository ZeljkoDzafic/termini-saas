<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Inventory\InsufficientStockException;
use App\Domain\Inventory\InventoryService;
use App\Filament\Practice\Resources\InventoryItems\InventoryItemResource;
use App\Filament\Practice\Resources\InventoryItems\Pages\ListInventoryItems;
use App\Filament\Practice\Resources\InventoryItems\Pages\ViewInventoryItem;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Inventar i repromaterijal: stanje se mijenja samo kroz dnevnik, nikad ispod nule.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class PracticeInventoryTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_receipt_usage_count_and_balance_are_logged(): void
    {
        $item = $this->item($this->ownerPractice(), 'Kompozit A2', '3');
        $service = app(InventoryService::class);

        $service->receive($item, '10', 'LOT-77', now()->addDays(20)->toDateString(), '12.50');
        $service->use($item, '2.5', 'Plomba 36');
        $service->waste($item, '0.5');
        $this->assertSame('7.00', (string) $item->refresh()->quantity);
        $this->assertSame('12.50', (string) $item->unit_cost);

        $service->count($item, '6', 'Popis decembar');
        $this->assertSame('6.00', (string) $item->refresh()->quantity);
        $this->assertSame(['receipt', 'usage', 'waste', 'adjustment'], InventoryMovement::query()->where('item_id', $item->id)->orderBy('created_at')->orderBy('balance_after', 'desc')->pluck('type')->all());
        $this->assertNull($service->count($item, '6'), 'isto stanje ne pravi korekciju');

        $this->assertCount(1, $service->expiring());

        $this->expectException(InsufficientStockException::class);
        $service->use($item, '7');
    }

    public function test_movement_log_is_append_only(): void
    {
        $item = $this->item($this->ownerPractice(), 'Igle 30G', '0');
        $movement = app(InventoryService::class)->receive($item, '100');

        $this->expectException(QueryException::class);
        InventoryMovement::query()->whereKey($movement->id)->update(['note' => 'izmjena']);
    }

    public function test_reorder_list_suggests_up_to_twice_minimum(): void
    {
        $practice = $this->ownerPractice();
        $low = $this->item($practice, 'Anestetik', '20');
        $ok = $this->item($practice, 'Gaza', '5');
        app(InventoryService::class)->receive($low, '4');
        app(InventoryService::class)->receive($ok, '50');

        $list = app(InventoryService::class)->reorderList();
        $this->assertSame(['Anestetik'], $list->map(fn (array $r): string => $r['item']->name)->all());
        $this->assertSame('36.00', $list->first()['suggested'] ?? null);
    }

    public function test_panel_lists_items_and_records_usage_and_roles_are_enforced(): void
    {
        $practice = $this->ownerPractice();
        $item = $this->item($practice, 'Rukavice M', '2');
        app(InventoryService::class)->receive($item, '10');

        Livewire::test(ListInventoryItems::class)->assertOk()->assertSee('Rukavice M');
        Livewire::test(ViewInventoryItem::class, ['record' => $item->getRouteKey()])
            ->callAction('use', ['quantity' => '3', 'note' => 'Dan'])
            ->assertNotified();
        $this->assertSame('7.00', (string) $item->refresh()->quantity);

        $this->actAs($this->makeBookablePractice(Role::Dentist));
        $this->assertTrue(InventoryItemResource::canViewAny());
        $this->assertFalse(InventoryItemResource::canCreate());
    }

    /**
     * @return Practice
     */
    private function ownerPractice(): array
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        return $practice;
    }

    /**
     * @param  Practice  $practice
     */
    private function item(array $practice, string $name, string $min): InventoryItem
    {
        return InventoryItem::create(['organization_id' => app(TenantContext::class)->id() ?? $practice['organization']->id, 'name' => $name, 'min_quantity' => $min]);
    }
}
