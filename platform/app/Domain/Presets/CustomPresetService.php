<?php

declare(strict_types=1);

namespace App\Domain\Presets;

use App\Domain\Billing\Plans\EntitlementService;
use App\Models\ClientTag;
use App\Models\CustomPreset;
use App\Models\Location;
use App\Models\LocationOpeningHour;
use App\Models\MessageTemplate;
use App\Models\Organization;
use App\Models\PriceItem;
use App\Models\Resource;
use App\Models\Service;
use App\Models\ServicePackage;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Str;

/**
 * Vlastiti presetovi biznisa: cuvanje trenutne konfiguracije kao preseta, duplikacija ugradjenog
 * preseta u prilagodjen, izvoz i uvoz JSON-a. Sve prolazi isti PresetValidator kao ugradjeni
 * presetovi, a zapisi su tenant-scoped (RLS na `custom_presets`).
 */
final class CustomPresetService
{
    public const string FORMAT = 'termini-preset';

    public const int SCHEMA = 1;

    /** Gornja granica uvezenog JSON-a (bajtova). */
    private const int MAX_JSON_BYTES = 200_000;

    public function __construct(
        private readonly PresetRegistry $registry,
        private readonly PresetValidator $validator,
        private readonly TenantContext $tenant,
        private readonly AuditLogger $audit,
        private readonly EntitlementService $entitlements,
    ) {}

