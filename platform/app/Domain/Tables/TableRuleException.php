<?php

declare(strict_types=1);

namespace App\Domain\Tables;

use RuntimeException;

/**
 * Pravilo rezervacije stola je prekrseno (nepoznata lokacija/stanje, nedozvoljen prelaz). `reason` je stabilan kod za prikaz.
 */
final class TableRuleException extends RuntimeException
{
    public const string DISABLED = 'disabled';

    public const string PARTY_TOO_LARGE = 'party_too_large';

    public const string INVALID_STATE = 'invalid_state';

    public const string TABLE_TOO_SMALL = 'table_too_small';

    public const string TABLE_BUSY = 'table_busy';

    public const string BLOCKED = 'blocked';

    public function __construct(public readonly string $reason)
    {
        parent::__construct('Pravilo rezervacije stola: '.$reason);
    }
}
