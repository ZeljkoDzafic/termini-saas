<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\CommissionRules\Pages;

use App\Filament\Practice\Resources\CommissionRules\CommissionRuleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCommissionRules extends ListRecords
{
    protected static string $resource = CommissionRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
