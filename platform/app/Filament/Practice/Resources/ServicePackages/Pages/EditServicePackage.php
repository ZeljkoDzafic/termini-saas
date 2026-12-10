<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ServicePackages\Pages;

use App\Filament\Practice\Resources\ServicePackages\ServicePackageResource;
use Filament\Resources\Pages\EditRecord;

class EditServicePackage extends EditRecord
{
    protected static string $resource = ServicePackageResource::class;
}
