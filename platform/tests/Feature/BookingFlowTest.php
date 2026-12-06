<?php

namespace Tests\Feature;

use App\Domain\Scheduling\BookingService;
use App\Models\Organization;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BookingFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_slots_endpoint_returns_slots(): void
    {
        $this->seed();
        $org = Organization::where('slug', 'salon-demo')->firstOrFail();
        $service = Service::where('organization_id', $org->id)->firstOrFail();
        $location = $org->locations()->firstOrFail();
        $date = now()->addDays(3)->next('Monday')->toDateString();

        $response = $this->getJson("/api/public/salon-demo/slots?location_id={$location->id}&service_id={$service->id}&date={$date}");
        $response->assertOk()->assertJsonStructure(['slots']);
    }

    public function test_double_booking_same_staff_is_rejected(): void
    {
        $this->seed();
        $org = Organization::where('slug', 'salon-demo')->firstOrFail();
        $service = Service::where('organization_id', $org->id)->firstOrFail();
        $location = $org->locations()->firstOrFail();
        $staff = $org->staffProfiles()->firstOrFail();
        $startsAt = now()->addDays(7)->next('Tuesday')->setTime(10, 0)->toIso8601String();

        $payload = [
            'location_id' => $location->id,
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'starts_at' => $startsAt,
            'client' => ['first_name' => 'A', 'phone' => '+38761111111'],
        ];

        $this->postJson('/api/public/salon-demo/bookings', $payload)->assertCreated();
        $this->postJson('/api/public/salon-demo/bookings', $payload + ['client' => ['first_name' => 'B', 'phone' => '+38762222222']])
            ->assertStatus(422);
    }
}
