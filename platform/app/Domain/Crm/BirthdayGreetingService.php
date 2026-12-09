<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Messaging\ClientMessageSender;
use App\Domain\Notifications\OutboundMessage;
use App\Domain\Notifications\ReminderLocaleResolver;
use App\Models\Organization;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIdentity;
use Carbon\CarbonImmutable;

/**
 * Automatska rodjendanska cestitka (opcionalno + bonus bodovi). Salje se SAMO klijentima sa
 * pristankom za marketing (`marketing_opt_in`) kod biznisa koji je ukljucio cestitke, jednom
 * godisnje (`birthday_greeted_year`), kroz messaging kaskadu. Poruka nosi samo ime biznisa.
 * Datum rodjenja je sifrovan u globalnom identitetu; poredi se u PHP-u (29. feb -> 28. feb
 * u godinama bez prestupnog dana).
 */
final class BirthdayGreetingService
{
    public const string TEMPLATE = 'birthday_greeting';

    public function __construct(
        private readonly CrmSettingsRepository $settings,
        private readonly ClientMessageSender $sender,
        private readonly LoyaltyService $loyalty,
        private readonly ReminderLocaleResolver $locales,
    ) {}

    /**
     * Pokrenuti u tenant kontekstu organizacije. Vraca broj poslatih cestitki.
     */
    public function run(Organization $organization, ?CarbonImmutable $today = null): int
    {
        $today ??= CarbonImmutable::now();
        $settings = $this->settings->forOrganization($organization->id);

        if (! $settings->birthday_greeting_enabled) {
            return 0;
        }

        $sent = 0;
        $records = OrganizationPatientRecord::query()
            ->where('status', 'active')
            ->where('marketing_opt_in', true)
            ->where(fn ($q) => $q->whereNull('birthday_greeted_year')->orWhere('birthday_greeted_year', '<', $today->year))
            ->with('patientIdentity.user')
            ->get();

        foreach ($records as $record) {
            $patient = $record->patientIdentity;

            if (! $patient instanceof PatientIdentity || ! self::isBirthday($patient, $today)) {
                continue;
            }

            $locale = $this->locales->resolveFor($patient, $organization->country_code);
            $name = trim((string) ($organization->public_name ?? $organization->legal_name));
            $text = trans('growth.messages.birthday', ['practice' => $name], $locale);
            $text = is_string($text) && ! str_starts_with($text, 'growth.') ? $text : trans('growth.messages.birthday', ['practice' => $name], 'bs');

            if (! $this->sender->send($organization->id, $patient, new OutboundMessage(self::TEMPLATE, (string) $text, [$name]), self::TEMPLATE)) {
                continue;
            }

            $record->birthday_greeted_year = $today->year;
            $record->save();

            if ($settings->birthday_bonus_points > 0) {
                $this->loyalty->award($record, $settings->birthday_bonus_points, 'birthday', null, null);
            }

            $sent++;
        }

        return $sent;
    }

    public static function isBirthday(PatientIdentity $patient, CarbonImmutable $today): bool
    {
        $dob = EncryptedBinary::decrypt($patient->date_of_birth_enc);

        if ($dob === null || preg_match('/^\d{4}-(\d{2})-(\d{2})/', $dob, $m) !== 1) {
            return false;
        }

        [$month, $day] = [(int) $m[1], (int) $m[2]];

        if ($month === 2 && $day === 29 && ! $today->isLeapYear()) {
            $day = 28;
        }

        return $today->month === $month && $today->day === $day;
    }
}
