<?php

declare(strict_types=1);

namespace App\Domain\Privacy;

use App\Mail\AccountDeletionMail;
use App\Models\AccountDeletionRequest;
use App\Models\PatientIdentity;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Authorization\Purpose;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/**
 * Zivotni ciklus zahtjeva za brisanje naloga: zahtjev -> potvrda (POST sa potpisanog linka) -> grace
 * period -> anonimizacija (`accounts:process-deletions`). Isti tok za klijenta, osoblje i vlasnika.
 *
 * Javni zahtjev (`requestByEmail`) NIKAD ne otkriva postoji li adresa: poziva se sa istim ishodom za
 * svaku adresu, a poruka (ako ima kome) ide kroz red poruka. Link vazi `deletion_confirm_minutes`, GET ga
 * samo prikazuje (skeneri linkova), a stanje mijenja tek POST i to JEDNOM (redak se zakljucava, status
 * `awaiting_confirmation` prelazi u `scheduled`; ponovna upotreba linka je nevazeca).
 */
final class AccountDeletionService
{
    public const string CONFIRMATION_PHRASE = 'OBRISI';

    public function __construct(
        private readonly AccountAnonymizer $anonymizer,
        private readonly AuditLogger $audit,
    ) {}

    public static function emailHash(string $email): string
    {
        return hash('sha256', mb_strtolower(trim($email)));
    }

    public static function graceDays(): int
    {
        return config()->integer('privacy.deletion_grace_days', 14);
    }

    /**
     * Javni zahtjev po adresi. Ne vraca nista sto bi razlikovalo poznatu od nepoznate adrese.
     */
    public function requestByEmail(string $email): void
    {
        $email = trim($email);

        if ($email === '') {
            return;
        }

        $user = User::query()->where('email', $email)->first();

        if (! $user instanceof User || ($kind = $this->anonymizer->kindFor($user)) === null) {
            return;
        }

        $open = $this->open($user);

        if ($open instanceof AccountDeletionRequest && $open->status === AccountDeletionRequest::SCHEDULED) {
            // Vec zakazano: poruka sa linkom za otkazivanje (ista vanjska poruka kao za nove zahtjeve).
            $this->sendScheduledMail($open, $email);

            return;
        }

        $request = DB::transaction(function () use ($user, $kind, $email, $open): AccountDeletionRequest {
            if ($open instanceof AccountDeletionRequest) {
                // Zamjena: stari link prestaje vaziti.
                $open->forceFill(['status' => AccountDeletionRequest::CANCELLED, 'cancelled_at' => CarbonImmutable::now()])->save();
            }

            return AccountDeletionRequest::query()->create([
                'user_id' => $user->id,
                'kind' => $kind,
                'source' => 'public_page',
                'status' => AccountDeletionRequest::AWAITING,
                'email_hash' => self::emailHash($email),
                'requested_at' => CarbonImmutable::now(),
            ]);
        });

        $url = URL::temporarySignedRoute(
            'account-deletion.confirm',
            now()->addMinutes(config()->integer('privacy.deletion_confirm_minutes', 60)),
            ['deletionRequest' => $request->id],
        );

        Mail::to($email)->queue(new AccountDeletionMail(AccountDeletionMail::CONFIRM, $url, null, $user->locale));
        $this->record('account.deletion.requested', $request, $user);
    }

    /**
     * POST sa potpisanog linka: zakazuje brisanje. Jednokratno.
     *
     * @throws AccountDeletionInvalidLinkException
     * @throws AccountDeletionBlockedException
     */
    public function confirm(string $requestId): AccountDeletionRequest
    {
        [$request, $blocked] = DB::transaction(function () use ($requestId): array {
            $locked = AccountDeletionRequest::query()->whereKey($requestId)->lockForUpdate()->first();

            if (! $locked instanceof AccountDeletionRequest || $locked->status !== AccountDeletionRequest::AWAITING) {
                throw new AccountDeletionInvalidLinkException;
            }

            return [$locked, $this->scheduleLocked($locked)];
        });

        // Izuzetak tek poslije commita: stanje `blocked` mora ostati upisano.
        if ($blocked instanceof AccountDeletionBlockedException) {
            throw $blocked;
        }

        $this->sendScheduledMail($request, $this->contactEmail($request));

        return $request;
    }

    /**
     * Prijavljeni korisnik (portal/panel) trazi brisanje direktno; potvrda je upisana fraza u UI-u.
     *
     * @throws AccountDeletionBlockedException
     */
    public function scheduleForUser(User $user, string $source): AccountDeletionRequest
    {
        $kind = $this->anonymizer->kindFor($user);

        if ($kind === null) {
            throw new AccountDeletionBlockedException(AccountDeletionBlockedException::PLATFORM_ADMIN);
        }

        $blocked = null;

        $request = DB::transaction(function () use ($user, $kind, $source, &$blocked): AccountDeletionRequest {
            $open = AccountDeletionRequest::query()
                ->where('user_id', $user->id)
                ->whereIn('status', [AccountDeletionRequest::AWAITING, AccountDeletionRequest::SCHEDULED])
                ->lockForUpdate()
                ->first();

            if ($open instanceof AccountDeletionRequest && $open->status === AccountDeletionRequest::SCHEDULED) {
                return $open;
            }

            if ($open instanceof AccountDeletionRequest) {
                $open->forceFill(['status' => AccountDeletionRequest::CANCELLED, 'cancelled_at' => CarbonImmutable::now()])->save();
            }

            $request = AccountDeletionRequest::query()->create([
                'user_id' => $user->id,
                'kind' => $kind,
                'source' => $source,
                'status' => AccountDeletionRequest::AWAITING,
                'email_hash' => $user->email !== null ? self::emailHash($user->email) : null,
                'requested_at' => CarbonImmutable::now(),
            ]);

            $blocked = $this->scheduleLocked($request);

            return $request;
        });

        if ($blocked instanceof AccountDeletionBlockedException) {
            throw $blocked;
        }

        if ($user->email !== null) {
            $this->sendScheduledMail($request, $user->email);
        }

        return $request;
    }