    /**
     * Pravi preset iz trenutne konfiguracije biznisa (usluge sa cijenama i depozitom, resursi, poruke,
     * oznake, paketi, radno vrijeme i pravila primarne lokacije).
     *
     * @throws PresetException
     */
    public function captureFromOrganization(string $name, ?string $userId, string $locale): CustomPreset
    {
        $org = $this->org();
        $currencyValue = Organization::query()->whereKey($org)->value('default_currency');
        $currency = is_string($currencyValue) ? $currencyValue : 'BAM';
        $groupName = PresetLang::t('ui.custom_group', [], $locale);
        $location = Location::query()->where('active', true)->orderBy('name')->first();

        $usedServiceCodes = [];
        $codeById = [];
        $services = [];

        foreach (Service::query()->orderBy('name')->limit(80)->get() as $service) {
            $code = $this->code($service->name, 's', $usedServiceCodes);
            $codeById[$service->id] = $code;
            $priceItem = PriceItem::query()->where('service_id', $service->id)->where('active', true)->orderBy('created_at')->first();
            $price = ['estimate'];

            if ($priceItem instanceof PriceItem) {
                $min = $priceItem->amount_min !== null ? (float) $priceItem->amount_min : 0.0;
                $price = match ($priceItem->price_type->value) {
                    'fixed' => ['fixed', $min],
                    'range' => ['range', $min, (float) $priceItem->amount_max],
                    default => ['estimate'],
                };
            }

            $deposit = $service->deposit_type->value === 'none' ? null : [$service->deposit_type->value, (float) $service->deposit_value];
            $services[] = [
                'code' => $code,
                'group' => 'main',
                'name' => mb_substr($service->name, 0, 80),
                'duration' => max(5, min(600, $service->duration_min)),
                'buffer_before' => max(0, min(120, $service->buffer_before_min)),
                'buffer_after' => max(0, min(120, $service->buffer_after_min)),
                'price' => $price,
                'deposit' => $deposit,
                'booking_mode' => $service->booking_mode->value,
                'aftercare' => $service->aftercare_instructions,
                'requires' => [],
            ];
        }

        $usedResourceCodes = [];
        $resources = [];

        foreach (Resource::query()->where('active', true)->orderBy('name')->limit(40)->get() as $resource) {
            $resources[] = [
                'code' => $this->code($resource->name, 'r', $usedResourceCodes),
                'type' => $resource->resource_type->value,
                'count' => 1,
                'name' => mb_substr($resource->name, 0, 60),
                'capabilities' => array_values(array_filter($resource->capabilities, static fn (string $c): bool => preg_match('/^[a-z][a-z0-9_]{1,39}$/', $c) === 1)),
                'groups' => [],
                'requires' => [],
            ];
        }

        $usedMessageCodes = [];
        $messages = [];

        foreach (MessageTemplate::query()->orderBy('name')->limit(30)->get() as $template) {
            $messages[] = ['code' => $this->code($template->name, 'm', $usedMessageCodes), 'name' => $template->name, 'body' => $template->body];
        }

        $usedTagCodes = [];
        $tags = [];

        foreach (ClientTag::query()->orderBy('name')->limit(30)->get() as $tag) {
            $tags[] = ['code' => $this->code($tag->name, 't', $usedTagCodes), 'name' => $tag->name, 'color' => $tag->color];
        }

        $usedPackageCodes = [];
        $packages = [];

        foreach (ServicePackage::query()->where('active', true)->orderBy('name')->limit(20)->get() as $package) {
            if ($package->service_id !== null && isset($codeById[$package->service_id])) {
                $packages[] = [
                    'code' => $this->code($package->name, 'p', $usedPackageCodes),
                    'service' => $codeById[$package->service_id],
                    'name' => $package->name,
                    'sessions' => $package->sessions,
                    'price' => (float) $package->price,
                    'validity_days' => $package->validity_days ?? 365,
                ];
            }
        }

        $hours = [];

        if ($location instanceof Location) {
            foreach (LocationOpeningHour::query()->where('location_id', $location->id)->orderBy('opens_at')->get() as $row) {
                if ($row->opens_at !== null && $row->closes_at !== null && ! isset($hours[$row->weekday])) {
                    $hours[$row->weekday] = [substr($row->opens_at, 0, 5), substr($row->closes_at, 0, 5)];
                }
            }
        }

        $definition = [
            'literal' => true,
            'derived_from' => null,
            'version' => 1,
            'currency' => $currency,
            'description' => '',
            'recommended_plan' => $this->entitlements->plan($org)->code,
            'terminology' => ['client' => (new PresetHistory)->terminology()['client'], 'resource_label' => PresetLang::t('ui.custom_resource_label', [], $locale)],
            'requires' => [],
            'deposit_required_groups' => [],
            'groups' => [['code' => 'main', 'name' => $groupName]],
            'services' => $services,
            'resources' => $resources,
            'opening_hours' => $hours,
            'booking_rules' => [
                'min_notice_minutes' => $location instanceof Location ? $location->booking_min_notice_minutes : 30,
                'max_advance_days' => $location instanceof Location ? $location->booking_max_advance_days : 60,
                'max_bookings_per_day' => $location instanceof Location ? $location->max_bookings_per_day : null,
                'patient_self_cancel' => $location instanceof Location ? $location->patient_self_cancel : true,
                'patient_cancel_notice_hours' => $location instanceof Location ? $location->patient_cancel_notice_hours : 24,
                'patient_self_reschedule' => $location instanceof Location ? $location->patient_self_reschedule : true,
            ],
            'packages' => $packages,
            'vouchers' => [],
            'messages' => $messages,
            'tags' => $tags,
            'forms' => [],
            'checklist' => [],
        ];

        return $this->store($name, $definition, $userId, 'presets.custom_saved');
    }

    /**
     * Kopija ugradjenog (ili vlastitog) preseta kao vlastiti preset koji biznis moze mijenjati.
     *
     * @throws PresetException
     */
    public function duplicate(string $sourceKey, string $name, ?string $userId, string $locale): CustomPreset
    {
        $resolved = $this->registry->resolved($sourceKey, $locale);

        if ($resolved === null) {
            throw PresetException::because(PresetException::UNKNOWN);
        }

        $derived = isset($this->registry->builtin()[$sourceKey]) ? $sourceKey : (is_string($resolved['derived_from'] ?? null) ? $resolved['derived_from'] : null);

        return $this->store($name, [...$resolved, 'literal' => true, 'derived_from' => $derived], $userId, 'presets.custom_duplicated');
    }

