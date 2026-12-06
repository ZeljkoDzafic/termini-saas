<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicBookingApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDeprecationHandling();
    }

    public function test_public_org_endpoint_returns_payload(): void
    {
        $this->seed();

        $response = $this->getJson('/api/public/salon-demo');
        $response->assertOk()->assertJsonPath('organization.slug', 'salon-demo');
    }

    public function test_public_booking_creates_booking(): void
    {
        $this->seed();
        $org = Organization::where('slug', 'salon-demo')->firstOrFail();
        $service = Service::where('organization_id', $org->id)->firstOrFail();
        $location = $org->locations()->firstOrFail();

        $date = now()->addDays(2)->next('Monday')->setTime(10, 0);
        $payload = [
            'location_id' => $location->id,
            'service_id' => $service->id,
            'starts_at' => $date->toIso8601String(),
            'client' => [
                'first_name' => 'Mila',
                'last_name' => 'Test',
                'phone' => '+38761111000',
                'email' => 'mila@example.com',
            ],
            'client_note' => 'Molim tačnost',
        ];

        $response = $this->postJson('/api/public/salon-demo/bookings', $payload);
        $response->assertCreated()->assertJsonPath('booking.status', 'confirmed');
        $this->assertDatabaseHas('bookings', ['organization_id' => $org->id, 'source' => 'public_web']);
        $this->assertDatabaseHas('clients', ['organization_id' => $org->id, 'email' => 'mila@example.com']);
    }
}
