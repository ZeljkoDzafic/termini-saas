<?php

declare(strict_types=1);

namespace Tests\Feature\Presets;

use App\Domain\Presets\PresetArr;
use App\Livewire\Onboarding\PracticeSignup;
use App\Mail\SignupMail;
use App\Models\Location;
use App\Models\LocationOpeningHour;
use App\Models\MessageTemplate;
use App\Models\OrganizationMembership;
use App\Models\PresetApplication;
use App\Models\Service;
use App\Models\ServicePackage;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Spec 005: korak "Odaberi djelatnost" u samoprijavi biznisa; preset se primjenjuje tek po potvrdi emaila.
 */
final class PresetSignupTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        RateLimiter::clear('signup:127.0.0.1');
    }

    private function signup(string $preset): string
    {
        $email = 'preset-'.Str::random(6).'@test.test';
        $token = null;

        $form = Livewire::test(PracticeSignup::class);
        $form->assertSee(__('presets.ui.pick_heading'));
        $form->assertSee(__('presets.salon.name'));
        $form->set('practice_name', 'Salon Test')
            ->set('city', 'Sarajevo')
            ->set('country_code', 'BA')
            ->set('owner_name', 'Amina Hodžić')
            ->set('email', $email)
            ->set('password', str_repeat('ab', 6).'1')
            ->set('is_dentist', false)
            ->set('terms', true)
            ->set('preset', $preset)
            ->call('submit')
            ->assertHasNoErrors();

        Mail::assertSent(SignupMail::class, function (SignupMail $mail) use (&$token): bool {
            preg_match('#/registracija/potvrda/([A-Za-z0-9]+)#', (string) $mail->url, $m);
            $token = $m[1] ?? null;

            return $token !== null;
        });

        $this->post('/registracija/potvrda/'.$token)->assertRedirect('/practice');

        $user = User::query()->where('email', $email)->sole();

        return OrganizationMembership::query()->where('user_id', $user->id)->sole()->organization_id;
    }

    public function test_chosen_preset_is_applied_after_email_confirmation_with_plan_limits(): void
    {
        $orgId = $this->signup('salon');

        app(TenantContext::class)->runFor($orgId, function (): void {
            $this->assertSame(27, Service::query()->where('preset_key', 'like', 'salon:%')->count());
            $this->assertGreaterThan(0, MessageTemplate::query()->count());
            // Start plan nema depozit ni pakete: preset je primijenjen djelimicno.
            $this->assertSame(0, ServicePackage::query()->count());
            $this->assertSame('none', Service::query()->where('preset_key', 'salon:makeup_bridal')->firstOrFail()->deposit_type->value);
            $location = Location::query()->sole();
            $this->assertSame(120, $location->booking_min_notice_minutes);
            $this->assertSame(6, LocationOpeningHour::query()->where('location_id', $location->id)->count());
            $application = PresetApplication::query()->sole();
            $this->assertSame('salon', $application->preset_key);
            $this->assertContains('plan_feature:packages', PresetArr::strings($application->summary, 'skipped'));
        });
    }

    public function test_signup_without_or_with_unknown_preset_creates_a_clean_business(): void
    {
        $orgId = $this->signup('');

        app(TenantContext::class)->runFor($orgId, function (): void {
            $this->assertSame(0, Service::query()->count());
            $this->assertSame(0, PresetApplication::query()->count());
        });

        $form = Livewire::test(PracticeSignup::class);
        $form->set('practice_name', 'Salon Test')
            ->set('city', 'Sarajevo')
            ->set('owner_name', 'Amina Hodžić')
            ->set('email', 'x-'.Str::random(5).'@test.test')
            ->set('password', str_repeat('ab', 6).'1')
            ->set('terms', true)
            ->set('preset', 'nepostoji')
            ->call('submit');
        $form->assertHasErrors(['preset']);
    }
}
