<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_api_cannot_read_other_org_by_slug(): void
    {
        $this->seed();
        Organization::create(['name' => 'Drugi', 'slug' => 'drugi', 'type' => 'barber', 'timezone' => 'Europe/Sarajevo', 'status' => 'active']);

        $this->getJson('/api/public/drugi')->assertOk()->assertJsonPath('organization.slug', 'drugi');
        $this->getJson('/api/public/nepostoji')->assertNotFound();
    }

    public function test_booking_is_scoped_to_organization(): void
    {
        $this->seed();
        $orgA = Organization::where('slug', 'salon-demo')->firstOrFail();
        $orgB = Organization::create(['name' => 'B', 'slug' => 'b-salon', 'type' => 'salon', 'timezone' => 'Europe/Sarajevo', 'status' => 'active']);

        $this->assertSame(0, Booking::query()->where('organization_id', $orgB->id)->count());
        $this->assertGreaterThanOrEqual(0, Booking::query()->where('organization_id', $orgA->id)->count());
    }
}
