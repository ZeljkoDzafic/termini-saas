<?php

declare(strict_types=1);

namespace App\Filament\Shared\Pages;

use Filament\Auth\Pages\EditProfile;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;

/**
 * Profil u panelima ordinacije i platforme: korisnik sam ukljucuje ili iskljucuje dvostepenu
 * prijavu (kod na e-mail). Polja imena, e-poste i lozinke iz Filamentove stranice se ne nude:
 * nalog nema kolonu `name`, lozinka je `password_hash`, a promjena e-poste ide kroz podrsku.
 *
 * Pravilo po korisniku (User::mfaMode(), postavlja platformski admin) i dalje vazi: kome je
 * dvostepena prijava obavezna, panel ga poslije iskljucivanja vraca na obavezno podesavanje.
 */
class Profile extends EditProfile
{
    public function content(Schema $schema): Schema
    {
        return $schema->components(Arr::wrap($this->getMultiFactorAuthenticationContentComponent()));
    }
}
