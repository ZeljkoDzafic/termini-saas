<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Odontogram;

// data-model.md "Odontogram": "event_type: condition/procedure/material/status."
enum ToothEventType: string
{
    case Condition = 'condition';
    case Procedure = 'procedure';
    case Material = 'material';
    case Status = 'status';
}
