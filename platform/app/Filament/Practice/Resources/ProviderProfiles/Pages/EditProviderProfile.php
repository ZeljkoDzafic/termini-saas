<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderProfiles\Pages;

use App\Filament\Practice\Resources\ProviderProfiles\ProviderProfileResource;
use Filament\Resources\Pages\EditRecord;

/**
 * Nema DeleteAction namjerno — App\Policies\ProviderProfilePolicy::delete() uvijek vraća false
 * (globalni zapis dijele sve organizacije koje angažuju tog stomatologa, brisanje iz jednog
 * tenant konteksta se ne dozvoljava), pa dugme za brisanje ovdje ne bi ni radilo.
 */
class EditProviderProfile extends EditRecord
{
    protected static string $resource = ProviderProfileResource::class;
}
