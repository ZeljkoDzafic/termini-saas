<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\AccessAuditLog;
use LogicException;
use Tests\TestCase;

/**
 * Ustav §4: access_audit_logs je append-only. Baza to blokira REVOKE UPDATE, DELETE (schema.sql
 * sekcija 11), ali model mora pasti RANIJE i sa jasnijom porukom — ovaj test ne dira bazu.
 */
final class AuditAppendOnlyTest extends TestCase
{
    public function test_update_throws_logic_exception(): void
    {
        $log = new AccessAuditLog;

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('append-only');

        $log->update(['result' => 'changed']);
    }

    public function test_delete_throws_logic_exception(): void
    {
        $log = new AccessAuditLog;
        $log->exists = true;

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('append-only');

        $log->delete();
    }
}
