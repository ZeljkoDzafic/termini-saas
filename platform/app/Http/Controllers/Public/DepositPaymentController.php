<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Billing\Deposits\DepositNotPayableException;
use App\Domain\Scheduling\PublicBookingService;
use App\Enums\AppointmentStatus;
use App\Enums\DepositStatus;
use App\Filament\Practice\Support\BillingPresenter;
use App\Models\Appointment;
use App\Models\AppointmentAttendee;
use App\Models\AppointmentDeposit;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * Javna stranica uplate depozita (spec 004): termin je drzan (`held`) do uplate, a klijent do uplate
 * dolazi potpisanim linkom (bez prijave). ISKLJUCENA je dok `payments.deposit_page_enabled` nije true
 * (404), a bez upotrebljivog platnog provajdera stranica ne nudi uplatu. Stranica nikad ne
 * potvrdjuje uplatu: jedini izvor istine je potpisan callback provajdera (PaymentCallbackController).
 */
final class DepositPaymentController
{
    public function __construct(
        private readonly PublicBookingService $booking,
        private readonly TenantContext $tenant,
        private readonly SetsPostgresTenantVariable $variable,
    ) {}

    public static function linkFor(Appointment $appointment, AppointmentDeposit $deposit): string
    {
        return URL::temporarySignedRoute('deposit.pay', $deposit->expires_at, [
            'organization' => $appointment->organization_id,
            'appointment' => $appointment->id,
        ] + ($deposit->attendee_id !== null ? ['attendee' => $deposit->attendee_id] : []));
    }

    public function show(Request $request, string $organization, string $appointment): View
    {
        abort_unless((bool) config('payments.deposit_page_enabled'), 404);

        $org = Organization::query()->whereKey($organization)->firstOrFail();

        $attendeeId = $request->query('attendee');
        $attendeeId = is_string($attendeeId) && $attendeeId !== '' ? $attendeeId : null;

        $data = DB::transaction(function () use ($org, $appointment, $attendeeId): array {
            $this->variable->set($org->id);

            return $this->tenant->runFor($org->id, function () use ($org, $appointment, $attendeeId): array {
                $a = Appointment::query()->with('location')->whereKey($appointment)->firstOrFail();
                // Grupni termin: depozit je po polazniku (potpisan link nosi `attendee`); sesija je potvrdjena, mjesto je `pending_deposit`.
                $attendee = $attendeeId !== null
                    ? AppointmentAttendee::query()->where('appointment_id', $a->id)->whereKey($attendeeId)->first()
                    : null;
                $deposit = $attendee instanceof AppointmentAttendee
                    ? AppointmentDeposit::query()->where('attendee_id', $attendee->id)->first()
                    : AppointmentDeposit::query()->where('appointment_id', $a->id)->whereNull('attendee_id')->first();
                $payable = $deposit instanceof AppointmentDeposit
                    && $deposit->status === DepositStatus::Pending
                    && $deposit->expires_at->isFuture()
                    && ($attendee instanceof AppointmentAttendee
                        ? $attendee->status === AppointmentAttendee::PENDING_DEPOSIT
                        : $a->status === AppointmentStatus::Held);

                return [
                    'appointment' => $a,
                    'attendee' => $attendee,
                    'deposit' => $deposit,
                    'payable' => $payable,
                    'paid' => $deposit instanceof AppointmentDeposit && in_array($deposit->status, [DepositStatus::Paid, DepositStatus::Applied], true),
                    'organization' => $org,
                ];
            });
        });

        /** @var Appointment $a */
        $a = $data['appointment'];
        $redirect = null;
        $amount = null;
        $until = null;
        $hours = 0;

        /** @var AppointmentAttendee|null $attendee */
        $attendee = $data['attendee'];
        $patientId = $attendee instanceof AppointmentAttendee ? $attendee->patient_identity_id : $a->patient_identity_id;

        if ($data['payable'] === true && $patientId !== null) {
            $patient = PatientIdentity::query()->find($patientId);

            if ($patient instanceof PatientIdentity) {
                try {
                    $checkout = $this->booking->depositCheckout($a, $patient, $patient->user?->email);

                    if ($checkout !== null) {
                        $redirect = $checkout->redirect;
                        $amount = BillingPresenter::money($checkout->amount, $checkout->currency);
                        $until = $checkout->expiresAt->setTimezone($a->location->timezone ?? 'UTC')->format('H:i');
                        $hours = $checkout->refundNoticeHours;
                    }
                } catch (DepositNotPayableException) {
                    $redirect = null;
                }
            }
        }

        return view('public.deposit-payment', [
            'organization' => $data['organization'],
            'appointment' => $a,
            'redirect' => $redirect,
            'amount' => $amount,
            'until' => $until,
            'hours' => $hours,
            'paid' => $data['paid'],
        ]);
    }

    public function thanks(): View
    {
        abort_unless((bool) config('payments.deposit_page_enabled'), 404);

        return view('public.deposit-thanks');
    }
}
