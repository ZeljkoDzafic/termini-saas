<?php

namespace Tests\Feature;

use App\Domain\Scheduling\BookingService;
use App\Models\Booking;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BookingPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_cancellation_policy_blocks_late_cancel(): void
    {
        $this->seed();
        $org = Organization::where('slug', 'salon-demo')->firstOrFail();
        $org->update(['cancel_min_notice_minutes' => 24 * 60]);

        $booking = Booking::query()->where('organization_id', $org->id)->first();
        if (! $booking) {
            $service = $org->services()->firstOrFail();
            $location = $org->locations()->firstOrFail();
            $staff = $org->staffProfiles()->firstOrFail();
            $booking = app(BookingService::class)->create([
                'organization_id' => $org->id,
                'location_id' => $location->id,
                'service_id' => $service->id,
                'staff_profile_id' => $staff->id,
                'client_id' => $org->clients()->firstOrFail()->id,
                'starts_at' => now()->addHours(2)->toIso8601String(),
                'status' => 'confirmed',
                'source' => 'admin',
            ]);
        } else {
            $booking->update(['starts_at' => now()->addHours(2), 'ends_at' => now()->addHours(3), 'status' => 'confirmed']);
        }

        $this->expectException(ValidationException::class);
        app(BookingService::class)->cancel($booking->fresh(), null, 'test', true);
    }
}
