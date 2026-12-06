<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Domain\Billing\Exceptions\FiscalPayloadNotAllowedException;

/**
 * Sadrzaj koji se smije upisati u `invoices.fiscal_payload` (jsonb) i poslati fiskalnom
 * provajderu.
 *
 * Ustav §7 / AGENTS.md pravilo 7: faktura SMIJE imati stavke, ali fiskalni payload NE SMIJE
 * nositi dijagnozu, anamnezu, opis simptoma ni bilo koji drugi klinicki detalj. Fiskalni
 * provajder (i, kod Srbije, drzavni SUF) je treca strana bez pravne osnove za zdravstveni
 * podatak — dovoljni su iznos, valuta, vrijeme i identifikatori.
 *
 * Zato ovo NIJE obican array wrapper nego ALLOWLIST: nepoznat kljuc se ne "ociste tiho" (tiho
 * ispustanje bi sakrilo gresku u adapteru od revizije), nego BACA FiscalPayloadNotAllowedException.
 * Svaki adapter mapira odgovor provajdera polje-po-polje, pa nepoznat kljuc uvijek znaci izmjenu
 * adaptera koja nije prosla pregled po §7 — bolje da pukne u testu nego da klinicki tekst zavrsi
 * u jsonb koloni i kod poreske uprave.
 *
 * Vrijednosti moraju biti skalari ili null — ugnijezdene strukture su zabranjene jer se u njima
 * najlakse "prosvjera" cijeli objekat fakture/stavke.
 */
final readonly class FiscalPayload
{
    /**
     * Dozvoljeni kljucevi. Namjerno NEMA nicega tipa 'items', 'description', 'note', 'diagnosis',
     * 'service_name' — naziv stavke cjenovnika u ovom domenu moze nositi klinicki opis
     * (npr. "Endodontsko lijecenje — apikalni parodontitis"), pa se nikad ne prenosi.
     *
     * @var list<string>
     */
    public const array ALLOWED_KEYS = [
        // Nasi identifikatori i vrijednosti (nikad naziv usluge).
        'jurisdiction',
        'adapter',
        'invoice_id',
        'total_amount',
        'currency',
        'requested_at',
        // Odgovor provajdera / uredjaja.
        'receipt_number',
        'device_id',
        'device_serial',
        'operator_id',
        'tin',
        'business_unit',
        'counter',
        'signature',
        'verification_url',
        'verification_qr',
        'sdc_datetime',
        'journal_reference',
        'provider_status',
    ];

    /**
     * @param  array<string, scalar|null>  $data
     */
    private function __construct(
        public array $data,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws FiscalPayloadNotAllowedException
     */
    public static function fromArray(array $data): self
    {
        $clean = [];

        foreach ($data as $key => $value) {
            if (! in_array($key, self::ALLOWED_KEYS, true)) {
                throw FiscalPayloadNotAllowedException::forKey($key);
            }

            if ($value !== null && ! is_scalar($value)) {
                throw FiscalPayloadNotAllowedException::forNonScalarValue($key);
            }

            $clean[$key] = $value;
        }

        return new self($clean);
    }

    /**
     * @return array<string, scalar|null>
     */
    public function toArray(): array
    {
        return $this->data;
    }
}
