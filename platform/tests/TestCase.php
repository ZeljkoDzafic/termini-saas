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

        // Symfony Request::create() (ispod SVAKOG $this->get/post u testovima) podrazumijevano
        // ubacuje 'Accept-Language: en-us,en;q=0.5' — a SetUiLocale middleware to ISPRAVNO
        // tretira kao signal browsera, pa bi svaki test bez eksplicitnog headera dobio ENGLESKI
        // UI (LandingPageTest i slicni assertuju bosanski tekst).
        //
        // PAZI: ovaj pin je 'bs', a OSNOVNI JEZIK PLATFORME je od 2026-08-15 srpski latinicom
        // ('sr' — config/app.php, SetUiLocale::FALLBACK_LOCALE, DEFAULT kolone users.locale).
        // Razlika je namjerna: pin postoji radi determinizma postojecih testova, ne kao izjava
        // o defaultu. Test koji stvarno provjerava PONASANJE DEFAULTA mora poslati prazan
        // header — $this->get('/', ['Accept-Language' => '']) — jer bi ga inace ovaj pin
        // pregazio i test bi mjerio 'bs' umjesto stvarnog fallbacka. Drugi jezik se bira
        // per-zahtjev: $this->get('/', ['Accept-Language' => 'hr']).
        $this->withHeader('Accept-Language', 'bs');
    }
}
