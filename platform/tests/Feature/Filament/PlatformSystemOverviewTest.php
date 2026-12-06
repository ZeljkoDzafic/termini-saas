<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Platform\SystemStatus;
use App\Filament\Platform\Pages\SystemOverview;
use App\Filament\Platform\Resources\NotificationLogs\Pages\ListNotificationLogs;
use App\Filament\Platform\Resources\Users\Pages\ListUsers;
use App\Models\NotificationLog;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

final class PlatformSystemOverviewTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('platform'));
    }

    public function test_platform_admin_sees_health_channels_and_masked_failures(): void
    {
        $admin = User::query()->create(['email' => 'sys-admin-'.Str::random(6).'@example.test', 'is_platform_admin' => true]);
        $org = Organization::query()->create(['legal_name' => 'Sistem Test d.o.o.', 'public_name' => 'Sistem Test', 'country_code' => 'BA', 'status' => 'active']);

        DB::table('notification_log')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $org->id,
            'channel' => 'sms',
            'template_key' => 'appointment.reminder',
            'status' => 'failed',
            'error' => 'Rejected destination +387 61 234 567 for pacijent@example.test',
            'created_at' => now(),
        ]);

        config(['notifications.channels.telegram.enabled' => true, 'notifications.channels.telegram.bot_token' => '', 'notifications.channels.telegram.webhook_secret' => '', 'notifications.channels.telegram.bot_username' => '']);

        $this->actingAs($admin, 'web');

        Livewire::test(SystemOverview::class)
            ->assertOk()
            ->assertSee(__('platform.zdravlje', [], 'sr'))
            ->assertSee('Sistem Test')
            ->assertSee('appointment.reminder')
            ->assertDontSee('234 567')
            ->assertDontSee('pacijent@example.test')
            ->assertSee(__('platform.nije_podesen', [], 'sr'));
    }

    public function test_non_admin_cannot_open(): void
    {
        $user = User::query()->create(['email' => 'not-admin-'.Str::random(6).'@example.test']);
        $this->actingAs($user, 'web');

        $this->assertFalse(SystemOverview::canAccess());
    }

    public function test_deliveries_are_counted_per_channel(): void
    {
        $org = Organization::query()->create(['legal_name' => 'Brojanje d.o.o.', 'public_name' => 'Brojanje', 'country_code' => 'BA', 'status' => 'active']);
        $before = app(SystemStatus::class)->deliveries(24)['telegram'];

        foreach ([['sent', now()], ['sent', null], ['failed', null]] as [$status, $delivered]) {
            DB::table('notification_log')->insert(['id' => (string) Str::uuid(), 'organization_id' => $org->id, 'channel' => 'telegram', 'template_key' => 't', 'status' => $status, 'delivered_at' => $delivered, 'created_at' => now()]);
        }

        $after = app(SystemStatus::class)->deliveries(24)['telegram'];
        $this->assertSame(1, $after['delivered'] - $before['delivered']);
        $this->assertSame(1, $after['sent'] - $before['sent']);
        $this->assertSame(1, $after['failed'] - $before['failed']);
        $this->assertSame(3, $after['total'] - $before['total']);
    }

    public function test_notification_log_and_users_lists_for_admin_only(): void
    {
        $admin = User::query()->create(['email' => 'lists-admin-'.Str::random(6).'@example.test', 'is_platform_admin' => true]);
        $staff = User::query()->create(['email' => 'lists-staff-'.Str::random(6).'@example.test']);
        $org = Organization::query()->create(['legal_name' => 'Lista d.o.o.', 'public_name' => 'Lista Ordinacija', 'country_code' => 'BA', 'status' => 'active']);
        OrganizationMembership::query()->create(['organization_id' => $org->id, 'user_id' => $staff->id, 'role' => 'dentist', 'permissions' => []]);
        $log = NotificationLog::query()->withoutGlobalScope('tenant')->create(['organization_id' => $org->id, 'channel' => 'telegram', 'template_key' => 'appointment.reminder', 'status' => 'failed', 'error' => 'chat 123456789 blocked']);

        $this->actingAs($admin, 'web');

        $list = Livewire::test(ListNotificationLogs::class);
        $list->assertCanSeeTableRecords([$log]);
        $list->assertSee('Lista Ordinacija');
        $list->assertDontSee('123456789');
        $list->filterTable('status', 'sent');
        $list->assertCanNotSeeTableRecords([$log]);

        $users = Livewire::test(ListUsers::class);
        $users->searchTable($staff->email);
        $users->assertCanSeeTableRecords([$staff]);
        $users->assertSee('Lista Ordinacija');

        $this->actingAs($staff, 'web');
        $this->assertFalse($staff->can('viewAny', NotificationLog::class));
        $this->assertFalse($staff->can('viewAny', User::class));
    }
}
