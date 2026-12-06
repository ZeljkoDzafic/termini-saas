<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Domain\Identity\CredentialVisibility;
use App\Enums\CredentialType;
use App\Enums\VerificationStatus;
use App\Models\Provider;
use App\Models\ProviderCredential;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * tasks.md T108 acceptance, testirano DIREKTNO na domenskom pravilu (ne kroz UI): "certifikat/
 * članstvo se prikazuje javno samo kad je `public = true` i verifikovan" — puna matrica sve
 * cetiri kombinacije (public x verifikovan), plus `rejected` koji NIKAD nije javan ma sta
 * `public` kaze (App\Domain\Identity\CredentialVisibility).
 */
final class ProviderCredentialVisibilityTest extends TestCase
{
    use DatabaseTransactions;

    public function test_only_public_and_verified_credentials_are_publicly_visible(): void
    {
        $provider = Provider::create(['display_name' => 'Dr. Matrica']);

        $publicVerified = $this->createCredential($provider, public: true, status: VerificationStatus::Verified, title: 'Javno + verifikovano');
        $publicPending = $this->createCredential($provider, public: true, status: VerificationStatus::Pending, title: 'Javno + na cekanju');
        $publicRejected = $this->createCredential($provider, public: true, status: VerificationStatus::Rejected, title: 'Javno + odbijeno');
        $privateVerified = $this->createCredential($provider, public: false, status: VerificationStatus::Verified, title: 'Privatno + verifikovano');
        $privatePending = $this->createCredential($provider, public: false, status: VerificationStatus::Pending, title: 'Privatno + na cekanju');

        $visibility = new CredentialVisibility;

        $visible = $visibility->publiclyVisibleFor($provider);

        $this->assertCount(1, $visible);
        $this->assertSame($publicVerified->id, $visible->first()?->id);

        $this->assertTrue($visibility->isPubliclyVisible($publicVerified));
        $this->assertFalse($visibility->isPubliclyVisible($publicPending), 'public = true bez verifikacije NE smije biti javno (T108).');
        $this->assertFalse($visibility->isPubliclyVisible($publicRejected), 'Odbijen credential NIKAD nije javan, ma sta public kaze.');
        $this->assertFalse($visibility->isPubliclyVisible($privateVerified), 'Verifikovan ali ne-javan credential ostaje privatan.');
        $this->assertFalse($visibility->isPubliclyVisible($privatePending));
    }

    public function test_publicly_visible_for_returns_empty_collection_when_provider_has_no_credentials(): void
    {
        $provider = Provider::create(['display_name' => 'Dr. Bez Credentiala']);

        $this->assertCount(0, (new CredentialVisibility)->publiclyVisibleFor($provider));
    }

    private function createCredential(
        Provider $provider,
        bool $public,
        VerificationStatus $status,
        string $title,
    ): ProviderCredential {
        return ProviderCredential::create([
            'provider_id' => $provider->id,
            'credential_type' => CredentialType::Certificate->value,
            'title' => $title,
            'issuer' => 'Testno udruzenje',
            'verification_status' => $status->value,
            'public' => $public,
        ]);
    }
}
