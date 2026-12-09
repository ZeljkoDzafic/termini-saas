<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ClientPackages\Pages;

use App\Filament\Practice\Resources\ClientPackages\ClientPackageResource;
use Filament\Resources\Pages\ListRecords;

class ListClientPackages extends ListRecords
{
    protected static string $resource = ClientPackageResource::class;
}
