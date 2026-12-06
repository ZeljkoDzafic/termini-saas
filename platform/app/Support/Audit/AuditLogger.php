<?php

declare(strict_types=1);

namespace App\Support\Audit;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Upisuje u access_audit_logs (db/schema.sql sekcija 11). Ustav §4: append-only — AccessAuditLog
 * model već baca LogicException na update()/delete(), ova klasa se toga ne dotiče, samo INSERT-uje.
 *
 * Baferuje događaje u memoriji (record()) i upisuje ih jednim batch INSERT-om (flush()) — poziva
 * ga App\Http\Middleware\AuditRequest na kraju zahtjeva (u finally bloku, da se izvrši i kad
 * $next() baci izuzetak, npr. ResolveTenant koji odbija pristup). Registrovan kao singleton
 * (AppServiceProvider) da middleware, policy sloj i ReadAuditAggregator dijele isti bafer.
 */
final class AuditLogger
{
    /**
     * Ustav §7 / ARCHITECTURE.md: ključevi koji NIKAD ne smiju stići do audit loga — anamneza,
     * opis simptoma, autentikacioni token, signed URL. Klasna konstanta (ne static lokalna
     * varijabla) da PHPStan zna tačan tip liste, ne "mixed".
     *
     * @var list<string>
     */
    private const array DENIED_CONTEXT_KEYS = [
        'anamnesis', 'anamneza', 'symptom', 'symptoms', 'symptom_description',
        'token', 'access_token', 'signed_url', 'signed_url_token', 'password', 'password_hash',
        'content', 'content_enc', 'note', 'notes', 'clinical_note', 'clinical_notes',
        'national_id', 'national_id_hash', 'ssn',
    ];

    /** @var list<array<string, mixed>> */
    private array $buffer = [];

    public function record(AuditEvent $event, ?CarbonInterface $occurredAt = null): void
    {
        $this->buffer[] = [
            'occurred_at' => ($occurredAt ?? Carbon::now())->toDateTimeString(),
            'actor_user_id' => $event->actorUserId,
            'acting_organization_id' => $event->actingOrganizationId,
            'patient_identity_id' => $event->patientIdentityId,
            'action' => $event->action,
            'resource_type' => $event->resourceType,
            'resource_id' => $event->resourceId,
            'purpose' => $event->purpose,
            'consent_grant_id' => $event->consentGrantId,
            'result' => $event->result,
            'context' => json_encode(self::scrub($event->context), JSON_THROW_ON_ERROR),
        ];
    }

    /**
     * Broj bafovanih, još neupisanih događaja — koristan za testove i dijagnostiku.
     */
    public function pendingCount(): int
    {
        return count($this->buffer);
    }

    public function flush(): void
    {
        if ($this->buffer === []) {
            return;
        }

        $rows = $this->buffer;
        $this->buffer = [];

        $this->warnIfPartitionMissing($rows);

        // Append-only po Ustavu §4: ovo je jedini put u kodu koji piše u access_audit_logs, i
        // radi to isključivo kroz INSERT (batch, jedan roundtrip za sve bafovane događaje).
        DB::table('access_audit_logs')->insert($rows);
    }

    /**
     * Ustav §7 / ARCHITECTURE.md: audit NIKAD ne smije sadržati anamnezu, opis simptoma,
     * autentikacioni token ni signed URL za dokument. Posljednja linija odbrane — poziva se
     * automatski nad SVAKIM context nizom prije upisa, rekurzivno, bez obzira odakle
     * AuditEvent dolazi.
     *
     * @param  array<array-key, mixed>  $context
     * @return array<array-key, mixed>
     */
    public static function scrub(array $context): array
    {
        $scrubbed = [];

        foreach ($context as $key => $value) {
            if (in_array(strtolower((string) $key), self::DENIED_CONTEXT_KEYS, true)) {
                continue;
            }

            $scrubbed[$key] = is_array($value) ? self::scrub($value) : $value;
        }

        return $scrubbed;
    }

    /**
     * db/schema.sql sekcija 11: access_audit_logs_default hvata sve što ne upadne u eksplicitnu
     * mjesečnu particiju, pa INSERT nikad ne puca — ali tiho padanje u DEFAULT particiju je samo
     * po sebi operativni signal (zaboravljena scheduled particija) koji ne smije proći nezapaženo.
     * Audit NE smije prekinuti klinički rad (Ustav §4 je obavezan), pa se ovo samo loguje.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function warnIfPartitionMissing(array $rows): void
    {
        $months = [];

        foreach ($rows as $row) {
            /** @var string $occurredAt */
            $occurredAt = $row['occurred_at'];
            $months[substr($occurredAt, 0, 7)] = true;
        }

        foreach (array_keys($months) as $month) {
            $partition = 'access_audit_logs_'.str_replace('-', '_', $month);

            $exists = DB::table('pg_tables')
                ->where('schemaname', 'public')
                ->where('tablename', $partition)
                ->exists();

            if (! $exists) {
                Log::warning("Audit particija {$partition} ne postoji — redovi idu u DEFAULT particiju access_audit_logs_default.", [
                    'partition' => $partition,
                ]);
            }
        }
    }
}
