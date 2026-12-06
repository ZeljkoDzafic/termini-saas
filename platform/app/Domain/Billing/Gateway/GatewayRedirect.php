<?php

declare(strict_types=1);

namespace App\Domain\Billing\Gateway;

/**
 * Rezultat PaymentGateway::initiate() — sve sto je potrebno da pacijentov browser bude poslan na
 * HOSTOVANU formu provajdera. Nista u ovom objektu nije karticni podatak: `fields` sadrzi samo
 * referencu narudzbe, iznos, valutu, povratne URL-ove i digest potpis (vidi PaymentGateway PCI
 * napomenu).
 *
 * `fields` se renderuje kao skriveni <input>-i u <form method="{method}" action="{url}">, ili se
 * kod GET provajdera serijalizuje u query string. Digest je vezan za tacno ove vrijednosti, pa se
 * `fields` ne smije mijenjati nakon konstrukcije (readonly) — svaka izmjena iznosa ili reference
 * nakon izracuna digesta bi na strani provajdera pala kao neispravan potpis.
 */
final readonly class GatewayRedirect
{
    public const string METHOD_POST = 'POST';

    public const string METHOD_GET = 'GET';

    /**
     * @param  string  $gateway  Identifikator provajdera (PaymentGateway::identifier()).
     * @param  string  $method  HTTP metod kojim browser predaje formu (self::METHOD_POST/METHOD_GET).
     * @param  array<string, string>  $fields  Polja forme, uz digest potpis gdje provajder to trazi.
     * @param  string  $providerReference  Nasa referenca placanja (`payments.provider_reference`).
     */
    public function __construct(
        public string $gateway,
        public string $method,
        public string $url,
        public array $fields,
        public string $providerReference,
    ) {}
}