    public function cancel(string $requestId): bool
    {
        return DB::transaction(function () use ($requestId): bool {
            $locked = AccountDeletionRequest::query()->whereKey($requestId)->lockForUpdate()->first();

            if (! $locked instanceof AccountDeletionRequest || $locked->status !== AccountDeletionRequest::SCHEDULED) {
                return false;
            }

            $locked->forceFill(['status' => AccountDeletionRequest::CANCELLED, 'cancelled_at' => CarbonImmutable::now()])->save();
            $this->record('account.deletion.cancelled', $locked, $locked->user);

            return true;
        });
    }

    public function open(User $user): ?AccountDeletionRequest
    {
        return AccountDeletionRequest::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [AccountDeletionRequest::AWAITING, AccountDeletionRequest::SCHEDULED])
            ->first();
    }

    /** Izvrsava sve zahtjeve kojima je grace period istekao. Vraca broj izvrsenih. */
    public function processDue(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $done = 0;

        $ids = AccountDeletionRequest::query()
            ->where('status', AccountDeletionRequest::SCHEDULED)
            ->where('scheduled_for', '<=', $now)
            ->orderBy('scheduled_for')
            ->pluck('id');

        foreach ($ids as $id) {
            if (is_string($id) && $this->execute($id)) {
                $done++;
            }
        }

        return $done;
    }

    public function execute(string $requestId): bool
    {
        $request = AccountDeletionRequest::query()->with('user')->find($requestId);

        if (! $request instanceof AccountDeletionRequest || $request->status !== AccountDeletionRequest::SCHEDULED) {
            return false;
        }

        $user = $request->user;

        try {
            // Ponovna provjera: u grace periodu je mogao nastati nov termin ili placena pretplata.
            $this->anonymizer->assertCanDelete($user);
        } catch (AccountDeletionBlockedException $blocked) {
            $request->forceFill(['status' => AccountDeletionRequest::BLOCKED, 'blocked_reason' => $blocked->reason])->save();
            $this->record('account.deletion.blocked', $request, $user, ['reason' => $blocked->reason]);

            return false;
        }

        $email = $user->email;
        $locale = $user->locale;

        $counts = $this->anonymizer->anonymize($user);

        $request->forceFill(['status' => AccountDeletionRequest::COMPLETED, 'completed_at' => CarbonImmutable::now()])->save();
        $this->record('account.deletion.completed', $request, $user, $counts);

        if ($email !== null) {
            Mail::to($email)->queue(new AccountDeletionMail(AccountDeletionMail::COMPLETED, null, null, $locale));
        }

        return true;
    }

    private function scheduleLocked(AccountDeletionRequest $request): ?AccountDeletionBlockedException
    {
        $user = $request->user;

        try {
            $this->anonymizer->assertCanDelete($user);
        } catch (AccountDeletionBlockedException $blocked) {
            $request->forceFill(['status' => AccountDeletionRequest::BLOCKED, 'blocked_reason' => $blocked->reason])->save();
            $this->record('account.deletion.blocked', $request, $user, ['reason' => $blocked->reason]);

            return $blocked;
        }

        $now = CarbonImmutable::now();
        $request->forceFill([
            'status' => AccountDeletionRequest::SCHEDULED,
            'confirmed_at' => $now,
            'scheduled_for' => $now->addDays(self::graceDays()),
        ])->save();

        $this->record('account.deletion.scheduled', $request, $user, ['scheduled_for' => $request->scheduled_for?->toIso8601String()]);

        return null;
    }

    private function sendScheduledMail(AccountDeletionRequest $request, ?string $email): void
    {
        if ($email === null || $request->scheduled_for === null) {
            return;
        }

        $url = URL::temporarySignedRoute('account-deletion.cancel', $request->scheduled_for, ['deletionRequest' => $request->id]);

        Mail::to($email)->queue(new AccountDeletionMail(AccountDeletionMail::SCHEDULED, $url, $request->scheduled_for, $request->user->locale));
    }

    private function contactEmail(AccountDeletionRequest $request): ?string
    {
        return $request->user->email;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function record(string $action, AccountDeletionRequest $request, User $user, array $context = []): void
    {
        $identityId = PatientIdentity::query()->where('user_id', $user->id)->value('id');

        $this->audit->record(new AuditEvent(
            action: $action,
            resourceType: 'account_deletion_requests',
            resourceId: $request->id,
            patientIdentityId: is_string($identityId) ? $identityId : null,
            purpose: $request->kind === AccountDeletionRequest::KIND_CLIENT ? Purpose::PatientSelfService->value : null,
            consentGrantId: null,
            result: 'success',
            context: ['kind' => $request->kind, 'source' => $request->source] + $context,
            actorUserId: $user->id,
        ));
        $this->audit->flush();
    }
}
