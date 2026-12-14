<?php

declare(strict_types=1);

namespace App\Domain\Billing\Fiscalization\Ofs;

use App\Domain\Billing\Exceptions\UnsupportedFiscalJurisdictionException;
use App\Domain\Billing\Fiscalization\FiscalJurisdictionResolver;
use App\Enums\FiscalJurisdiction;
use App\Models\FiscalOutbox;
use App\Models\FiscalSetting;
use App\Models\Organization;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Fiscal\Dto\DeviceStatus;
use App\Support\Fiscal\Exceptions\FiscalConfigurationException;
use App\Support\Fiscal\FiscalAdapters;
use App\Support\Fiscal\FiscalOperatingMode;
use App\Support\Fiscal\FiscalTransport;
use App\Support\Fiscal\FiscalUrl;

/**
 * Postavke fiskalizacije organizacije (cuvanje sa validacijom) i test veze. Test veze zove samo
 * /api/attention i /api/status: nikad ne izdaje racun i nikad ne unosi PIN.
 */
final class FiscalSettingsService
{
    public function __construct(
        private readonly FiscalAdapters $adapters,
        private readonly FiscalProfileFactory $profiles,
        private readonly FiscalJurisdictionResolver $resolver,
        private readonly AuditLogger $audit,
    ) {}

    public function current(string $organizationId): ?FiscalSetting
    {
        $setting = FiscalSetting::withoutTenantScope()->where('organization_id', $organizationId)->first();

        return $setting instanceof FiscalSetting ? $setting : null;
    }

    /**
     * @param  array<string, mixed>  $data  mode, transport, base_url, api_key (prazno = ne mijenjaj), device_serial, cashier, default_tax_label, receipt_layout, training_mode
     *
     * @throws FiscalConfigurationException
     */
    public function save(string $organizationId, array $data, ?User $actor): FiscalSetting
    {
        $setting = $this->current($organizationId) ?? new FiscalSetting(['organization_id' => $organizationId]);

        $mode = FiscalOperatingMode::tryFrom($this->str($data, 'mode') ?? 'off') ?? throw FiscalConfigurationException::invalid('mode');
        $transport = FiscalTransport::tryFrom($this->str($data, 'transport') ?? 'local') ?? throw FiscalConfigurationException::invalid('transport');
        $layout = $this->str($data, 'receipt_layout') ?? 'Slip';
        $format = $this->str($data, 'image_format') ?? ($layout === 'Invoice' ? 'Pdf' : 'Png');

        if (! in_array($layout, ['Slip', 'Invoice'], true)) {
            throw FiscalConfigurationException::invalid('receipt_layout');
        }

        if (! in_array($format, $layout === 'Slip' ? ['Png', 'Pdf', 'Html'] : ['Pdf', 'Html'], true)) {
            throw FiscalConfigurationException::invalid('image_format');
        }

        $url = $this->str($data, 'base_url');
        $url = $url === null ? null : FiscalUrl::normalize($url);

        $newKey = $this->str($data, 'api_key');
        $serial = $this->str($data, 'device_serial');
        $training = (bool) ($data['training_mode'] ?? false);
        $label = $this->str($data, 'default_tax_label');

        if ($training && ! FiscalRouting::trainingAllowed()) {
            throw FiscalConfigurationException::invalid('training_mode');
        }

        if ($mode->isActive()) {
            $this->assertOrganizationIsInRs($organizationId);

            $hasKey = $newKey !== null || $setting->hasApiKey();
            $cloudUrl = config('fiscalization.jurisdictions.ba-srp.cloud_base_url');
            $hasUrl = $url !== null || ($transport === FiscalTransport::Cloud && is_string($cloudUrl) && trim($cloudUrl) !== '');

            if (! $hasUrl) {
                throw FiscalConfigurationException::missing('base_url');
            }

            if (! $hasKey) {
                throw FiscalConfigurationException::missing('api_key');
            }

            if ($transport === FiscalTransport::Cloud && $serial === null) {
                throw FiscalConfigurationException::missing('device_serial');
            }
        }

        $labels = $setting->device_state['tax_labels'] ?? null;
        if ($label !== null && is_array($labels) && $labels !== [] && ! array_key_exists($label, $labels)) {
            throw FiscalConfigurationException::invalid('default_tax_label');
        }

        $cashier = $this->str($data, 'cashier');
        $attributes = [
            'jurisdiction' => FiscalJurisdiction::BosniaSrpska->value,
            'mode' => $mode,
            'transport' => $transport,
            'base_url' => $url,
            'device_serial' => $serial,
            'cashier' => $cashier === null ? null : mb_substr($cashier, 0, 50),
            'default_tax_label' => $label,
            'receipt_layout' => $layout,
            'image_format' => $format,
            'training_mode' => $training,
        ];

        if ($newKey !== null) {
            $attributes['api_key_enc'] = $newKey;
        }

        $setting->forceFill($attributes)->save();

        $this->audit->record(new AuditEvent(
            action: 'fiscal.settings_updated',
            resourceType: 'fiscal_settings',
            resourceId: $setting->id,
            patientIdentityId: null,
            purpose: 'administration',
            consentGrantId: null,
            result: 'success',
            // Bez URL-a i bez kljuca: samo sta se promijenilo.
            context: ['mode' => $mode->value, 'transport' => $transport->value, 'training_mode' => $training, 'api_key_changed' => $newKey !== null],
            actorUserId: $actor?->id,
            actingOrganizationId: $organizationId,
        ));
        $this->audit->flush();

        return $setting;
    }

