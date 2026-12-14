<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Filament\Platform\Pages\FiscalOverview;
use App\Filament\Practice\Pages\FiscalSettings;
use App\Models\FiscalOutbox;
use App\Models\FiscalSetting;
use App\Models\Invoice;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Authorization\Role;
use App\Support\Fiscal\FiscalKind;
use App\Support\Fiscal\FiscalOperatingMode;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Feature\Billing\Support\FakeOfsDevice;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Konfiguracija fiskalizacije u panelu: maskiran kljuc, test veze bez izdavanja racuna,
 * stanje uredjaja i reda, platformski pregled.
 */
final class PracticeFiscalSettingsTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_owner_saves_settings_key_is_encrypted_and_never_rendered(): void
    {
        $practice = $this->makeBookablePractice();
        $practice['organization']->update(['subdivision_code' => 'BA-SRP']);
        $this->actAs($practice);

        Livewire::test(FiscalSettings::class)
            ->callAction('edit', [
                'mode' => 'required', 'transport' => 'local', 'base_url' => 'http://192.168.1.50:3566',
                'api_key' => FakeOfsDevice::KEY, 'device_serial' => '01-0001-X', 'receipt_layout' => 'Slip',
            ])
            ->assertHasNoActionErrors()
            ->assertSee('••••••••')
            ->assertDontSee(FakeOfsDevice::KEY);

        $setting = FiscalSetting::query()->sole();
        $this->assertSame(FiscalOperatingMode::Required, $setting->mode);
        $this->assertSame(FakeOfsDevice::KEY, $setting->api_key_enc);
        $this->assertStringNotContainsString(FakeOfsDevice::KEY, (string) DB::table('fiscal_settings')->value('api_key_enc'));

        // Prazan kljuc pri izmjeni = zadrzi postojeci.
        Livewire::test(FiscalSettings::class)
            ->callAction('edit', ['mode' => 'optional', 'transport' => 'local', 'base_url' => 'http://192.168.1.50:3566', 'api_key' => '', 'device_serial' => '01-0001-X', 'receipt_layout' => 'Slip']);
        $this->assertSame(FakeOfsDevice::KEY, FiscalSetting::query()->sole()->api_key_enc);
        $this->assertSame(FiscalOperatingMode::Optional, FiscalSetting::query()->sole()->mode);

        app(AuditLogger::class)->flush();
        $audit = (string) json_encode(DB::table('access_audit_logs')->where('action', 'fiscal.settings_updated')->get());
        $this->assertNotSame('[]', $audit);
        $this->assertStringNotContainsString(FakeOfsDevice::KEY, $audit);
        $this->assertStringNotContainsString('192.168', $audit);
    }

    public function test_invalid_settings_are_refused_non_rs_organization_cannot_enable_and_unsafe_url_is_refused(): void
    {
        $practice = $this->makeBookablePractice();
        $practice['organization']->update(['subdivision_code' => 'BA-BIH']);
        $this->actAs($practice);

        Livewire::test(FiscalSettings::class)
            ->callAction('edit', ['mode' => 'required', 'transport' => 'local', 'base_url' => 'http://192.168.1.50:3566', 'api_key' => 'k', 'receipt_layout' => 'Slip']);
        $this->assertSame(0, FiscalSetting::query()->count(), 'FBiH organizacija ne moze ukljuciti OFS.');

        $practice['organization']->update(['subdivision_code' => 'BA-SRP']);
        Livewire::test(FiscalSettings::class)
            ->callAction('edit', ['mode' => 'required', 'transport' => 'local', 'base_url' => 'http://169.254.169.254/x', 'api_key' => 'k', 'receipt_layout' => 'Slip']);
        $this->assertSame(0, FiscalSetting::query()->count());

        Livewire::test(FiscalSettings::class)
            ->callAction('edit', ['mode' => 'required', 'transport' => 'cloud', 'base_url' => 'https://cloud.test', 'api_key' => 'k', 'receipt_layout' => 'Slip']);
        $this->assertSame(0, FiscalSetting::query()->count(), 'cloud trazi serijski broj');
    }

    public function test_connection_test_calls_only_attention_and_status_and_shows_device_state(): void
    {
        $practice = $this->makeBookablePractice();
        $practice['organization']->update(['subdivision_code' => 'BA-SRP']);
        $this->actAs($practice);
        config(['fiscalization.jurisdictions.ba-srp.enabled' => true]);
        $device = new FakeOfsDevice;
        $device->install();

        FiscalSetting::create([
            'organization_id' => $practice['organization']->id, 'mode' => FiscalOperatingMode::Optional, 'base_url' => 'http://ofs.test:3566',
            'api_key_enc' => FakeOfsDevice::KEY, 'default_tax_label' => 'F',
        ]);
        FiscalOutbox::create([
            'organization_id' => $practice['organization']->id,
            'invoice_id' => Invoice::create(['organization_id' => $practice['organization']->id, 'patient_identity_id' => $this->makePatient($practice['organization'], 'Pacijent Test')->id, 'status' => 'issued', 'total_amount' => '1.00', 'currency' => 'BAM'])->id,
            'kind' => FiscalKind::Sale, 'idempotency_key' => 'k:1', 'request_id' => str_replace('-', '', (string) Str::uuid()), 'status' => 'pending', 'payload' => [],
        ]);

        Livewire::test(FiscalSettings::class)
            ->callAction('test')
            ->assertSee('Ђ')
            ->assertSee(__('practice.fiscal.device_ready'));

        $this->assertSame(['GET /api/attention', 'GET /api/status'], $device->paths, 'nijedan racun nije izdat, PIN se ne unosi');
        $this->assertCount(0, $device->posts);
        $this->assertSame(['Ђ', 'F'], array_reverse(array_keys(FiscalSetting::query()->sole()->device_state['tax_labels'] ?? [])));

        Livewire::test(FiscalSettings::class)->assertSeeHtml('data-fiscal-queue');
    }

    public function test_connection_test_is_blocked_while_the_platform_switch_is_off(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        Http::preventStrayRequests();
        config(['fiscalization.jurisdictions.ba-srp.enabled' => false]);
        FiscalSetting::create(['organization_id' => $practice['organization']->id, 'mode' => FiscalOperatingMode::Off, 'base_url' => 'http://ofs.test', 'api_key_enc' => 'k']);

        Livewire::test(FiscalSettings::class)->callAction('test')->assertSee(__('practice.fiscal.platform_off'));
        Http::assertNothingSent();
    }

    public function test_only_owner_can_open_the_page(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $this->assertTrue(FiscalSettings::canAccess());

        $finance = $this->makeMember($practice['organization'], Role::Finance);
        $this->actingAs($finance, 'web');
        $this->assertFalse(FiscalSettings::canAccess());
    }

    public function test_platform_admin_overview_lists_active_practices_without_secrets(): void
    {
        $practice = $this->makeBookablePractice();
        FiscalSetting::create([
            'organization_id' => $practice['organization']->id, 'mode' => FiscalOperatingMode::Required, 'base_url' => 'http://secret-host.test',
            'api_key_enc' => FakeOfsDevice::KEY, 'device_state' => ['ready' => false, 'problem' => 'pin_required', 'checked_at' => now()->toIso8601String()],
        ]);
        $admin = User::query()->create(['email' => 'fa-'.Str::random(6).'@example.test', 'is_platform_admin' => true]);
        Filament::setCurrentPanel(Filament::getPanel('platform'));
        $this->actingAs($admin, 'web');

        $this->assertTrue(FiscalOverview::canAccess());
        Livewire::test(FiscalOverview::class)
            ->assertSee($practice['organization']->public_name)
            ->assertSee(__('practice.fiscal.reason.pin_required'))
            ->assertDontSee(FakeOfsDevice::KEY)
            ->assertDontSee('secret-host.test');
    }
}
