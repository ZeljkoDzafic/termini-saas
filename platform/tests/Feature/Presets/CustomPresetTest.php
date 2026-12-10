<?php

declare(strict_types=1);

namespace Tests\Feature\Presets;

use App\Domain\Billing\SubscriptionService;
use App\Domain\Presets\CustomPresetService;
use App\Domain\Presets\PresetApplier;
use App\Domain\Presets\PresetArr;
use App\Domain\Presets\PresetException;
use App\Domain\Presets\PresetRegistry;
use App\Domain\Presets\PresetSelection;
use App\Models\Organization;
use App\Models\Service;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * Spec 005: vlastiti presetovi (sacuvani iz konfiguracije, duplikat, JSON izvoz/uvoz) i njihova izolacija.
 */
final class CustomPresetTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    private function business(): Organization
    {
        $organization = $this->makeOrganization();
        app(SubscriptionService::class)->startTrial($organization, 'pro');
        $this->makeLocation($organization, ['name' => 'Glavna']);

        return $organization;
    }

    public function test_capture_current_configuration_and_apply_it_to_another_business(): void
    {
        $source = $this->business();
        $target = $this->business();
        $applier = app(PresetApplier::class);
        $applier->apply($source->id, 'physio', PresetSelection::all('bs'));

        $custom = app(TenantContext::class)->runFor($source->id, fn () => app(CustomPresetService::class)->captureFromOrganization('Moja ordinacija', null, 'bs'));
        $this->assertSame('custom_moja_ordinacija', $custom->preset_key);
        $this->assertCount(9, PresetArr::rows($custom->definition['services'] ?? []));
        $this->assertCount(3, PresetArr::rows($custom->definition['packages'] ?? []));

        // Preset je vidljiv samo vlasniku; drugi biznis ga ne vidi ni ne moze primijeniti.
        app(TenantContext::class)->runFor($target->id, function () use ($custom): void {
            $this->assertNull(app(PresetRegistry::class)->resolved($custom->preset_key, 'bs'));
            $this->assertNotContains($custom->preset_key, array_column(app(PresetRegistry::class)->catalog('bs'), 'key'));
        });

        $this->expectException(PresetException::class);
        $applier->plan($target->id, $custom->preset_key, PresetSelection::all('bs'));
    }

    public function test_custom_preset_round_trips_through_json_and_applies_idempotently(): void
    {
        $source = $this->business();
        $target = $this->business();
        $service = app(CustomPresetService::class);

        $json = app(TenantContext::class)->runFor($source->id, function () use ($service): string {
            $copy = $service->duplicate('nails', 'Moji nokti', null, 'bs');

            return $service->export($copy->preset_key, 'bs');
        });

        $imported = app(TenantContext::class)->runFor($target->id, fn () => $service->import($json, null, null));
        $this->assertStringStartsWith('custom_', $imported->preset_key);

        $applier = app(PresetApplier::class);
        $applier->apply($target->id, $imported->preset_key, PresetSelection::all('bs'));
        $second = $applier->apply($target->id, $imported->preset_key, PresetSelection::all('bs'));

        $this->assertSame(0, $second->counts()['create']);
        app(TenantContext::class)->runFor($target->id, function () use ($imported): void {
            $this->assertSame(9, Service::query()->where('preset_key', 'like', $imported->preset_key.':%')->count());
        });
    }

    public function test_import_rejects_invalid_and_health_containing_presets(): void
    {
        $org = $this->business();
        $service = app(CustomPresetService::class);

        app(TenantContext::class)->runFor($org->id, function () use ($service): void {
            foreach (['', 'nije json', '{"format":"x"}'] as $bad) {
                try {
                    $service->import($bad, 'X', null);
                    $this->fail('Ocekivan izuzetak za: '.$bad);
                } catch (PresetException $e) {
                    $this->assertSame(PresetException::INVALID, $e->reason);
                }
            }

            $data = json_decode($service->export('general', 'bs'), true);
            $preset = PresetArr::map(is_array($data) ? $data : [], 'preset');
            $services = PresetArr::rows($preset['services'] ?? []);
            $services[0]['duration'] = 3;
            $preset['services'] = $services;
            $preset['forms'] = ['intake' => ['title' => 'Prvi dolazak', 'fields' => [
                ['code' => 'diagnosis', 'label' => 'Dijagnoza', 'type' => 'text', 'required' => false, 'health' => true, 'scope' => null, 'options' => [], 'requires' => []],
            ]]];

            try {
                $service->import((string) json_encode(['format' => 'termini-preset', 'schema' => 1, 'preset' => $preset]), 'Lose', null);
                $this->fail('Ocekivan izuzetak.');
            } catch (PresetException $e) {
                $this->assertStringContainsString('services.0.duration', implode(' ', $e->errors));
                $this->assertStringContainsString('zdravstvena pitanja nisu dozvoljena', implode(' ', $e->errors));
            }
        });
    }

    public function test_duplicate_of_health_enabled_preset_keeps_optional_consent_based_questionnaire(): void
    {
        $org = $this->business();

        $copy = app(TenantContext::class)->runFor($org->id, fn () => app(CustomPresetService::class)->duplicate('physio', 'Moja fizio', null, 'bs'));

        $this->assertSame('physio', $copy->definition['derived_from']);
        $this->assertSame('patient', PresetArr::map($copy->definition, 'terminology')['client'] ?? null);
    }

    public function test_delete_removes_only_own_preset(): void
    {
        $a = $this->business();
        $b = $this->business();
        $service = app(CustomPresetService::class);

        $keyA = app(TenantContext::class)->runFor($a->id, fn () => $service->duplicate('general', 'Isti naziv', null, 'bs')->preset_key);
        $keyB = app(TenantContext::class)->runFor($b->id, fn () => $service->duplicate('general', 'Isti naziv', null, 'bs')->preset_key);
        $this->assertSame($keyA, $keyB);

        app(TenantContext::class)->runFor($b->id, fn () => $service->delete($keyB));

        app(TenantContext::class)->runFor($a->id, fn () => $this->assertNotNull(app(PresetRegistry::class)->resolved($keyA, 'bs')));
        app(TenantContext::class)->runFor($b->id, fn () => $this->assertNull(app(PresetRegistry::class)->resolved($keyB, 'bs')));
    }
}
