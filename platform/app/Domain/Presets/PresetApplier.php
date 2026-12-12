<?php

declare(strict_types=1);

namespace App\Domain\Presets;

use App\Domain\Billing\Plans\EntitlementService;
use App\Domain\Tables\TableConfig;
use App\Enums\PlanFeature;
use App\Models\ClientTag;
use App\Models\DiningArea;
use App\Models\DiningTable;
use App\Models\Location;
use App\Models\LocationOpeningHour;
use App\Models\MessageTemplate;
use App\Models\Organization;
use App\Models\PresetApplication;
use App\Models\PresetForm;
use App\Models\PriceItem;
use App\Models\Resource;
use App\Models\Service;
use App\Models\ServicePackage;
use App\Models\ServicePhase;
use App\Models\TableAdjacency;
use App\Models\TableDwellRule;
use App\Models\TableSetting;
use App\Models\TableShift;
use App\Models\VoucherTemplate;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Database\Values\DateRange;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Primjena preseta na biznis (spec 005): idempotentno i u jednoj transakciji.
 *
 *  - plan() je dry-run ("pregled prije primjene"): cita stanje i vraca sta ce nastati, sta vec
 *    postoji i sta se preskace i zasto, bez ijednog upisa;
 *  - apply() izvrsava isti plan u transakciji (greska u bilo kojem koraku ponistava sve), upisuje
 *    dnevnik primjene i audit zapis;
 *  - idempotencija: entiteti nose stabilan kljuc `<preset>:<kod>` (kolona preset_key sa parcijalnim
 *    UNIQUE indeksom), pa ponovna primjena ne duplicira i ne prepisuje izmjene vlasnika;
 *  - plan biznisa (EntitlementService): depozit i paketi se kreiraju samo ako ih plan ima; inace se
 *    preset primjenjuje djelimicno uz jasan razlog (usluge sa obaveznim depozitom tada idu na potvrdu
 *    osoblja);
 *  - tenant: sve ide kroz TenantContext + RLS varijablu, a lokacija se trazi tenant-scoped upitom.
 */
