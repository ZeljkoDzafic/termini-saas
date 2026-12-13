<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use App\Domain\Billing\InvoiceService;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\PatientIdentity;
use App\Models\ServiceVariant;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * ADR T-0001 korak 1, ono sto je ostalo: variant_id u javnom JSON API-ju i widgetu, cijena varijante na racunu.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class VariantPublicApiAndInvoiceTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    /**
     * @return array{practice: Practice, short: ServiceVariant, long: ServiceVariant}
     */
    private function variantPractice(): array
    {
        $practice = $this->makeBookablePractice();
        $practice['location']->forceFill([
            'public_listed' => true,
            'public_slug' => 'var-'.bin2hex(random_bytes(4)),
            'booking_min_notice_minutes' => 0,
            'booking_max_advance_days' => 60,
        ])->save();
        $practice['service']->forceFill(['public' => true])->save();
        $short = ServiceVariant::create(['organization_id' => $practice['organization']->id, 'service_id' => $practice['service']->id, 'name' => 'Kratko', 'duration_min' => 30, 'price_amount' => '20.00', 'position' => 1]);
        $long = ServiceVariant::create(['organization_id' => $practice['organization']->id, 'service_id' => $practice['service']->id, 'name' => 'Dugo', 'duration_min' => 90, 'price_amount' => '45.50', 'position' => 2]);
        app(TenantContext::class)->forget();
        Cache::flush();

        return compact('practice', 'short', 'long');
    }

    public function test_slots_api_requires_variant_for_service_with_variants_and_uses_its_duration(): void
    {
        ['practice' => $practice, 'long' => $long] = $this->variantPractice();
        $query = ['location_id' => $practice['location']->id, 'service_id' => $practice['service']->id];

        $this->getJson('/public/slots?'.http_build_query($query))->assertStatus(422)->assertJsonValidationErrors('variant_id');

        $response = $this->getJson('/public/slots?'.http_build_query($query + ['variant_id' => $long->id]))
            ->assertOk()
            ->assertJsonPath('variant_id', $long->id);

        $items = $response->json('items');
        $this->assertIsArray($items);
        $this->assertNotEmpty($items);
        $first = $items[0];
        $this->assertIsArray($first);
        $startsAt = $first['starts_at'] ?? null;
        $endsAt = $first['ends_at'] ?? null;
        $this->assertIsString($startsAt);
        $this->assertIsString($endsAt);
        $this->assertSame(90, (int) CarbonImmutable::parse($startsAt)->diffInMinutes(CarbonImmutable::parse($endsAt)));
    }

    public function test_slots_api_hides_unknown_foreign_and_inactive_variants_behind_the_same_404(): void
    {
        ['practice' => $practice, 'long' => $long] = $this->variantPractice();
        $other = $this->variantPractice();
        $query = ['location_id' => $practice['location']->id, 'service_id' => $practice['service']->id];

        $this->getJson('/public/slots?'.http_build_query($query + ['variant_id' => $other['long']->id]))->assertNotFound();
        $this->getJson('/public/slots?'.http_build_query($query + ['variant_id' => '00000000-0000-4000-8000-000000000000']))->assertNotFound();

        app(TenantContext::class)->set($practice['organization']->id);
        $long->forceFill(['active' => false])->save();
        app(TenantContext::class)->forget();
        $this->getJson('/public/slots?'.http_build_query($query + ['variant_id' => $long->id]))->assertNotFound();
    }

    public function test_slots_api_rejects_variant_for_service_without_variants(): void
    {
        $practice = $this->makeBookablePractice();
        $practice['location']->forceFill(['public_listed' => true, 'public_slug' => 'nov-'.bin2hex(random_bytes(4))])->save();
        $practice['service']->forceFill(['public' => true])->save();
        app(TenantContext::class)->forget();

        $query = ['location_id' => $practice['location']->id, 'service_id' => $practice['service']->id];
        $this->getJson('/public/slots?'.http_build_query($query))->assertOk();
        $this->getJson('/public/slots?'.http_build_query($query + ['variant_id' => '00000000-0000-4000-8000-000000000000']))->assertNotFound();
    }

    public function test_widget_lists_variants_with_price_duration_and_variant_links(): void
    {
        ['practice' => $practice, 'short' => $short] = $this->variantPractice();

        $response = $this->getJson('/public/widget/'.$practice['location']->public_slug)->assertOk();

        $this->assertSame('Kratko', $response->json('services.0.variants.0.name'));
        $this->assertSame(30, $response->json('services.0.variants.0.duration_min'));
        $this->assertSame($short->id, $response->json('services.0.variants.0.id'));
        $price = $response->json('services.0.variants.0.price');
        $this->assertIsString($price);
        $this->assertStringContainsString('20,00', $price);
        $this->assertSame([], $response->json('services.0.times'));
        $link = $response->json('services.0.variants.0.times.0.url');
        $this->assertIsString($link);
        $this->assertStringContainsString('varijanta='.$short->id, $link);
    }

    public function test_variant_price_goes_on_the_invoice(): void
    {
        ['practice' => $practice, 'long' => $long] = $this->variantPractice();
        app(TenantContext::class)->set($practice['organization']->id);
        $patient = PatientIdentity::create([]);
        $start = $this->tomorrowAt('10:00');

        $appointment = Appointment::create([
            'organization_id' => $practice['organization']->id,
            'location_id' => $practice['location']->id,
            'provider_id' => $practice['provider']->id,
            'service_id' => $practice['service']->id,
            'service_variant_id' => $long->id,
            'patient_identity_id' => $patient->id,
            'slot' => new TimeRange($start, $start->addMinutes(90)),
            'status' => AppointmentStatus::Completed,
        ]);

        $this->assertSame('45.50', InvoiceService::variantAmount($practice['organization'], $appointment));
        $invoice = app(InvoiceService::class)->issue($practice['organization'], $patient, $appointment, []);
        $this->assertSame('45.50', (string) $invoice->total_amount);
    }

    public function test_appointment_without_variant_keeps_price_items_only(): void
    {
        $practice = $this->makeBookablePractice();
        app(TenantContext::class)->set($practice['organization']->id);
        $patient = PatientIdentity::create([]);
        $start = $this->tomorrowAt('10:00');
        $appointment = Appointment::create([
            'organization_id' => $practice['organization']->id,
            'location_id' => $practice['location']->id,
            'provider_id' => $practice['provider']->id,
            'service_id' => $practice['service']->id,
            'patient_identity_id' => $patient->id,
            'slot' => new TimeRange($start, $start->addMinutes(30)),
            'status' => AppointmentStatus::Completed,
        ]);

        $this->assertSame('0.00', InvoiceService::variantAmount($practice['organization'], $appointment));
        $this->assertSame('0.00', InvoiceService::variantAmount($practice['organization'], null));
    }
}
