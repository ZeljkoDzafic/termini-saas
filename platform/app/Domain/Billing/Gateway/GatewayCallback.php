<?php

declare(strict_types=1);

namespace App\Domain\Billing\Gateway;

use Illuminate\Http\Request;

/**
 * Ulazni, NEAUTENTIKOVAN callback provajdera, spakovan tako da se moze verifikovati.
 *
 * Zasto ovo NIJE samo `array $payload`: dva provajdera potpisuju dvije razlicite stvari.
 *  - Skrill potpisuje POLJA (`md5sig` nad merchant_id/transaction_id/mb_amount/mb_currency/status)
 *    — za njega je dovoljna asocijativna mapa parametara.
 *  - Monri potpisuje CIJELO SIROVO TIJELO zahtjeva: `authorization: WP3-callback <sha512(key+body)>`
 *    (docs.monri.com "Responses and notifications"). Digest nad ponovo serijalizovanim PHP array-em
 *    se NE moze reprodukovati bajt-tacno (redoslijed kljuceva, escaping, razmaci), pa bi array-only
 *    potpis ucinio verifikaciju nemogucom ili — jos gore — natjerao implementaciju da "priblizno"
 *    rekonstruise tijelo, sto je tiha sigurnosna greska.
 *
 * Zato objekat nosi i `rawBody` i `headers`. Implementacija koja verifikuje potpis nad sirovim
 * tijelom MORA i CITATI podatke iz tog istog sirovog tijela (vidi MonriGateway::verifyCallback) —
 * nikad iz `params`, jer bi inace verifikovala jedne bajtove a odlucivala po drugima.
 */
final readonly class GatewayCallback
{
    /**
     * @param  array<string, string>  $params  Skalarni request parametri (form-encoded ili JSON).
     * @param  string  $rawBody  Sirovo tijelo zahtjeva, bajt u bajt kako je primljeno.
     * @param  array<string, string>  $headers  Zaglavlja, imena normalizovana kroz self::normalizeHeaderName().
     */
    public function __construct(
        public array $params,
        public string $rawBody = '',
        public array $headers = [],
    ) {}

    public static function fromRequest(Request $request): self
    {
        $params = [];

        /** @var mixed $value */
        foreach ($request->all() as $key => $value) {
            // Nizovi/objekti se namjerno preskacu: nijedan podrzan provajder ne salje ugnijezdena
            // polja u potpisanom dijelu callbacka, a tiho ravnanje niza u string bilo bi ulazna
            // tacka za zbunjivanje verifikacije potpisa (type juggling nad potpisanim poljem).
            if (is_scalar($value)) {
                $params[(string) $key] = (string) $value;
            }
        }

        $headers = [];

        foreach ($request->headers->keys() as $name) {
            $headers[self::normalizeHeaderName($name)] = (string) $request->headers->get($name, '');
        }

        // getContent() bez argumenta uvijek vraca string; resource vraca samo getContent(true), koji
        // se ovdje nikad ne koristi jer digest treba cijelo tijelo u memoriji.
        return new self($params, $request->getContent(), $headers);
    }

    public function param(string $key): ?string
    {
        return $this->params[$key] ?? null;
    }

    public function header(string $name): ?string
    {
        return $this->headers[self::normalizeHeaderName($name)] ?? null;
    }

    /**
     * Ista normalizacija koju radi Symfony HeaderBag: mala slova i podvlaka -> crtica. Bez ovoga
     * pretraga za `http_authorization` (Monri duplikat zaglavlja, koji Symfony vidi kao
     * `http-authorization`) nikad ne bi pogodila kljuc i autentican callback bio bi ODBIJEN.
     */
    private static function normalizeHeaderName(string $name): string
    {
        return str_replace('_', '-', strtolower($name));
    }
}
