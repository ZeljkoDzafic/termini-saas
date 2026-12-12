<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Crm\OnlineBookingBlockedException;
use App\Domain\Tables\GuestContact;
use App\Domain\Tables\Row;
use App\Domain\Tables\TableAvailability;
use App\Domain\Tables\TableConfig;
use App\Domain\Tables\TableNotAvailableException;
use App\Domain\Tables\TableReservationLinks;
use App\Domain\Tables\TableReservationService;
use App\Domain\Tables\TableRuleException;
use App\Domain\Tables\TableWaitlistService;
use App\Enums\AppointmentStatus;
use App\Models\Location;
use App\Support\Tenancy\RunsInTenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Javni JSON API rezervacije stola (spec 006): dostupnost za datum i broj gostiju, rezervacija i lista cekanja. Neautentikovano po dizajnu
 * (kao /public/slots): lokacija mora biti javna i imati ukljucenu rezervaciju stola, a sve provjere (najava, horizont, kapacitet smjene,
 * dvostruka dodjela) rade u TableReservationService/TableAvailability. Odgovor nikad ne otkriva sto ni ko sjedi gdje.
 */
final class PublicTableController
{
    public function __construct(
        private readonly TableAvailability $availability,
        private readonly TableReservationService $reservations,
        private readonly TableWaitlistService $waitlist,
    ) {}

    public function availability(Request $request, string $slug): JsonResponse
    {
        $location = $this->location($slug);

        if (! $location instanceof Location) {
            return $this->notFound();
        }

        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'party_size' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        $payload = RunsInTenant::run($location->organization_id, function () use ($location, $data): array {
            $settings = TableConfig::settings($location);
            $slots = array_map(static fn ($s): array => [
                'starts_at' => $s->start->toIso8601String(),
                'ends_at' => $s->end->toIso8601String(),
                'label' => $s->start->setTimezone($location->timezone)->format('H:i'),
            ], $this->availability->slots($location, Row::str($data['date']), Row::int($data['party_size'])));

            return [
                'date' => $data['date'],
                'party_size' => Row::int($data['party_size']),
                'max_party_size' => $settings->max_party_size,
                'slots' => $slots,
                'waitlist_available' => $slots === [] && $settings->waitlist_enabled && Row::int($data['party_size']) <= $settings->max_party_size,
            ];
        });

        return response()->json($payload);
    }

    public function store(Request $request, string $slug): JsonResponse
    {
        $location = $this->location($slug);

        if (! $location instanceof Location) {
            return $this->notFound();
        }

        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'starts_at' => ['required', 'date'],
            'party_size' => ['required', 'integer', 'min:1', 'max:100'],
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9 ()\/-]{6,20}$/'],
            'email' => ['nullable', 'email:rfc', 'max:160'],
            'notes' => ['nullable', 'string', 'max:500'],
            'occasion' => ['nullable', Rule::in(TableConfig::OCCASIONS)],
            'language' => ['nullable', Rule::in(['bs', 'sr', 'sr-Cyrl', 'hr', 'sl', 'mk', 'en'])],
            'link_history' => ['nullable', 'boolean'],
        ]);

        try {
            $booking = RunsInTenant::run($location->organization_id, fn () => $this->reservations->book(
                $location,
                CarbonImmutable::parse(Row::str($data['starts_at']))->utc(),
                Row::int($data['party_size']),
                new GuestContact(Row::str($data['name']), Row::str($data['phone']), isset($data['email']) ? Row::str($data['email']) : null, Row::str($data['language'] ?? 'sr'), ($data['link_history'] ?? false) === true),
                'online',
                isset($data['notes']) ? Row::str($data['notes']) : null,
                isset($data['occasion']) ? Row::str($data['occasion']) : null,
            ));
        } catch (TableNotAvailableException) {
            return response()->json(['message' => __('tables.public.slot_taken'), 'code' => 'slot_unavailable'], 409);
        } catch (TableRuleException $e) {
            return response()->json(['message' => __('tables.public.unavailable'), 'code' => $e->reason], 422);
        } catch (OnlineBookingBlockedException) {
            return response()->json(['message' => __('tables.public.blocked'), 'code' => 'blocked'], 403);
        }

        $appointment = $booking->appointment;

        return response()->json([
            'status' => $booking->awaitsDeposit() ? AppointmentStatus::Held->value : $appointment->status->value,
            'starts_at' => $booking->slot->start->toIso8601String(),
            'ends_at' => $booking->slot->end->toIso8601String(),
            'party_size' => Row::int($data['party_size']),
            'deposit_required' => $booking->awaitsDeposit(),
            'deposit_url' => $booking->deposit !== null ? DepositPaymentController::linkFor($appointment, $booking->deposit) : null,
            'manage_url' => TableReservationLinks::manageUrl($appointment),
        ], 201);
    }

    public function joinWaitlist(Request $request, string $slug): JsonResponse
    {
        $location = $this->location($slug);

        if (! $location instanceof Location) {
            return $this->notFound();
        }

        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'party_size' => ['required', 'integer', 'min:1', 'max:100'],
            'from_time' => ['required', 'date_format:H:i'],
            'to_time' => ['required', 'date_format:H:i', 'after_or_equal:from_time'],
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9 ()\/-]{6,20}$/'],
            'email' => ['nullable', 'email:rfc', 'max:160'],
            'language' => ['nullable', Rule::in(['bs', 'sr', 'sr-Cyrl', 'hr', 'sl', 'mk', 'en'])],
        ]);

        try {
            RunsInTenant::run($location->organization_id, fn () => $this->waitlist->join(
                $location,
                new GuestContact(Row::str($data['name']), Row::str($data['phone']), isset($data['email']) ? Row::str($data['email']) : null, Row::str($data['language'] ?? 'sr')),
                Row::str($data['date']),
                Row::int($data['party_size']),
                Row::str($data['from_time']),
                Row::str($data['to_time']),
            ));
        } catch (TableRuleException $e) {
            return response()->json(['message' => __('tables.public.waitlist_off'), 'code' => $e->reason], 422);
        }

        return response()->json(['status' => 'waiting'], 201);
    }

    private function location(string $slug): ?Location
    {
        $location = Location::withoutTenantScope()
            ->where('public_slug', $slug)
            ->where('public_listed', true)
            ->where('table_booking_enabled', true)
            ->first();

        return $location instanceof Location ? $location : null;
    }

    private function notFound(): JsonResponse
    {
        return response()->json(['message' => __('tables.public.not_found')], 404);
    }
}
