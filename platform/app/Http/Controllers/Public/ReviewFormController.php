<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Marketplace\ReviewService;
use App\Domain\Marketplace\UnverifiedReviewException;
use App\Models\Appointment;
use App\Models\Organization;
use App\Models\Review;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Ocjena posjete preko potpisanog linka iz zahvalnice (spec 002, poslije posjete). Bez prijave:
 * potpis je dokaz da je link stigao pacijentu tog termina; recenzija je verified_visit jer
 * ReviewService prihvata samo zavrsen termin tog pacijenta. Stranica ne prikazuje ime pacijenta.
 */
final class ReviewFormController
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly SetsPostgresTenantVariable $variable,
    ) {}

    public function show(string $organization, string $appointment): View
    {
        return $this->within($organization, $appointment, function (Appointment $record, Organization $org): View {
            $existing = Review::query()->where('appointment_id', $record->id)->first();

            return view('public.review-form', [
                'practice' => $org->public_name,
                'date' => $record->slot->start?->setTimezone($record->location->timezone ?? 'Europe/Sarajevo')->format('d.m.Y.'),
                'aftercare' => $record->service?->aftercare_instructions,
                'existing' => $existing,
                'googleUrl' => $existing instanceof Review && $existing->rating >= 4 ? $record->location?->google_review_url : null,
                'action' => request()->fullUrl(),
            ]);
        });
    }

    public function store(Request $request, string $organization, string $appointment): RedirectResponse
    {
        $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);
        $rating = $request->integer('rating');
        $comment = trim($request->string('comment')->toString());

        $this->within($organization, $appointment, function (Appointment $record) use ($rating, $comment): void {
            if (Review::query()->where('appointment_id', $record->id)->exists() || $record->patient_identity_id === null) {
                return;
            }

            try {
                app(ReviewService::class)->submit($record->patient_identity_id, $record->id, $rating, $comment !== '' ? $comment : null);
            } catch (UnverifiedReviewException) {
                abort(403);
            }
        });

        return redirect()->to($request->fullUrl());
    }

    /**
     * @template T
     *
     * @param  Closure(Appointment, Organization): T  $callback
     * @return T
     */
    private function within(string $organizationId, string $appointmentId, Closure $callback): mixed
    {
        $organization = Organization::query()->whereKey($organizationId)->firstOrFail();

        return DB::transaction(function () use ($organization, $appointmentId, $callback): mixed {
            $this->variable->set($organization->id);

            return $this->tenant->runFor($organization->id, function () use ($organization, $appointmentId, $callback): mixed {
                $appointment = Appointment::query()->with(['location', 'service'])->whereKey($appointmentId)->firstOrFail();

                return $callback($appointment, $organization);
            });
        });
    }
}
