<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Livewire\Public\BookAppointment;
use App\Models\MarketingConsent;
use App\Models\PresetForm;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Klijent sam daje marketinski pristanak na formi za zakazivanje: nikad unaprijed oznacen, upisuje se samo
 * uz izricitu oznaku, izvor `online_booking`, uz audit, i samo kod biznisa kod kojeg zakazuje.
 */
final class BookingMarketingConsentTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    public function test_marketing_checkbox_is_off_by_default_and_nothing_is_recorded_without_it(): void
    {
        $component = $this->book(marketing: false);
        $component->assertSet('marketing', false);

        $this->assertSame(0, $this->consentCount());
    }

    public function test_ticking_the_box_records_consent_for_both_purposes_with_online_booking_source(): void
    {
        $this->book(marketing: true);

        app(TenantContext::class)->set($this->organizationId);
        $consents = MarketingConsent::query()->active()->get();
        $this->assertEqualsCanonicalizing(['birthday_greeting', 'recall'], $consents->pluck('purpose')->all());
        $this->assertSame([MarketingConsent::SOURCE_ONLINE_BOOKING], $consents->pluck('source')->unique()->values()->all());
        $this->assertDatabaseHas('access_audit_logs', ['action' => 'marketing_consent.grant', 'resource_type' => 'marketing_consents']);
    }

    public function test_confirmation_links_the_preset_intake_form_only_when_the_business_has_one(): void
    {
        $this->book(marketing: false)->assertDontSee(__('portal_self.booking_intake_link'));

        $this->book(marketing: false, withIntakeForm: true)->assertSee(__('portal_self.booking_intake_link'));
    }

    private string $organizationId = '';

    private function consentCount(): int
    {
        app(TenantContext::class)->set($this->organizationId);

        return MarketingConsent::query()->count();
    }

    private function book(bool $marketing, bool $withIntakeForm = false): Testable
    {
        $practice = $this->makeBookablePractice();

        if ($withIntakeForm) {
            PresetForm::create(['organization_id' => $practice['organization']->id, 'preset_key' => 'physio', 'form_key' => 'intake', 'definition' => ['title' => 'Prva posjeta', 'fields' => [['code' => 'visit_reason', 'label' => 'Razlog', 'type' => 'text']]]]);
        }

        $practice['location']->forceFill(['public_listed' => true, 'public_slug' => 'mk-'.strtolower(Str::random(10))])->save();
        $practice['service']->forceFill(['public' => true])->save();
        $this->organizationId = $practice['organization']->id;
        app(TenantContext::class)->forget();
        RateLimiter::clear('public-booking|127.0.0.1');
        $start = $this->tomorrowAt('10:00');

        return Livewire::test(BookAppointment::class, ['slug' => $practice['location']->public_slug])
            ->call('chooseService', $practice['service']->id)
            ->call('chooseDate', $start->toDateString())
            ->call('chooseSlot', $practice['provider']->id.'|'.CarbonImmutable::instance($start)->utc()->toIso8601String())
            ->set('name', 'Gost Pristanak')
            ->set('phone', '+387 61 000 111')
            ->set('privacy', true)
            ->set('marketing', $marketing)
            ->call('submit');
    }
}