    /**
     * @throws PresetException
     */
    public function export(string $key, string $locale): string
    {
        $resolved = $this->registry->resolved($key, $locale, false);

        if ($resolved === null) {
            throw PresetException::because(PresetException::UNKNOWN);
        }

        unset($resolved['literal']);

        return (string) json_encode(['format' => self::FORMAT, 'schema' => self::SCHEMA, 'preset' => $resolved], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @throws PresetException
     */
    public function import(string $json, ?string $name, ?string $userId): CustomPreset
    {
        if ($json === '' || strlen($json) > self::MAX_JSON_BYTES) {
            throw PresetException::because(PresetException::INVALID, ['json: prazan ili prevelik']);
        }

        $data = json_decode($json, true);

        if (! is_array($data) || ($data['format'] ?? null) !== self::FORMAT || ($data['schema'] ?? null) !== self::SCHEMA || ! is_array($data['preset'] ?? null)) {
            throw PresetException::because(PresetException::INVALID, ['json: nije preset u podrzanom formatu']);
        }

        /** @var array<string, mixed> $preset */
        $preset = $data['preset'];
        $derived = is_string($preset['derived_from'] ?? null) ? $preset['derived_from'] : (is_string($preset['key'] ?? null) ? $preset['key'] : null);
        $derived = $derived !== null && isset($this->registry->builtin()[$derived]) ? $derived : null;

        return $this->store($name ?? (is_string($preset['name'] ?? null) ? $preset['name'] : ''), [...$preset, 'literal' => true, 'derived_from' => $derived], $userId, 'presets.custom_imported');
    }

    public function delete(string $key): void
    {
        $custom = CustomPreset::query()->where('preset_key', $key)->first();

        if ($custom instanceof CustomPreset) {
            $custom->delete();
            $this->record('presets.custom_deleted', $key);
        }
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function store(string $name, array $definition, ?string $userId, string $action): CustomPreset
    {
        $org = $this->org();
        $name = trim($name);
        $key = $this->uniqueKey($name);
        $definition = [...$definition, 'key' => $key, 'name' => $name];

        $errors = $this->validator->validate($definition);

        if ($errors !== []) {
            throw PresetException::because(PresetException::INVALID, $errors);
        }

        $custom = CustomPreset::create([
            'organization_id' => $org,
            'preset_key' => $key,
            'name' => $name,
            'definition' => $definition,
            'created_by_user_id' => $userId,
        ]);

        $this->record($action, $key, $userId);

        return $custom;
    }

    private function record(string $action, string $key, ?string $userId = null): void
    {
        $this->audit->record(new AuditEvent(
            action: $action,
            resourceType: 'custom_presets',
            resourceId: null,
            patientIdentityId: null,
            purpose: 'administration',
            consentGrantId: null,
            result: 'success',
            context: ['preset' => $key],
            actorUserId: $userId,
            actingOrganizationId: $this->tenant->id(),
        ));
    }

    private function uniqueKey(string $name): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '_', Str::lower(Str::ascii($name))), '_');
        $base = 'custom_'.($slug !== '' ? mb_substr($slug, 0, 22) : 'preset');
        $key = $base;
        $n = 2;

        while (CustomPreset::query()->where('preset_key', $key)->exists()) {
            $key = $base.'_'.$n++;
        }

        return $key;
    }

    /**
     * @param  list<string>  $used
     */
    private function code(string $name, string $prefix, array &$used): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '_', Str::lower(Str::ascii($name))), '_');
        $base = $prefix.'_'.($slug !== '' ? mb_substr($slug, 0, 30) : 'item');
        $code = $base;
        $n = 2;

        while (in_array($code, $used, true)) {
            $code = $base.'_'.$n++;
        }

        $used[] = $code;

        return $code;
    }

    private function org(): string
    {
        return $this->tenant->id() ?? throw PresetException::because(PresetException::TENANT);
    }
}
