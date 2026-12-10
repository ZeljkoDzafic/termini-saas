<?php

declare(strict_types=1);

namespace Tests\Feature\Presets;

use App\Domain\Billing\SubscriptionService;
use App\Domain\Presets\PresetRegistry;
use App\Filament\Platform\Resources\Presets\Pages\ListPresets;
use App\Filament\Practice\Pages\Presets;
use App\Models\ClientTag;
use App\Models\CustomPreset;
use App\Models\PresetFlag;
use App\Models\Service;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 005: stranica "Presetovi" u Practice panelu i resurs za pregled/iskljucivanje u Platform panelu.
 */
final class PresetPanelsTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    public function test_only_owner_can_open_the_presets_page(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $owner = $this->makeBookablePractice();
        $this->actAs($owner);
        $this->assertTrue(Presets::canAccess());

        $this->actAs($this->makeBookablePractice(Role::Reception));
        $this->assertFalse(Presets::canAccess());
    }

    public function test_owner_previews_then_applies_a_preset_and_reapply_does_not_duplicate(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->makeBookablePractice();
        app(SubscriptionService::class)->startTrial($practice['organization'], 'start');
        $this->actAs($practice);
        $before = Service::query()->count();

        $page = Livewire::test(Presets::class);
        $page->assertOk();
        $page->assertSee(__('presets.nails.name'));
        $page->call('select', 'nails');
        $page->assertSee(__('presets.ui.apply'));
        $page->call('previewApply');
        $counts = $page->get('previewCounts');
        $this->assertGreaterThan(10, is_array($counts) ? $counts['create'] : 0);
        $page->assertSee(__('presets.nails.services.manicure'));

        $this->assertSame($before, Service::query()->count(), 'pregled ne upisuje');

        $page->call('apply');
        $this->assertSame($before + 9, Service::query()->count());
        $this->assertSame(1, Service::query()->where('preset_key', 'nails:manicure')->count());
        $this->assertGreaterThan(0, ClientTag::query()->count());

        $page->call('apply');
        $this->assertSame($before + 9, Service::query()->count());
    }

    public function test_group_selection_in_page_limits_what_is_created(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        $page = Livewire::test(Presets::class);
        $page->call('select', 'salon');
        $page->set('sections', ['services']);
        $page->set('groups', ['barber']);
        $page->call('apply');

        $this->assertSame(4, Service::query()->where('preset_key', 'like', 'salon:%')->count());
    }

    public function test_custom_preset_save_export_import_and_delete_from_the_page(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        $page = Livewire::test(Presets::class);
        $page->set('customName', 'Moj salon');
        $page->call('saveCurrent');
        $page->assertHasNoErrors();

        $key = CustomPreset::query()->sole()->preset_key;
        $page->assertSee('Moj salon');
        $page->call('export', $key);
        $exported = $page->get('exportJson');
        $json = is_string($exported) ? $exported : '';
        $this->assertStringContainsString('"format": "termini-preset"', $json);

        $page->set('customName', 'Uvezeni');
        $page->set('importJson', $json);
        $page->call('import');
        $this->assertSame(2, CustomPreset::query()->count());

        $page->call('deleteCustom', $key);
        $this->assertSame(1, CustomPreset::query()->count());
    }

    public function test_page_does_not_leak_another_tenants_custom_presets(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $a = $this->makeBookablePractice();
        $this->actAs($a);
        $pageA = Livewire::test(Presets::class);
        $pageA->set('customName', 'Tajni preset A');
        $pageA->call('saveCurrent');

        $b = $this->makeBookablePractice();
        $this->actAs($b);
        $pageB = Livewire::test(Presets::class);
        $pageB->assertDontSee('Tajni preset A');
        $this->assertNull(app(PresetRegistry::class)->resolved('custom_tajni_preset_a', 'bs'));
    }

    public function test_platform_admin_lists_and_disables_presets(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('platform'));
        $admin = User::create(['email' => 'admin-'.Str::random(8).'@example.test', 'password_hash' => Hash::make('lozinka'), 'locale' => 'bs', 'is_platform_admin' => true]);
        $this->actingAs($admin);
        app(TenantContext::class)->forget();

        $this->get('/platform/presets')->assertOk()->assertSee(__('presets.tutor.name'));

        $list = Livewire::test(ListPresets::class);
        $list->callTableAction('toggle', 'tutor');

        $this->assertFalse(PresetFlag::query()->findOrFail('tutor')->enabled);
        app(PresetRegistry::class)->forgetFlags();
        $this->assertNotContains('tutor', app(PresetRegistry::class)->enabledBuiltinKeys());
    }

    public function test_non_platform_admin_cannot_open_platform_presets(): void
    {
        $user = User::create(['email' => 'staff-'.Str::random(8).'@example.test', 'password_hash' => Hash::make('lozinka'), 'locale' => 'bs', 'is_platform_admin' => false]);

        $this->actingAs($user)->get('/platform/presets')->assertForbidden();
    }
}
