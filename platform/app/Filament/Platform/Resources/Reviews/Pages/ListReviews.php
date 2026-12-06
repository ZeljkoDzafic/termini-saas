<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\Reviews\Pages;

use App\Filament\Platform\Resources\Reviews\ReviewResource;
use Filament\Resources\Pages\ListRecords;

class ListReviews extends ListRecords
{
    protected static string $resource = ReviewResource::class;
}