    /**
     * Preflight bez izdavanja racuna. Poziva se samo kad je platformski prekidac ukljucen.
     */
    public function testConnection(string $organizationId, ?User $actor): DeviceStatus
    {
        $setting = $this->current($organizationId) ?? throw FiscalConfigurationException::missing('settings');

        if (! FiscalRouting::globallyEnabled()) {
            throw FiscalConfigurationException::invalid('platform_disabled');
        }

        $status = $this->adapters->for($setting->jurisdiction)->attention($this->profiles->make($setting));

        $setting->forceFill(['device_state' => $status->toSnapshot()])->save();

        $this->audit->record(new AuditEvent(
            action: 'fiscal.connection_tested',
            resourceType: 'fiscal_settings',
            resourceId: $setting->id,
            patientIdentityId: null,
            purpose: 'administration',
            consentGrantId: null,
            result: $status->isReady() ? 'success' : 'failure',
            context: ['problem' => $status->problem],
            actorUserId: $actor?->id,
            actingOrganizationId: $organizationId,
        ));
        $this->audit->flush();

        return $status;
    }

    /**
     * @return array{pending: int, failed: int, needs_reconcile: int}
     */
    public function queueSummary(string $organizationId): array
    {
        $counts = FiscalOutbox::withoutTenantScope()
            ->where('organization_id', $organizationId)
            ->whereIn('status', [FiscalOutbox::PENDING, FiscalOutbox::FAILED, FiscalOutbox::NEEDS_RECONCILE])
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'pending' => (int) ($counts[FiscalOutbox::PENDING] ?? 0),
            'failed' => (int) ($counts[FiscalOutbox::FAILED] ?? 0),
            'needs_reconcile' => (int) ($counts[FiscalOutbox::NEEDS_RECONCILE] ?? 0),
        ];
    }

    private function assertOrganizationIsInRs(string $organizationId): void
    {
        $organization = Organization::query()->whereKey($organizationId)->first();

        try {
            $jurisdiction = $organization instanceof Organization ? $this->resolver->resolve($organization) : null;
        } catch (UnsupportedFiscalJurisdictionException) {
            $jurisdiction = null;
        }

        if ($jurisdiction !== FiscalJurisdiction::BosniaSrpska) {
            throw FiscalConfigurationException::invalid('jurisdiction');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function str(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
