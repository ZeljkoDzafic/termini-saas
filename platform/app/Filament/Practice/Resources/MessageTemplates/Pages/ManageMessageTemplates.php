<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\MessageTemplates\Pages;

use App\Filament\Practice\Resources\MessageTemplates\MessageTemplateResource;
use Filament\Resources\Pages\ManageRecords;

class ManageMessageTemplates extends ManageRecords
{
    protected static string $resource = MessageTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [MessageTemplateResource::createAction()];
    }
}
