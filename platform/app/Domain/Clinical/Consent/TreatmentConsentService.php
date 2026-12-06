<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Consent;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Models\TreatmentConsent;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Informisana saglasnost potpisana prstom (spec 002 PX-17).
 *
 * Potpis: PNG sa canvasa (data URL), provjeren (format, velicina), sifrovan zajedno sa
 * otkucanim imenom. document_hash = SHA-256 nad naslovom, tekstom, pacijentom, imenom,
 * potpisom i vremenom: dokazuje da se potpisani dokument kasnije nije mijenjao (a baza ionako
 * odbija izmjenu potpisanog reda).
 */
final class TreatmentConsentService
{
    /** Ugradjeni sabloni (tekst se moze prilagoditi prije potpisa). */
    public const array TEMPLATES = ['general', 'anesthesia', 'extraction', 'implant'];

    private const int MAX_SIGNATURE_BYTES = 400_000;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly TenantContext $tenant,
        private readonly SetsPostgresTenantVariable $variable,
        private readonly UrlGenerator $urls,
    ) {}

    public function signingLink(TreatmentConsent $consent): string
    {
        return $this->urls->temporarySignedRoute('consent.sign', CarbonImmutable::now()->addDay(), [
            'organization' => $consent->organization_id,
            'consent' => $consent->id,
        ]);
    }

    public function sign(string $organizationId, string $consentId, string $signerName, string $signatureDataUrl): TreatmentConsent
    {
        $signerName = trim($signerName);

        if (mb_strlen($signerName) < 3) {
            throw new InvalidArgumentException('Ime potpisnika je obavezno.');
        }

        $png = self::decodePng($signatureDataUrl);

        return DB::transaction(function () use ($organizationId, $consentId, $signerName, $png): TreatmentConsent {
            $this->variable->set($organizationId);

            return $this->tenant->runFor($organizationId, function () use ($consentId, $signerName, $png): TreatmentConsent {
                $consent = TreatmentConsent::query()->whereKey($consentId)->lockForUpdate()->firstOrFail();

                if ($consent->status !== 'pending') {
                    throw new RuntimeException('Saglasnost je vec potpisana.');
                }

                $signedAt = CarbonImmutable::now();
                $hash = hash('sha256', implode("\n", [$consent->id, $consent->patient_identity_id, $consent->title, $consent->body, $signerName, base64_encode($png), $signedAt->toIso8601String()]));

                $consent->forceFill([
                    'status' => 'signed',
                    'signer_name_enc' => EncryptedBinary::encrypt($signerName),
                    'signature_enc' => EncryptedBinary::encrypt(base64_encode($png)),
                    'signed_at' => $signedAt,
                    'document_hash' => $hash,
                ])->save();

                $this->audit->record(new AuditEvent(
                    action: 'treatment_consent.signed',
                    resourceType: 'treatment_consents',
                    resourceId: $consent->id,
                    patientIdentityId: $consent->patient_identity_id,
                    purpose: 'treatment',
                    consentGrantId: null,
                    result: 'success',
                    context: ['template' => $consent->template_key, 'document_hash' => $hash],
                    actorUserId: null,
                    actingOrganizationId: $consent->organization_id,
                ));
                $this->audit->flush();

                return $consent;
            });
        });
    }

    /**
     * Potpis kao data URL za prikaz (samo potpisana saglasnost).
     */
    public static function signatureDataUrl(TreatmentConsent $consent): ?string
    {
        $base64 = EncryptedBinary::decrypt($consent->signature_enc);

        return $base64 !== null ? 'data:image/png;base64,'.$base64 : null;
    }

    public static function signerName(TreatmentConsent $consent): ?string
    {
        return EncryptedBinary::decrypt($consent->signer_name_enc);
    }

    /**
     * Prazan (providan ili jednobojan bijeli) canvas nije potpis (nalaz Codex review-a #10).
     * Trazi se dovoljno "tamnih" neprovidnih piksela; uzorkuje se svaki drugi piksel.
     */
    private static function hasInk(string $png): bool
    {
        $image = @imagecreatefromstring($png);

        if ($image === false) {
            return false;
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $ink = 0;

        for ($y = 0; $y < $height; $y += 2) {
            for ($x = 0; $x < $width; $x += 2) {
                $rgba = imagecolorat($image, $x, $y);
                $alpha = ($rgba >> 24) & 0x7F;
                $brightness = (($rgba >> 16) & 0xFF) + (($rgba >> 8) & 0xFF) + ($rgba & 0xFF);

                if ($alpha < 100 && $brightness < 600 && ++$ink >= 20) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function decodePng(string $dataUrl): string
    {
        if (! str_starts_with($dataUrl, 'data:image/png;base64,')) {
            throw new InvalidArgumentException('Potpis mora biti PNG.');
        }

        $binary = base64_decode(substr($dataUrl, strlen('data:image/png;base64,')), true);

        if ($binary === false || strlen($binary) < 200 || strlen($binary) > self::MAX_SIGNATURE_BYTES || ! str_starts_with($binary, "\x89PNG\r\n\x1a\n")) {
            throw new InvalidArgumentException('Potpis nije ispravan.');
        }

        if (! self::hasInk($binary)) {
            throw new InvalidArgumentException('Potpis je prazan.');
        }

        return $binary;
    }
}
