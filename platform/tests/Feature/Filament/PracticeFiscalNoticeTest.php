<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Filament\Practice\Resources\Invoices\InvoiceResource;
use App\Filament\Practice\Support\FiscalNotice;
use App\Models\FiscalSetting;
use App\Support\Fiscal\FiscalOperatingMode;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Dok fiskalizacija nije ukljucena, stranice naplate pokazuju da NadjiTermin nije ovjeren fiskalni sistem.
 * Ne mijenja fiskalizaciju (ostaje fail-closed).
 */
final class PracticeFiscalNoticeTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    public function test_billing_page_shows_notice_while_fiscalization_is_off(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        Filament::setCurrentPanel(Filament::getPanel('practice'));

        $this->assertFalse((bool) config('fiscalization.jurisdictions.ba-fbih.enabled'), 'Fiskalizacija mora biti iskljucena po defaultu.');

        $this->withSession(['active_organization_id' => $practice['organization']->id])
            ->get(InvoiceResource::getUrl('index'))
            ->assertOk()
            ->assertSee(__('fiscal_notice.title'), false);
    }

    public function test_notice_is_visible_for_unsupported_or_disabled_jurisdiction_and_hidden_once_enabled(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        $this->assertTrue(FiscalNotice::visible());

        $practice['organization']->update(['country_code' => 'BA', 'subdivision_code' => 'BA-BIH']);
        $this->assertTrue(FiscalNotice::visible(), 'FBiH ima adapter, ali je enabled=false.');

        config(['fiscalization.jurisdictions.ba-fbih.enabled' => true]);
        $this->assertTrue(FiscalNotice::visible(), 'FBiH nema podrzanu integraciju: obavijest ostaje i kad je flag ukljucen.');

        // RS preko OFS-a: obavijest nestaje tek kad je platformski prekidac ukljucen I organizacija
        // ima mod optional/required.
        $practice['organization']->update(['country_code' => 'BA', 'subdivision_code' => 'BA-SRP']);
        config(['fiscalization.jurisdictions.ba-srp.enabled' => true]);
        $this->assertTrue(FiscalNotice::visible(), 'Prekidac ukljucen, ali organizacija nema OFS postavke.');

        FiscalSetting::create(['organization_id' => $practice['organization']->id, 'mode' => FiscalOperatingMode::Optional]);
        $this->assertFalse(FiscalNotice::visible(), 'OFS aktivan za organizaciju: obavijest nestaje.');

        config(['fiscalization.jurisdictions.ba-srp.enabled' => false]);
        $this->assertTrue(FiscalNotice::visible(), 'Platformski prekidac iskljucen: nista se ne salje, obavijest se vraca.');
    }
}
