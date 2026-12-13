<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Filament\Practice\Pages\BusinessSettings;
use App\Filament\Practice\Support\PracticeLang;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 005 B03: zbirna stranica "Postavke biznisa" vodi na stranice postavki kojima korisnik smije pristupiti.
 */
final class BusinessSettingsPageTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_owner_sees_cards_linking_to_the_settings_pages(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        /** @var Testable $page */
        $page = Livewire::test(BusinessSettings::class);
        $page->assertOk();
        $page->assertSee(PracticeLang::t('settings_hub.cards.locations.title'));
        $page->assertSee(PracticeLang::t('settings_hub.cards.crm.title'));
        $page->assertSee(PracticeLang::t('settings_hub.cards.plan.title'));

        $component = $page->instance();
        $this->assertInstanceOf(BusinessSettings::class, $component);
        $keys = array_column($component->cards(), 'key');
        $this->assertContains('locations', $keys);
        $this->assertContains('crm', $keys);
    }
}