final class PresetApplier
{
    public function __construct(
        private readonly PresetRegistry $registry,
        private readonly PresetValidator $validator,
        private readonly PresetPricing $pricing,
        private readonly EntitlementService $entitlements,
        private readonly TenantContext $tenant,
        private readonly SetsPostgresTenantVariable $variable,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Javni atribut djelatnosti za imenik: kljuc vgradjenog preseta se dodaje u `organizations.activity_keys`
     * (custom_* preseti nisu javni pojam). Idempotentno.
     */
    private function recordActivity(string $organizationId, string $presetKey): void
    {
        if (! array_key_exists($presetKey, $this->registry->builtin())) {
            return;
        }

        DB::update(
            'UPDATE organizations SET activity_keys = (SELECT COALESCE(array_agg(DISTINCT k ORDER BY k), \'{}\') FROM unnest(activity_keys || ARRAY[?]::text[]) AS k) WHERE id = ?',
            [$presetKey, $organizationId],
        );
    }

    /**
     * @throws PresetException
     */
    public function plan(string $organizationId, string $presetKey, PresetSelection $selection): PresetPlan
    {
        return $this->scoped($organizationId, fn (): PresetPlan => $this->buildPlan($organizationId, $presetKey, $selection));
    }

    /**
     * @throws PresetException
     */
    public function apply(string $organizationId, string $presetKey, PresetSelection $selection, ?string $actorUserId = null): PresetPlan
    {
        return $this->scoped($organizationId, function () use ($organizationId, $presetKey, $selection, $actorUserId): PresetPlan {
            $plan = $this->buildPlan($organizationId, $presetKey, $selection);
            $created = [];
            $serviceIds = [];

            foreach ($plan->creates() as $item) {
                $this->create($organizationId, $presetKey, $item, $serviceIds, $actorUserId);
                $created[$item->section->value] = ($created[$item->section->value] ?? 0) + 1;
            }

            $counts = $plan->counts();
            PresetApplication::create([
                'organization_id' => $organizationId,
                'preset_key' => $presetKey,
                'sections' => array_keys($created),
                'groups' => $selection->groups ?? [],
                'summary' => [
                    'counts' => $counts,
                    'created' => $created,
                    'skipped' => $plan->skipReasons(),
                    'plan' => $plan->plan,
                    'terminology' => $plan->preset['terminology'] ?? [],
                    'checklist' => array_column(PresetArr::rows($plan->preset['checklist'] ?? []), 'code'),
                    'recommended_plan' => $plan->preset['recommended_plan'] ?? null,
                ],
                'applied_by_user_id' => $actorUserId,
                'applied_at' => now(),
            ]);

            $this->recordActivity($organizationId, $presetKey);

            $this->audit->record(new AuditEvent(
                action: 'presets.applied',
                resourceType: 'organizations',
                resourceId: $organizationId,
                patientIdentityId: null,
                purpose: 'administration',
                consentGrantId: null,
                result: 'success',
                context: ['preset' => $presetKey, 'created' => $created, 'skipped' => count($plan->skipped())],
                actorUserId: $actorUserId,
                actingOrganizationId: $organizationId,
            ));

            return $plan;
        });
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $callback
     * @return T
     */
    private function scoped(string $organizationId, \Closure $callback): mixed
    {
        return $this->tenant->runFor($organizationId, fn (): mixed => DB::transaction(function () use ($organizationId, $callback): mixed {
            $this->variable->set($organizationId);

            return $callback();
        }));
    }

    private function buildPlan(string $organizationId, string $presetKey, PresetSelection $sel): PresetPlan
    {
        $preset = $this->registry->resolved($presetKey, $sel->locale);

        if ($preset === null) {
            throw PresetException::because(isset($this->registry->builtin()[$presetKey]) ? PresetException::DISABLED : PresetException::UNKNOWN);
        }

        $errors = $this->validator->validate($preset);

        if ($errors !== []) {
            throw PresetException::because(PresetException::INVALID, $errors);
        }

        $currencyValue = Organization::query()->whereKey($organizationId)->value('default_currency');
        $currency = is_string($currencyValue) ? $currencyValue : 'BAM';
        $planModel = $this->entitlements->plan($organizationId);
        $location = $this->location($sel);
        $supported = array_values(array_filter((array) config('business_presets.supported_capabilities'), 'is_string'));
        $items = [];
        $serviceOk = [];

        $unsupported = static function (mixed $requires) use ($supported): ?string {
            foreach (is_array($requires) ? $requires : [] as $capability) {
                if (is_string($capability) && ! in_array($capability, $supported, true)) {
                    return $capability;
                }
            }

            return null;
        };

        if ($sel->has(PresetSection::Services)) {
            $items = [...$items, ...$this->services($presetKey, $preset, $sel, $currency, $planModel->hasFeature(PlanFeature::Deposits), $unsupported, $serviceOk)];
        } else {
            foreach (PresetArr::rows($preset['services'] ?? []) as $s) {
                $serviceOk[PresetArr::str($s, 'code')] = Service::query()->where('preset_key', $presetKey.':'.PresetArr::str($s, 'code'))->exists();
            }
        }

        if ($sel->has(PresetSection::Resources)) {
            $items = [...$items, ...$this->resources($presetKey, $preset, $sel, $location, $unsupported)];
        }

        if ($sel->has(PresetSection::Rules)) {
            $items = [...$items, ...$this->rules($presetKey, $preset, $location, $sel->locale)];
        }

        if ($sel->has(PresetSection::Messages)) {
            $items = [...$items, ...$this->messages($presetKey, $preset)];
        }

        if ($sel->has(PresetSection::Tags)) {
            $items = [...$items, ...$this->tags($presetKey, $preset)];
        }

        if ($sel->has(PresetSection::Packages)) {
            $items = [...$items, ...$this->packages($presetKey, $preset, $currency, $planModel->hasFeature(PlanFeature::Packages), $serviceOk)];
        }

        if ($sel->has(PresetSection::Forms)) {
            $items = [...$items, ...$this->forms($presetKey, $preset, $unsupported)];
        }

        if ($sel->has(PresetSection::Vouchers)) {
            $items = [...$items, ...$this->vouchers($presetKey, $preset, $currency, $planModel->hasFeature(PlanFeature::Vouchers), $sel->locale)];
        }

        if ($sel->has(PresetSection::Tables)) {
            $items = [...$items, ...$this->tables($presetKey, $preset, $sel, $location, $unsupported)];
        }

        return new PresetPlan($items, $preset, $planModel->code);
    }

    private function location(PresetSelection $sel): ?Location
    {
        $query = Location::query()->where('active', true);

        if ($sel->locationId !== null) {
            $query->whereKey($sel->locationId);
        }

        $location = $query->orderBy('name')->first();

        return $location instanceof Location ? $location : null;
    }

    /**
     * @param  array<string, mixed>  $preset
     * @param  \Closure(mixed): ?string  $unsupported
     * @param  array<string, bool>  $serviceOk
     * @return list<PresetPlanItem>
     */
    private function services(string $key, array $preset, PresetSelection $sel, string $currency, bool $hasDeposits, \Closure $unsupported, array &$serviceOk): array
    {
        $items = [];
        $required = PresetArr::strings($preset, 'deposit_required_groups');
        $from = PresetArr::str($preset, 'currency', 'BAM');

        foreach (PresetArr::rows($preset['services'] ?? []) as $s) {
            $code = PresetArr::str($s, 'code');
            $serviceOk[$code] = false;

            if (! $sel->includesGroup(PresetArr::str($s, 'group'))) {
                continue;
            }

            $section = PresetSection::Services;
            $name = PresetArr::str($s, 'name');

            if (($missing = $unsupported($s['requires'] ?? [])) !== null) {
                $items[] = new PresetPlanItem($section, $code, $name, PresetPlanItem::SKIP, 'requires_core', $missing);

                continue;
            }

            if (Service::query()->where('preset_key', $key.':'.$code)->exists()) {
                $serviceOk[$code] = true;
                $items[] = new PresetPlanItem($section, $code, $name, PresetPlanItem::EXISTS);

                continue;
            }

            $price = $this->pricing->price(array_values(is_array($s['price'] ?? null) ? $s['price'] : []), $currency, $from);
            $mode = PresetArr::str($s, 'booking_mode');
            $deposit = ['type' => 'none', 'value' => 0.0];
            $extra = [];
            $detail = null;

            if (is_array($s['deposit'] ?? null)) {
                if ($hasDeposits) {
                    $deposit = $this->pricing->deposit(array_values($s['deposit']), $currency, $from);
                } else {
                    $extra[] = new PresetPlanItem($section, $code.'.deposit', $name, PresetPlanItem::SKIP, 'plan_feature', PlanFeature::Deposits->value);

                    if (in_array($s['group'], $required, true) && $mode === 'direct') {
                        $mode = 'indirect';
                        $detail = 'indirect_fallback';
                    }
                }
            }

            $serviceOk[$code] = true;
            $items[] = new PresetPlanItem($section, $code, $name, PresetPlanItem::CREATE, null, $detail, [
                'service' => [
                    'name' => $name,
                    'category' => $this->groupName($preset, PresetArr::str($s, 'group')),
                    'duration_min' => $s['duration'],
                    'buffer_before_min' => $s['buffer_before'],
                    'buffer_after_min' => $s['buffer_after'],
                    'booking_mode' => $mode,
                    'required_capabilities' => [],
                    'public' => true,
                    'emergency' => false,
                    'aftercare_instructions' => is_string($s['aftercare'] ?? null) ? $s['aftercare'] : null,
                    'deposit_type' => $deposit['type'],
                    'deposit_value' => $deposit['value'],
                    'group_capacity' => isset($s['group_capacity']) && is_int($s['group_capacity']) ? $s['group_capacity'] : null,
                ],
                'phases' => is_array($s['phases'] ?? null) ? array_values($s['phases']) : [],
                'price' => ['name' => $name, 'price_type' => $price['type'], 'amount_min' => $price['min'], 'amount_max' => $price['max'], 'currency' => $currency],
            ]);
            array_push($items, ...$extra);
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $preset
     * @param  \Closure(mixed): ?string  $unsupported
     * @return list<PresetPlanItem>
     */
    private function resources(string $key, array $preset, PresetSelection $sel, ?Location $location, \Closure $unsupported): array
    {
        $items = [];
        $section = PresetSection::Resources;

        foreach (PresetArr::rows($preset['resources'] ?? []) as $r) {
            $groups = PresetArr::strings($r, 'groups');

            if ($groups !== [] && array_filter($groups, static fn (string $g): bool => $sel->includesGroup($g)) === []) {
                continue;
            }

            $count = PresetArr::int($r, 'count');

            for ($n = 1; $n <= $count; $n++) {
                $code = PresetArr::str($r, 'code').'_'.$n;
                $name = $count > 1 ? PresetArr::str($r, 'name').' '.$n : PresetArr::str($r, 'name');

                if (($missing = $unsupported($r['requires'] ?? [])) !== null) {
                    $items[] = new PresetPlanItem($section, $code, $name, PresetPlanItem::SKIP, 'requires_core', $missing);
                } elseif (Resource::query()->where('preset_key', $key.':'.$code)->exists()) {
                    $items[] = new PresetPlanItem($section, $code, $name, PresetPlanItem::EXISTS);
                } elseif ($location === null) {
                    $items[] = new PresetPlanItem($section, $code, $name, PresetPlanItem::SKIP, 'no_location');
                } else {
                    $items[] = new PresetPlanItem($section, $code, $name, PresetPlanItem::CREATE, null, null, ['resource' => [
                        'location_id' => $location->id,
                        'resource_type' => $r['type'],
                        'name' => $name,
                        'capabilities' => $r['capabilities'],
                        'active' => true,
                    ]]);
                }
            }
        }

        return $items;
    }

    /**
     * Rezervacija stolova (spec 006): zone, stolovi (+ susjedstvo uzastopnih stolova iste vrste), smjene, trajanje boravka i podesavanja lokacije.
     * Idempotentno po `preset_key`; trajanje boravka se kreira samo kad lokacija nema nijedno pravilo, a ukljucivanje/podesavanja samo prvi put.
     *
     * @param  array<string, mixed>  $preset
     * @param  \Closure(mixed): ?string  $unsupported
     * @return list<PresetPlanItem>
     */
    private function tables(string $key, array $preset, PresetSelection $sel, ?Location $location, \Closure $unsupported): array
    {
        $t = PresetArr::map($preset, 'tables');

        if ($t === []) {
            return [];
        }

        $section = PresetSection::Tables;
        $items = [];
        $inGroups = static fn (array $row): bool => ($g = PresetArr::strings($row, 'groups')) === [] || array_filter($g, static fn (string $x): bool => $sel->includesGroup($x)) !== [];

        if (($missing = $unsupported($preset['requires'] ?? [])) !== null) {
            return [new PresetPlanItem($section, 'tables', PresetLang::rule('tables', $sel->locale), PresetPlanItem::SKIP, 'requires_core', $missing)];
        }

        if ($location === null) {
            return [new PresetPlanItem($section, 'tables', PresetLang::rule('tables', $sel->locale), PresetPlanItem::SKIP, 'no_location')];
        }

        $settingsApplied = PresetApplication::query()->where('preset_key', $key)->get()->contains(static fn (PresetApplication $a): bool => in_array('tables', $a->sections, true));
        $items[] = $settingsApplied || TableSetting::query()->whereKey($location->id)->exists()
            ? new PresetPlanItem($section, 'settings', PresetLang::rule('table_settings', $sel->locale), PresetPlanItem::EXISTS, 'already_applied')
            : new PresetPlanItem($section, 'settings', PresetLang::rule('table_settings', $sel->locale), PresetPlanItem::CREATE, null, null, ['kind' => 'settings', 'location_id' => $location->id, 'settings' => PresetArr::map($t, 'settings')]);

        foreach (PresetArr::rows($t['areas'] ?? []) as $a) {
            if (! $inGroups($a)) {
                continue;
            }

            $code = 'area_'.PresetArr::str($a, 'code');
            $name = PresetArr::str($a, 'name');
            $items[] = DiningArea::query()->where('preset_key', $key.':'.$code)->exists()
                ? new PresetPlanItem($section, $code, $name, PresetPlanItem::EXISTS)
                : new PresetPlanItem($section, $code, $name, PresetPlanItem::CREATE, null, null, ['kind' => 'area', 'location_id' => $location->id, 'name' => $name, 'position' => count($items)]);
        }

        $position = 0;

        foreach (PresetArr::rows($t['tables'] ?? []) as $r) {
            if (! $inGroups($r)) {
                continue;
            }

            $count = PresetArr::int($r, 'count');
            $areaKey = 'area_'.PresetArr::str($r, 'area');

            for ($n = 1; $n <= $count; $n++) {
                $code = 'table_'.PresetArr::str($r, 'code').'_'.$n;
                $label = PresetArr::str($r, 'name').' '.$n;
                $position++;

                if (DiningTable::query()->where('preset_key', $key.':'.$code)->exists()) {
                    $items[] = new PresetPlanItem($section, $code, $label, PresetPlanItem::EXISTS);
                } elseif (! DiningArea::query()->where('preset_key', $key.':'.$areaKey)->exists() && ! $this->planned($items, $areaKey)) {
                    $items[] = new PresetPlanItem($section, $code, $label, PresetPlanItem::SKIP, 'area_missing', PresetArr::str($r, 'area'));
                } else {
                    $items[] = new PresetPlanItem($section, $code, $label, PresetPlanItem::CREATE, null, null, [
                        'kind' => 'table', 'location_id' => $location->id, 'area' => $areaKey, 'label' => $label,
                        'min' => PresetArr::int($r, 'min'), 'max' => PresetArr::int($r, 'max'), 'position' => $position,
                        'previous' => ($r['chain'] ?? false) === true && $n > 1 ? 'table_'.PresetArr::str($r, 'code').'_'.($n - 1) : null,
                    ]);
                }
            }
        }

        foreach (PresetArr::rows($t['shifts'] ?? []) as $s) {
            if (! $inGroups($s)) {
                continue;
            }

            foreach (is_array($s['days'] ?? null) ? $s['days'] : [] as $dayRaw) {
                $day = is_numeric($dayRaw) ? $dayRaw : 0;
                $code = 'shift_'.PresetArr::str($s, 'code').'_'.$day;
                $name = PresetArr::str($s, 'name');
                $items[] = TableShift::query()->where('preset_key', $key.':'.$code)->exists()
                    ? new PresetPlanItem($section, $code, $name.' ('.$day.')', PresetPlanItem::EXISTS)
                    : new PresetPlanItem($section, $code, $name.' ('.$day.')', PresetPlanItem::CREATE, null, null, [
                        'kind' => 'shift', 'location_id' => $location->id, 'weekday' => $day, 'name' => $name,
                        'starts' => PresetArr::str($s, 'starts'), 'last' => PresetArr::str($s, 'last'), 'ends' => PresetArr::str($s, 'ends'),
                    ]);
            }
        }

        $hasRules = TableDwellRule::query()->where('location_id', $location->id)->exists();
        $dwell = is_array($t['dwell'] ?? null) ? $t['dwell'] : [];

        if ($dwell !== []) {
            $items[] = $hasRules
                ? new PresetPlanItem($section, 'dwell_rules', PresetLang::rule('dwell_rules', $sel->locale), PresetPlanItem::EXISTS, 'already_applied')
                : new PresetPlanItem($section, 'dwell_rules', PresetLang::rule('dwell_rules', $sel->locale), PresetPlanItem::CREATE, null, null, ['kind' => 'dwell', 'location_id' => $location->id, 'rules' => $dwell]);
        }

        return $items;
    }

    /**
     * @param  list<PresetPlanItem>  $items
     */
    private function planned(array $items, string $code): bool
    {
        foreach ($items as $item) {
            if ($item->code === $code && $item->willCreate()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $preset
     * @return list<PresetPlanItem>
     */
    private function rules(string $key, array $preset, ?Location $location, string $locale): array
    {
        $section = PresetSection::Rules;

        if ($location === null) {
            return [
                new PresetPlanItem($section, 'booking_rules', PresetLang::rule('booking_rules', $locale), PresetPlanItem::SKIP, 'no_location'),
                new PresetPlanItem($section, 'opening_hours', PresetLang::rule('opening_hours', $locale), PresetPlanItem::SKIP, 'no_location'),
            ];
        }

        $rules = PresetArr::map($preset, 'booking_rules');
        $applied = PresetApplication::query()->where('preset_key', $key)->get()->contains(static fn (PresetApplication $a): bool => in_array('rules', $a->sections, true));
        $items = [$applied
            ? new PresetPlanItem($section, 'booking_rules', PresetLang::rule('booking_rules', $locale), PresetPlanItem::EXISTS, 'already_applied')
            : new PresetPlanItem($section, 'booking_rules', PresetLang::rule('booking_rules', $locale), PresetPlanItem::CREATE, null, null, ['location_id' => $location->id, 'location' => [
                'booking_min_notice_minutes' => $rules['min_notice_minutes'],
                'booking_max_advance_days' => $rules['max_advance_days'],
                'max_bookings_per_day' => $rules['max_bookings_per_day'] ?? null,
                'patient_self_cancel' => $rules['patient_self_cancel'],
                'patient_cancel_notice_hours' => $rules['patient_cancel_notice_hours'],
                'patient_self_reschedule' => $rules['patient_self_reschedule'],
            ]])];

        $hasHours = LocationOpeningHour::query()->where('location_id', $location->id)->exists();
        $items[] = $hasHours
            ? new PresetPlanItem($section, 'opening_hours', PresetLang::rule('opening_hours', $locale), PresetPlanItem::EXISTS, 'has_hours')
            : new PresetPlanItem($section, 'opening_hours', PresetLang::rule('opening_hours', $locale), PresetPlanItem::CREATE, null, null, ['location_id' => $location->id, 'hours' => $preset['opening_hours']]);

        return $items;
    }

    /**
     * @param  array<string, mixed>  $preset
     * @return list<PresetPlanItem>
     */
    private function messages(string $key, array $preset): array
    {
        $items = [];

        foreach (PresetArr::rows($preset['messages'] ?? []) as $m) {
            $code = PresetArr::str($m, 'code');
            $name = PresetArr::str($m, 'name');
            $section = PresetSection::Messages;

            if (MessageTemplate::query()->where('preset_key', $key.':'.$code)->exists()) {
                $items[] = new PresetPlanItem($section, $code, $name, PresetPlanItem::EXISTS);
            } elseif (MessageTemplate::query()->where('name', $name)->exists()) {
                $items[] = new PresetPlanItem($section, $code, $name, PresetPlanItem::SKIP, 'name_taken');
            } else {
                $items[] = new PresetPlanItem($section, $code, $name, PresetPlanItem::CREATE, null, null, ['message' => ['name' => $name, 'body' => $m['body']]]);
            }
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $preset
     * @return list<PresetPlanItem>
     */
    private function tags(string $key, array $preset): array
    {
        $items = [];

        foreach (PresetArr::rows($preset['tags'] ?? []) as $t) {
            $code = PresetArr::str($t, 'code');
            $name = PresetArr::str($t, 'name');
            $section = PresetSection::Tags;

            if (ClientTag::query()->where('preset_key', $key.':'.$code)->exists()) {
                $items[] = new PresetPlanItem($section, $code, $name, PresetPlanItem::EXISTS);
            } elseif (ClientTag::query()->where('name', $name)->exists()) {
                $items[] = new PresetPlanItem($section, $code, $name, PresetPlanItem::SKIP, 'name_taken');
            } else {
                $items[] = new PresetPlanItem($section, $code, $name, PresetPlanItem::CREATE, null, null, ['tag' => ['name' => $name, 'color' => $t['color']]]);
            }
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $preset
     * @param  array<string, bool>  $serviceOk
     * @return list<PresetPlanItem>
     */
    private function packages(string $key, array $preset, string $currency, bool $hasFeature, array $serviceOk): array
    {
        $items = [];
        $section = PresetSection::Packages;

        foreach (PresetArr::rows($preset['packages'] ?? []) as $p) {
            $code = PresetArr::str($p, 'code');
            $name = PresetArr::str($p, 'name');

            if (! ($serviceOk[PresetArr::str($p, 'service')] ?? false)) {
                // Usluga nije u izabranim podgrupama (ili je preskocena): paket bi ostao bez usluge.
                if (ServicePackage::query()->where('preset_key', $key.':'.$code)->doesntExist()) {
                    $items[] = new PresetPlanItem($section, $code, $name, PresetPlanItem::SKIP, 'service_missing', PresetArr::str($p, 'service'));
                }

                continue;
            }

            if (ServicePackage::query()->where('preset_key', $key.':'.$code)->exists()) {
                $items[] = new PresetPlanItem($section, $code, $name, PresetPlanItem::EXISTS);
            } elseif (! $hasFeature) {
                $items[] = new PresetPlanItem($section, $code, $name, PresetPlanItem::SKIP, 'plan_feature', PlanFeature::Packages->value);
            } else {
                $items[] = new PresetPlanItem($section, $code, $name, PresetPlanItem::CREATE, null, null, ['service_code' => $p['service'], 'package' => [
                    'name' => $name,
                    'sessions' => $p['sessions'],
                    'price' => $this->pricing->convert(is_numeric($p['price'] ?? null) ? (float) $p['price'] : 0.0, $currency, PresetArr::str($preset, 'currency', 'BAM')),
                    'currency' => $currency,
                    'validity_days' => $p['validity_days'],
                    'active' => true,
                ]]);
            }
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $preset
     * @param  \Closure(mixed): ?string  $unsupported
     * @return list<PresetPlanItem>
     */
    private function forms(string $key, array $preset, \Closure $unsupported): array
    {
        $items = [];
        $section = PresetSection::Forms;

        foreach (PresetArr::map($preset, 'forms') as $formKey => $formValue) {
            $form = is_array($formValue) ? $formValue : [];
            $fields = [];

            foreach (PresetArr::rows($form['fields'] ?? []) as $f) {
                if (($missing = $unsupported($f['requires'] ?? [])) !== null) {
                    $items[] = new PresetPlanItem($section, $formKey.'.'.PresetArr::str($f, 'code'), PresetArr::str($f, 'label'), PresetPlanItem::SKIP, 'requires_core', $missing);

                    continue;
                }

                $fields[] = $f;
            }

            $title = PresetArr::str($form, 'title');

            $items[] = PresetForm::query()->where('preset_key', $key)->where('form_key', $formKey)->exists()
                ? new PresetPlanItem($section, (string) $formKey, $title, PresetPlanItem::EXISTS)
                : new PresetPlanItem($section, (string) $formKey, $title, PresetPlanItem::CREATE, null, null, ['form' => ['form_key' => (string) $formKey, 'definition' => ['title' => $title, 'fields' => $fields]]]);
        }

        return $items;
    }

    /**
     * Predlosci poklon bonova iz `vouchers` (iznosi u valuti preseta). Bon se izdaje tek iz predloska.
     *
     * @param  array<string, mixed>  $preset
     * @return list<PresetPlanItem>
     */
    private function vouchers(string $key, array $preset, string $currency, bool $hasFeature, string $locale): array
    {
        $items = [];
        $section = PresetSection::Vouchers;
        $from = PresetArr::str($preset, 'currency', 'BAM');

        foreach (is_array($preset['vouchers'] ?? null) ? $preset['vouchers'] : [] as $raw) {
            if (! is_numeric($raw)) {
                continue;
            }

            $amount = $this->pricing->convert((float) $raw, $currency, $from);
            $code = (string) (int) $raw;
            $name = PresetLang::t('ui.voucher_template_name', ['amount' => rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.').' '.$currency], $locale);

            if (VoucherTemplate::query()->where('preset_key', $key.':'.$code)->exists()) {
                $items[] = new PresetPlanItem($section, $code, $name, PresetPlanItem::EXISTS);
            } elseif (! $hasFeature) {
                $items[] = new PresetPlanItem($section, $code, $name, PresetPlanItem::SKIP, 'plan_feature', PlanFeature::Vouchers->value);
            } else {
                $items[] = new PresetPlanItem($section, $code, $name, PresetPlanItem::CREATE, null, null, ['voucher' => [
                    'name' => $name,
                    'amount' => number_format($amount, 2, '.', ''),
                    'currency' => $currency,
                    'validity_days' => 365,
                    'active' => true,
                ]]);
            }
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $preset
     */
    private function groupName(array $preset, string $group): string
    {
        foreach (PresetArr::rows($preset['groups'] ?? []) as $g) {
            if (($g['code'] ?? null) === $group) {
                return mb_substr(PresetArr::str($g, 'name'), 0, 60);
            }
        }

        return $group;
    }

    private function createTables(string $org, string $key, PresetPlanItem $item): void
    {
        $p = $item->payload;
        $locationId = PresetArr::str($p, 'location_id');

        switch (PresetArr::str($p, 'kind')) {
            case 'settings':
                $values = PresetArr::map($p, 'settings');
                TableSetting::query()->firstOrCreate(['location_id' => $locationId], ['organization_id' => $org, ...array_intersect_key($values, TableConfig::DEFAULTS)]);
                Location::query()->whereKey($locationId)->update(['table_booking_enabled' => true]);
                break;
            case 'area':
                DiningArea::create(['organization_id' => $org, 'location_id' => $locationId, 'name' => PresetArr::str($p, 'name'), 'position' => PresetArr::int($p, 'position'), 'active' => true, 'preset_key' => $key.':'.$item->code]);
                break;
            case 'table':
                $area = DiningArea::query()->where('preset_key', $key.':'.PresetArr::str($p, 'area'))->firstOrFail();
                $resource = Resource::create(['organization_id' => $org, 'location_id' => $locationId, 'resource_type' => 'table', 'name' => PresetArr::str($p, 'label'), 'capabilities' => ['table'], 'active' => true, 'preset_key' => $key.':'.$item->code]);
                $table = DiningTable::create([
                    'organization_id' => $org, 'location_id' => $locationId, 'area_id' => $area->id, 'resource_id' => $resource->id,
                    'label' => PresetArr::str($p, 'label'), 'capacity_min' => PresetArr::int($p, 'min'), 'capacity_max' => PresetArr::int($p, 'max'),
                    'combinable' => true, 'active' => true, 'position' => PresetArr::int($p, 'position'), 'preset_key' => $key.':'.$item->code,
                ]);
                $previous = $p['previous'] ?? null;
                $before = is_string($previous) ? DiningTable::query()->where('preset_key', $key.':'.$previous)->first() : null;

                if ($before instanceof DiningTable) {
                    [$a, $b] = $before->id < $table->id ? [$before->id, $table->id] : [$table->id, $before->id];
                    TableAdjacency::query()->firstOrCreate(['table_id' => $a, 'adjacent_table_id' => $b], ['organization_id' => $org]);
                }

                break;
            case 'shift':
                TableShift::create([
                    'organization_id' => $org, 'location_id' => $locationId, 'weekday' => PresetArr::int($p, 'weekday'), 'name' => PresetArr::str($p, 'name'),
                    'starts_at' => PresetArr::str($p, 'starts').':00', 'last_seating_at' => PresetArr::str($p, 'last').':00', 'ends_at' => PresetArr::str($p, 'ends').':00',
                    'active' => true, 'preset_key' => $key.':'.$item->code,
                ]);
                break;
            case 'dwell':
                foreach (is_array($p['rules'] ?? null) ? $p['rules'] : [] as $rule) {
                    $rule = is_array($rule) ? array_values($rule) : [];
                    TableDwellRule::create(['organization_id' => $org, 'location_id' => $locationId, 'party_min' => is_numeric($rule[0] ?? null) ? (int) $rule[0] : 1, 'party_max' => is_numeric($rule[1] ?? null) ? (int) $rule[1] : 1, 'duration_min' => is_numeric($rule[2] ?? null) ? (int) $rule[2] : 90]);
                }

                break;
        }
    }

    /**
     * @param  array<string, string>  $serviceIds  kesirani ID-ovi usluga po kodu
     */
    private function create(string $org, string $key, PresetPlanItem $item, array &$serviceIds, ?string $userId): void
    {
        $p = $item->payload;
        $presetKey = $key.':'.$item->code;

        switch ($item->section) {
            case PresetSection::Services:
                $service = Service::create([...PresetArr::map($p, 'service'), 'organization_id' => $org, 'preset_key' => $presetKey]);
                $serviceIds[$item->code] = $service->id;
                PriceItem::create([...PresetArr::map($p, 'price'), 'organization_id' => $org, 'service_id' => $service->id, 'active' => true]);

                foreach (array_values(is_array($p['phases'] ?? null) ? $p['phases'] : []) as $position => $phase) {
                    $row = is_array($phase) ? array_values($phase) : [];
                    ServicePhase::create(['organization_id' => $org, 'service_id' => $service->id, 'position' => $position, 'kind' => is_string($row[0] ?? null) ? $row[0] : 'active', 'duration_min' => is_int($row[1] ?? null) ? $row[1] : 1]);
                }

                break;
            case PresetSection::Resources:
                Resource::create([...PresetArr::map($p, 'resource'), 'organization_id' => $org, 'preset_key' => $presetKey]);
                break;
            case PresetSection::Rules:
                if (isset($p['location'])) {
                    Location::query()->whereKey(PresetArr::str($p, 'location_id'))->update(PresetArr::map($p, 'location'));
                } else {
                    foreach (PresetArr::map($p, 'hours') as $weekday => $range) {
                        $range = is_array($range) ? array_values($range) : [];
                        LocationOpeningHour::create([
                            'organization_id' => $org,
                            'location_id' => PresetArr::str($p, 'location_id'),
                            'weekday' => (int) $weekday,
                            'opens_at' => (is_string($range[0] ?? null) ? $range[0] : '00:00').':00',
                            'closes_at' => (is_string($range[1] ?? null) ? $range[1] : '00:00').':00',
                            'effective_range' => new DateRange(null, null),
                        ]);
                    }
                }
                break;
            case PresetSection::Messages:
                MessageTemplate::create([...PresetArr::map($p, 'message'), 'organization_id' => $org, 'preset_key' => $presetKey, 'created_by_user_id' => $userId]);
                break;
            case PresetSection::Tags:
                ClientTag::create([...PresetArr::map($p, 'tag'), 'organization_id' => $org, 'preset_key' => $presetKey]);
                break;
            case PresetSection::Packages:
                $serviceCode = PresetArr::str($p, 'service_code');
                $serviceId = $serviceIds[$serviceCode] ?? Service::query()->where('preset_key', $key.':'.$serviceCode)->value('id');
                ServicePackage::create([...PresetArr::map($p, 'package'), 'organization_id' => $org, 'service_id' => $serviceId, 'preset_key' => $presetKey]);
                break;
            case PresetSection::Vouchers:
                VoucherTemplate::create([...PresetArr::map($p, 'voucher'), 'organization_id' => $org, 'preset_key' => $presetKey]);
                break;
            case PresetSection::Forms:
                PresetForm::create([...PresetArr::map($p, 'form'), 'organization_id' => $org, 'preset_key' => $key]);
                break;
            case PresetSection::Tables:
                $this->createTables($org, $key, $item);
                break;
        }
    }
}
