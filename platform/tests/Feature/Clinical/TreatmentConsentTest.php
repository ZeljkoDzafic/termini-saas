<?php

declare(strict_types=1);

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Consent\TreatmentConsentService;
use App\Filament\Practice\Resources\TreatmentConsents\Pages\CreateTreatmentConsent;
use App\Filament\Practice\Resources\TreatmentConsents\Pages\ViewTreatmentConsent;
use App\Models\TreatmentConsent;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 002 PX-17 — saglasnost potpisana prstom: sablon, potpis linkom, hash, nepromjenjivost.
 */
final class TreatmentConsentTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    private function png(): string
    {
        $img = imagecreatetruecolor(300, 120);
        $white = (int) imagecolorallocate($img, 255, 255, 255);
        $black = (int) imagecolorallocate($img, 0, 0, 0);
        imagefill($img, 0, 0, $white);
        imageline($img, 10, 60, 290, 70, $black);
        ob_start();
        imagepng($img);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    public function test_dentist_creates_from_template_patient_signs_by_link_and_it_is_immutable(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->makeBookablePractice(Role::Dentist);
        $this->actAs($practice);
        $patient = $this->makePatient($practice['organization'], 'Potpis Pacijent');

        $create = Livewire::test(CreateTreatmentConsent::class);
        $create->fillForm(['patient_identity_id' => $patient->id, 'template_key' => 'extraction']);
        $create->assertSchemaStateSet(['title' => __('practice.consent.extraction_title')]);
        $create->call('create');
        $create->assertHasNoFormErrors();

        $consent = TreatmentConsent::query()->sole();
        $this->assertSame('pending', $consent->status);
        $this->assertStringContainsString(__('practice.consent.extraction_body'), $consent->body);

        $link = app(TreatmentConsentService::class)->signingLink($consent);
        app(TenantContext::class)->forget();

        $this->get($link)->assertOk()->assertSee($consent->title)->assertDontSee('Potpis Pacijent');
        $this->post($link, ['signer_name' => 'Potpis Pacijent', 'signature' => $this->png(), 'agree' => '1'])->assertRedirect();
        $this->get($link)->assertSee(__('ui.consent_signed'));

        app(TenantContext::class)->set($practice['organization']->id);
        $signed = TreatmentConsent::query()->sole();
        $this->assertSame('signed', $signed->status);
        $this->assertSame(64, strlen((string) $signed->document_hash));
        $this->assertSame('Potpis Pacijent', TreatmentConsentService::signerName($signed));
        $this->assertTrue(DB::table('access_audit_logs')->where('action', 'treatment_consent.signed')->where('resource_id', $signed->id)->exists());

        Livewire::test(ViewTreatmentConsent::class, ['record' => $signed->getRouteKey()])->assertSee((string) $signed->document_hash);

        // Baza odbija svaku izmjenu potpisane saglasnosti.
        $this->expectException(QueryException::class);
        DB::table('treatment_consents')->where('id', $signed->id)->update(['body' => 'promijenjeno']);
    }

    public function test_invalid_signature_is_rejected(): void
    {
        $practice = $this->makeBookablePractice(Role::Dentist);
        $this->actAs($practice);
        $consent = TreatmentConsent::query()->create(['organization_id' => $practice['organization']->id, 'patient_identity_id' => $this->makePatient($practice['organization'], 'X')->id, 'template_key' => 'general', 'title' => 'T', 'body' => 'B', 'status' => 'pending']);
        $link = app(TreatmentConsentService::class)->signingLink($consent);
        app(TenantContext::class)->forget();

        $this->post($link, ['signer_name' => 'Neko Netko', 'signature' => 'data:image/png;base64,AAAA', 'agree' => '1'])->assertSessionHasErrors('signature');

        app(TenantContext::class)->set($practice['organization']->id);
        $this->assertSame('pending', $consent->refresh()->status);
    }

    public function test_blank_canvas_is_not_accepted_as_signature(): void
    {
        $practice = $this->makeBookablePractice(Role::Dentist);
        $this->actAs($practice);
        $consent = TreatmentConsent::query()->create(['organization_id' => $practice['organization']->id, 'patient_identity_id' => $this->makePatient($practice['organization'], 'Y')->id, 'template_key' => 'general', 'title' => 'T', 'body' => 'B', 'status' => 'pending']);
        $img = imagecreatetruecolor(600, 200);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, (int) imagecolorallocatealpha($img, 0, 0, 0, 127));
        ob_start();
        imagepng($img);
        $blank = 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
        $link = app(TreatmentConsentService::class)->signingLink($consent);
        app(TenantContext::class)->forget();

        $this->post($link, ['signer_name' => 'Neko Netko', 'signature' => $blank, 'agree' => '1'])->assertSessionHasErrors('signature');

        app(TenantContext::class)->set($practice['organization']->id);
        $this->assertSame('pending', $consent->refresh()->status);
    }

    public function test_reception_cannot_create_consents(): void
    {
        $practice = $this->makeBookablePractice(Role::Reception);
        $this->actAs($practice);

        $this->assertFalse($practice['user']->can('create', TreatmentConsent::class));
    }
}
