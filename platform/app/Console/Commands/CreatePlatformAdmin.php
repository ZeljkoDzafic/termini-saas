<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/**
 * Prvi (i svaki naredni) platformski administrator iz terminala (docs/DEPLOY-COOLIFY-nadjitermin.md 7.4), umjesto jednokratnog tinkera.
 * Lozinka se NIKAD ne prima kao argument ni opcija (ostala bi u historiji ljuske i procesnoj listi): trazi se skriveno, dva puta.
 * Postojeci nalog se ne mijenja osim uz `--promote`, koji samo dodjeljuje oznaku i ne dira lozinku.
 */
final class CreatePlatformAdmin extends Command
{
    private const int MIN_PASSWORD_LENGTH = 12;

    protected $signature = 'platform-admin:create {email : E-posta administratora} {--locale=sr : Jezik naloga} {--promote : Postojecem nalogu samo dodijeli oznaku platformskog administratora}';

    protected $description = 'Kreira platformskog administratora (lozinka se unosi skriveno, ne kao argument)';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('E-posta nije ispravna.');

            return self::FAILURE;
        }

        $existing = User::query()->where('email', $email)->first();

        if ($existing instanceof User) {
            if (! $this->option('promote')) {
                $this->error('Nalog vec postoji. Za dodjelu oznake koristi --promote (lozinka se ne mijenja).');

                return self::FAILURE;
            }

            $existing->forceFill(['is_platform_admin' => true])->save();
            $this->info('Postojeci nalog je sada platformski administrator.');

            return self::SUCCESS;
        }

        if (! $this->input->isInteractive()) {
            $this->error('Lozinka se unosi interaktivno; komanda se ne moze pokrenuti bez terminala.');

            return self::FAILURE;
        }

        $password = $this->secret('Lozinka (najmanje '.self::MIN_PASSWORD_LENGTH.' znakova)');
        $password = is_string($password) ? $password : '';

        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            $this->error('Lozinka je prekratka.');

            return self::FAILURE;
        }

        $repeat = $this->secret('Ponovi lozinku');

        if (! is_string($repeat) || ! hash_equals($password, $repeat)) {
            $this->error('Lozinke se ne podudaraju.');

            return self::FAILURE;
        }

        $locale = (string) $this->option('locale');

        User::query()->create([
            'email' => $email,
            'password_hash' => Hash::make($password),
            'locale' => in_array($locale, ['bs', 'sr', 'sr-Cyrl', 'hr', 'sl', 'mk', 'en'], true) ? $locale : 'sr',
            'is_platform_admin' => true,
        ]);

        $this->info('Platformski administrator je kreiran. Dvostepena prijava slijedi globalno pravilo (STAFF_MFA_REQUIRED).');

        return self::SUCCESS;
    }
}
