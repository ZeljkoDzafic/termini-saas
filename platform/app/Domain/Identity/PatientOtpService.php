<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Mail\PatientOtpCodeMail;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/**
 * T401: lagan, custom OTP korak za pacijentski login (nema Fortify/Socialite/SMS paket u
 * composer.json). Kod se cuva ISKLJUCIVO kao hash u Cache-u sa kratkim TTL-om — namjerno bez nove
 * tabele (isti obrazac kao PatientOtpService dokumentacija nalaze), i sirov kod se NIKAD ne loguje
 * (AGENTS.md pravilo o logovima). `verify()` je jednokratan: uspjesna provjera odmah brise unos iz
 * Cache-a, pa ponovljena upotreba istog koda ne prolazi.
 *
 * BROJAC NEUSPJELIH POKUSAJA (interni security review, 2026-08-04): rate limit na ruti sam po sebi
 * NIJE dovoljna zastita drugog faktora. Prostor 6-cifrenog koda je 10^6, a napadac koji je dosao do
 * lozinke moze, kad TTL istekne, zatraziti NOVI kod i nastaviti pogadjanje — throttle po minuti
 * samo produzava vrijeme, ne zatvara napad. Zato se pokusaji broje uz sam hash i kod se PONISTAVA
 * nakon MAX_ATTEMPTS (fail-closed: pacijent mora zatraziti novi kod, a napadac time gubi sve
 * prikupljeno). Brojac zivi u istom Cache unosu kao hash, pa istice zajedno sa kodom.
 */
final class PatientOtpService
{
    private const TTL_SECONDS = 300;

    private const CODE_LENGTH = 6;

    private const MAX_ATTEMPTS = 5;

    public function issue(User $user): void
    {
        $code = str_pad((string) random_int(0, 10 ** self::CODE_LENGTH - 1), self::CODE_LENGTH, '0', STR_PAD_LEFT);

        // Novi kod resetuje brojac — legitiman pacijent koji je pogrijesio i zatrazio novi kod ne
        // smije naslijediti kaznu, a napadac time ne dobija nista jer je stari kod ponisten.
        // expires_at se cuva U UNOSU: neuspio pokusaj mora prepisati unos (da upise brojac), a
        // Cache fasada ne izlaze preostali TTL jedinstveno kroz sve drivere — bez ovoga bi svaki
        // pokusaj ili produzavao zivot koda (rupa) ili ga skracivao (pokvaren legitiman tok).
        Cache::put($this->cacheKey($user), [
            'hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => CarbonImmutable::now()->addSeconds(self::TTL_SECONDS)->getTimestamp(),
        ], self::TTL_SECONDS);

        Mail::to($user->email)->send(new PatientOtpCodeMail($code));
    }

    public function verify(User $user, string $code): bool
    {
        $key = $this->cacheKey($user);

        /** @var array{hash: string, attempts: int, expires_at: int}|null $entry */
        $entry = Cache::get($key);

        if ($entry === null) {
            return false;
        }

        if (! Hash::check($code, $entry['hash'])) {
            $attempts = $entry['attempts'] + 1;
            $remaining = $entry['expires_at'] - CarbonImmutable::now()->getTimestamp();

            if ($attempts >= self::MAX_ATTEMPTS || $remaining <= 0) {
                // Fail-closed: kod se ponistava, ne samo odbija. Napadac gubi sve pogodjene
                // cifre, a pacijent mora zatraziti novi kod (sto resetuje brojac).
                Cache::forget($key);

                return false;
            }

            // Prepisuje se sa PREOSTALIM vremenom, ne punim TTL-om — inace bi svaki neuspio
            // pokusaj produzavao zivot koda i time otvarao prozor koji brojac treba da zatvori.
            Cache::put($key, [
                'hash' => $entry['hash'],
                'attempts' => $attempts,
                'expires_at' => $entry['expires_at'],
            ], $remaining);

            return false;
        }

        // Jednokratna upotreba: brisanje odmah nakon uspjesne provjere, prije nego pozivalac
        // uopste zavrsi login (sprjecava replay ako isti request nekako stigne dvaput).
        Cache::forget($key);

        return true;
    }

    /**
     * Ponistava izdat, a neiskoristen izazov (npr. pri brisanju naloga), da novi token/sesija ne
     * nastane poslije toga.
     */
    public function revoke(User $user): void
    {
        Cache::forget($this->cacheKey($user));
    }

    private function cacheKey(User $user): string
    {
        return "patient-otp:{$user->id}";
    }
}
