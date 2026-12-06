<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\LicenseStatus;
use App\Models\Provider;
use App\Models\ProviderLicense;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * tasks.md T107 — platform-panel licenca verifikacija
 * (App\Filament\Platform\Resources\ProviderLicenses\ProviderLicenseResource). Isti obrazac kao
 * Tests\Feature\Filament\PlatformOrganizationResourceTest: pravi HTTP zahtjev, ne Livewire::test()
 * zaobilazak, jer User::canAccessPanel() vec radi.
 */
final class PlatformProviderLicenseResourceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_platform_admin_can_access_provider_licenses_list(): void
    {
        $admin = $this->makePlatformAdmin();

        $response = $this->actingAs($admin)->get('/platform/provider-licenses');

        $response->assertOk();
    }

    public function test_non_platform_admin_is_forbidden(): void
    {
        $staff = User::create([
            'email' => 'staff-'.Str::random(8).'@example.test',
            'password_hash' => Hash::make('lozinka'),
            'locale' => 'bs',
            'is_platform_admin' => false,
        ]);

        $response = $this->actingAs($staff)->get('/platform/provider-licenses');

        $response->assertForbidden();
    }

    /**
     * ProviderLicense::observe(ChangeAuditObserver::class) je dodan u ovoj sesiji specifično da
     * ispuni T107 acceptance "svaka izmjena licence i verifikacije se audituje" — ovaj test dokazuje
     * da to stvarno upisuje red, ne samo da je registrovano.
     */
    public function test_updating_a_license_directly_writes_an_audit_log_row(): void
    {
        $admin = $this->makePlatformAdmin();
        $license = $this->makePendingLicense();

        $this->actingAs($admin);

        $license->update([
            'status' => LicenseStatus::Verified,
            'verified_by' => $admin->id,
            'verified_at' => now(),
        ]);

        app(AuditLogger::class)->flush();

        $this->assertDatabaseHas('access_audit_logs', [
            'action' => 'providerlicense.updated',
            'resource_type' => 'provider_licenses',
            'resource_id' => $license->id,
        ]);
    }

    private function makePlatformAdmin(): User
    {
        return User::create([
            'email' => 'admin-'.Str::random(8).'@example.test',
            'password_hash' => Hash::make('lozinka'),
            'locale' => 'bs',
            'is_platform_admin' => true,
        ]);
    }

    private function makePendingLicense(): ProviderLicense
    {
        $provider = Provider::create([
            'display_name' => 'Dr. '.Str::random(6),
        ]);

        return ProviderLicense::create([
            'provider_id' => $provider->id,
            'license_type' => 'dental_practice',
            'license_number_enc' => 'enc-'.Str::random(8),
            'license_number_hash' => hash('sha256', Str::random(8)),
            'country_code' => 'BA',
            'regulator_name' => 'Komora doktora stomatologije',
            'status' => LicenseStatus::Pending,
        ]);
    }
}
