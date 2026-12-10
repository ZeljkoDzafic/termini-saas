<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\PendingCommand;

abstract class TestCase extends BaseTestCase
{
    /**
     * Tipizirani omotac oko $this->artisan(): Laravel-ov potpis vraca PendingCommand|int (int kad
     * je komanda vec pokrenuta bez odgodjenih asertacija), pa svaki ->assertSuccessful() lanac
     * PHPStan level max prijavljuje kao "method call on non-object". Umjesto ignore-anotacije po
     * pozivu, ovdje se tip suzava JEDNOM, uz stvarnu provjeru — ako Laravel ikad vrati int, test
     * pukne sa jasnom porukom umjesto sa TypeError.
     *
     * @param  array<string, mixed>  $parameters
     */
    protected function artisanCommand(string $command, array $parameters = []): PendingCommand
    {
        $pending = $this->artisan($command, $parameters);

        $this->assertInstanceOf(PendingCommand::class, $pending);

        return $pending;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Test okruzenje ne pokrece `npm run build` (nema Node-a u PHP kontejneru, vidi Dockerfile
        // "assets" stage) pa `@vite(...)` u resources/views/components/layouts/public.blade.php
        // nema manifest da citira — withoutVite() ga zamjenjuje praznim ispisom umjesto bacanja
        // izuzetka, sto ne utice ni na jedan test jer nijedan ne provjerava <script>/<link> tagove.
        $this->withoutVite();

        // Postojeci testovi assertuju bosanski tekst, pa se 'bs' pinuje kao IZBOR JEZIKA u sesiji
        // (isto sto radi birac jezika). Jezik preglednika (Accept-Language) aplikacija vise ne
        // gleda: srpski latinica je prvi jezik za svakoga (SetUiLocale).
        //
        // Test koji provjerava PONASANJE DEFAULTA mora ocistiti ovaj pin: $this->flushSession().
        // Drugi jezik se bira per-zahtjev: $this->withSession(['ui_locale' => 'hr'])->get('/').
        $this->withSession(['ui_locale' => 'bs']);
    }
}
