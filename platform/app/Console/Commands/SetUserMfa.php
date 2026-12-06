<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Dvostepena prijava po korisniku iz terminala (isto sto i akcija u platformskom panelu,
 * Korisnici): `default` = globalno pravilo, `always` = kod uvijek, `off` = bez koda.
 */
final class SetUserMfa extends Command
{
    protected $signature = 'users:mfa {email : E-posta korisnika} {mode? : default|always|off (bez vrijednosti samo ispisuje stanje)}';

    protected $description = 'Ukljucuje ili iskljucuje dvostepenu prijavu za jednog korisnika';

    public function handle(): int
    {
        $user = User::query()->where('email', (string) $this->argument('email'))->first();

        if (! $user instanceof User) {
            $this->error('Korisnik ne postoji.');

            return self::FAILURE;
        }

        $mode = $this->argument('mode');

        if (is_string($mode)) {
            if (! in_array($mode, [User::MFA_DEFAULT, User::MFA_ALWAYS, User::MFA_OFF], true)) {
                $this->error('Dozvoljeno: default, always, off.');

                return self::FAILURE;
            }

            $user->setMfaMode($mode);
        }

        $this->line(sprintf('%s: mod=%s, kod pri prijavi=%s', $user->email, $user->mfaMode(), $user->requiresLoginOtp() ? 'da' : 'ne'));

        return self::SUCCESS;
    }
}
