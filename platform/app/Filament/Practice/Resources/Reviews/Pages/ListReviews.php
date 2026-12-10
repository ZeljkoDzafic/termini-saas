<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Reviews\Pages;

use App\Filament\Practice\Resources\Reviews\ReviewResource;
use Filament\Resources\Pages\ListRecords;

class ListReviews extends ListRecords
{
    protected static string $resource = ReviewResource::class;
}
