<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Filament\Practice\Resources\AuditLogs\AuditLogResource;
use App\Filament\Practice\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Models\AccessAuditLog;
use App\Support\Authorization\Role;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 002 PX-12 — istorija izmjena: samo citanje, samo vlastita ordinacija, samo audit.read.
 */
final class PracticeAuditHistoryTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_owner_sees_only_own_organizations_entries_and_cannot_change_them(): void
    {
        $practiceA = $this->makeBookablePractice();
        $practiceB = $this->makeBookablePractice();

        $mine = $this->entry($practiceA['organization']->id, 'test.mine');
        $theirs = $this->entry($practiceB['organization']->id, 'test.theirs');

        $this->actAs($practiceA);

        Livewire::test(ListAuditLogs::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$theirs]);

        $this->assertFalse(AuditLogResource::canCreate());
        $this->assertArrayNotHasKey('edit', AuditLogResource::getPages());
    }

    public function test_only_audit_read_roles_have_access(): void
    {
        foreach ([[Role::OwnerAdmin, true], [Role::AuditorDpo, true], [Role::Reception, false], [Role::Dentist, false], [Role::Finance, false]] as [$role, $allowed]) {
            $practice = $this->makeBookablePractice($role);
            $this->actAs($practice);

            $this->assertSame($allowed, AuditLogResource::canViewAny(), $role->value);
        }
    }

    private function entry(string $organizationId, string $action): AccessAuditLog
    {
        $id = DB::table('access_audit_logs')->insertGetId([
            'occurred_at' => now(),
            'acting_organization_id' => $organizationId,
            'action' => $action,
            'resource_type' => 'test',
            'result' => 'success',
            'context' => '{}',
        ]);

        return AccessAuditLog::query()->where('id', $id)->sole();
    }
}
