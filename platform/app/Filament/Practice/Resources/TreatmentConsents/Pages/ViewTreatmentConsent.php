<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\TreatmentConsents\Pages;

use App\Domain\Clinical\Consent\TreatmentConsentService;
use App\Filament\Practice\Resources\TreatmentConsents\TreatmentConsentResource;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\TreatmentConsent;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Filament\Resources\Pages\ViewRecord;
use RuntimeException;

class ViewTreatmentConsent extends ViewRecord
{
    protected static string $resource = TreatmentConsentResource::class;

    protected string $view = 'filament.practice.pages.treatment-consent';

    /**
     * Sifrovane bytea kolone ne idu u Livewire stanje.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [];
    }

    public function getTitle(): string
    {
        return $this->consent()->title;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $consent = $this->consent();
        $link = $consent->status === 'pending' ? app(TreatmentConsentService::class)->signingLink($consent) : null;
        $qr = $link !== null ? (new QRCode(new QROptions(['outputBase64' => false, 'svgAddXmlHeader' => false])))->render($link) : null;

        return [
            'consent' => $consent,
            'patient' => PracticeOptions::patientLabel($consent->patientIdentity),
            'doctor' => $consent->provider->display_name ?? null,
            'link' => $link,
            'qr' => is_string($qr) ? $qr : null,
            'signature' => $consent->status === 'signed' ? TreatmentConsentService::signatureDataUrl($consent) : null,
            'signer' => $consent->status === 'signed' ? TreatmentConsentService::signerName($consent) : null,
        ];
    }

    private function consent(): TreatmentConsent
    {
        $record = $this->getRecord();

        if (! $record instanceof TreatmentConsent) {
            throw new RuntimeException('Ocekivana saglasnost.');
        }

        return $record->loadMissing(['patientIdentity', 'provider']);
    }
}
