<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Domain\Billing\Exceptions\InvalidPriceItemException;
use App\Domain\Billing\PriceItemService;
use App\Enums\PriceType;
use App\Models\PriceItem;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * T1206: dokazuje da PriceItemService::create() prihvata SVAKU validnu price_type kombinaciju i
 * odbija SVAKU nevalidnu (fail fast, App exception) — i da bi baza, NEZAVISNO od servisa,
 * odbila iste nevalidne kombinacije da je aplikacijska provjera nekako zaobidjena (kompund CHECK
 * nad `price_items`, db/schema.sql sekcija 09, nije samo aplikacijsko povjerenje).
 */
final class PriceItemServiceTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    private PriceItemService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new PriceItemService;
    }

    public function test_fixed_price_type_with_only_amount_min_is_accepted(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $priceItem = $this->service->create($organization, [
            'name' => 'Pregled',
            'price_type' => 'fixed',
            'amount_min' => '80.00',
            'amount_max' => null,
        ]);

        $this->assertSame(PriceType::Fixed, $priceItem->price_type);
        $this->assertSame('80.00', $priceItem->amount_min);
        $this->assertNull($priceItem->amount_max);
    }

    public function test_range_price_type_with_min_equal_to_max_is_accepted(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        // Granicni slucaj: amount_min <= amount_max dozvoljava JEDNAKOST, ne samo strogo manje.
        $priceItem = $this->service->create($organization, [
            'name' => 'Plombiranje',
            'price_type' => 'range',
            'amount_min' => '100.00',
            'amount_max' => '100.00',
        ]);

        $this->assertSame(PriceType::Range, $priceItem->price_type);
    }

    public function test_range_price_type_with_min_less_than_max_is_accepted(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $priceItem = $this->service->create($organization, [
            'name' => 'Vadjenje zuba',
            'price_type' => 'range',
            'amount_min' => '50.00',
            'amount_max' => '150.00',
        ]);

        $this->assertSame(PriceType::Range, $priceItem->price_type);
    }

    public function test_estimate_after_exam_with_both_amounts_null_is_accepted(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $priceItem = $this->service->create($organization, [
            'name' => 'Implantologija',
            'price_type' => 'estimate_after_exam',
            'amount_min' => null,
            'amount_max' => null,
        ]);

        $this->assertSame(PriceType::EstimateAfterExam, $priceItem->price_type);
        $this->assertNull($priceItem->amount_min);
        $this->assertNull($priceItem->amount_max);
    }

    public function test_fixed_price_type_with_amount_max_also_set_is_rejected_by_application_layer(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $this->expectException(InvalidPriceItemException::class);

        $this->service->create($organization, [
            'name' => 'Pregled',
            'price_type' => 'fixed',
            'amount_min' => '80.00',
            'amount_max' => '120.00',
        ]);
    }

    public function test_fixed_price_type_without_amount_min_is_rejected_by_application_layer(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $this->expectException(InvalidPriceItemException::class);

        $this->service->create($organization, [
            'name' => 'Pregled',
            'price_type' => 'fixed',
            'amount_min' => null,
            'amount_max' => null,
        ]);
    }

    public function test_range_price_type_with_min_greater_than_max_is_rejected_by_application_layer(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $this->expectException(InvalidPriceItemException::class);

        $this->service->create($organization, [
            'name' => 'Vadjenje zuba',
            'price_type' => 'range',
            'amount_min' => '150.00',
            'amount_max' => '50.00',
        ]);
    }

    public function test_range_price_type_missing_amount_max_is_rejected_by_application_layer(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $this->expectException(InvalidPriceItemException::class);

        $this->service->create($organization, [
            'name' => 'Vadjenje zuba',
            'price_type' => 'range',
            'amount_min' => '50.00',
            'amount_max' => null,
        ]);
    }

    /**
     * Dokaz da CHECK constraint nad `price_items` postoji NEZAVISNO od PriceItemService — direktan
     * upis preko modela (zaobilazeci servis potpuno) sa `fixed` + `amount_max` postavljenim MORA
     * baciti stvarnu QueryException iz baze, ne samo hipotetski.
     */
    public function test_database_check_constraint_rejects_fixed_with_amount_max_set_when_service_is_bypassed(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $this->expectException(QueryException::class);

        PriceItem::create([
            'organization_id' => $organization->id,
            'name' => 'Pregled',
            'price_type' => 'fixed',
            'amount_min' => '80.00',
            'amount_max' => '120.00',
            'currency' => 'BAM',
            'active' => true,
        ]);
    }

    /**
     * Isti dokaz za `range` sa amount_min > amount_max — baza odbija bez obzira na aplikaciju.
     */
    public function test_database_check_constraint_rejects_range_with_min_greater_than_max_when_service_is_bypassed(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $this->expectException(QueryException::class);

        PriceItem::create([
            'organization_id' => $organization->id,
            'name' => 'Vadjenje zuba',
            'price_type' => 'range',
            'amount_min' => '150.00',
            'amount_max' => '50.00',
            'currency' => 'BAM',
            'active' => true,
        ]);
    }
}
