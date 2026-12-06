<?php

namespace App\Http\Controllers\Api;

use App\Domain\Scheduling\BookingService;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Service;
use App\Models\StaffProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

class PublicBookingController extends Controller
{
    public function organization(string $slug)
    {
        $org = Organization::query()->where('slug', $slug)->where('status', 'active')->firstOrFail();

        return response()->json([
            'organization' => $org->only(['id', 'name', 'slug', 'type', 'timezone']),
            'locations' => Location::query()->where('organization_id', $org->id)->where('is_public', true)->get(['id', 'name', 'address', 'city', 'timezone']),
            'services' => Service::query()->where('organization_id', $org->id)->where('is_active', true)->where('is_public', true)->get(['id', 'name', 'description', 'category', 'duration_minutes', 'price_cents', 'price_from_cents', 'currency']),
            'staff' => StaffProfile::query()->where('organization_id', $org->id)->where('is_active', true)->where('is_bookable', true)->get(['id', 'display_name', 'color', 'bio']),
        ]);
    }

    public function slots(Request $request, string $slug, BookingService $bookingService)
    {
        $org = Organization::query()->where('slug', $slug)->where('status', 'active')->firstOrFail();
        $data = $request->validate([
            'location_id' => ['required', 'integer'],
            'service_id' => ['required', 'integer'],
            'date' => ['required', 'date'],
            'staff_profile_id' => ['nullable', 'integer'],
        ]);

        $slots = $bookingService->availableSlots($org->id, (int) $data['location_id'], (int) $data['service_id'], $data['date'], isset($data['staff_profile_id']) ? (int) $data['staff_profile_id'] : null);

        return response()->json(['slots' => $slots]);
    }

    public function book(Request $request, string $slug, BookingService $bookingService)
    {
        $org = Organization::query()->where('slug', $slug)->where('status', 'active')->firstOrFail();
        $data = $request->validate([
            'location_id' => ['required', 'integer'],
            'service_id' => ['required', 'integer'],
            'staff_profile_id' => ['nullable', 'integer'],
            'starts_at' => ['required', 'date'],
            'client.first_name' => ['required', 'string', 'max:100'],
            'client.last_name' => ['nullable', 'string', 'max:100'],
            'client.phone' => ['nullable', 'string', 'max:50'],
            'client.email' => ['nullable', 'email', 'max:150'],
            'client_note' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        if (empty($data['client']['phone']) && empty($data['client']['email'])) {
            throw ValidationException::withMessages(['client.phone' => 'Potrebno je unijeti telefon ili email.']);
        }

        $client = Client::query()->firstOrCreate(
            [
                'organization_id' => $org->id,
                'phone' => $data['client']['phone'] ?? null,
                'email' => $data['client']['email'] ?? null,
            ],
            [
                'first_name' => $data['client']['first_name'],
                'last_name' => $data['client']['last_name'] ?? null,
            ]
        );

        $booking = $bookingService->create([
            'organization_id' => $org->id,
            'location_id' => $data['location_id'],
            'service_id' => $data['service_id'],
            'staff_profile_id' => $data['staff_profile_id'] ?? null,
            'client_id' => $client->id,
            'starts_at' => $data['starts_at'],
            'status' => 'confirmed',
            'source' => 'public_web',
            'client_note' => $data['client_note'] ?? null,
            'idempotency_key' => $data['idempotency_key'] ?? null,
        ]);

        $manageUrl = URL::temporarySignedRoute('public.booking.manage', now()->addDays(7), ['booking' => $booking->id]);

        return response()->json([
            'booking' => $booking->only(['id', 'starts_at', 'ends_at', 'status']),
            'manage_url' => $manageUrl,
            'message' => 'Termin je uspješno rezervisan. Potvrda je poslata emailom (ako je unijet).',
        ], 201);
    }
}
