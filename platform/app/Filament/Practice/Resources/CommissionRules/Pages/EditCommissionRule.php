<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\CommissionRules\Pages;

use App\Filament\Practice\Resources\CommissionRules\CommissionRuleResource;
use Filament\Resources\Pages\EditRecord;

class EditCommissionRule extends EditRecord
{
    protected static string $resource = CommissionRuleResource::class;
}
