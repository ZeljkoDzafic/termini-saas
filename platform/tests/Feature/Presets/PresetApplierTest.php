<?php

declare(strict_types=1);

namespace Tests\Feature\Presets;

use App\Domain\Billing\SubscriptionService;
use App\Domain\Presets\PresetApplier;
use App\Domain\Presets\PresetArr;
use App\Domain\Presets\PresetException;
use App\Domain\Presets\PresetPlanItem;
use App\Domain\Presets\PresetRegistry;
use App\Domain\Presets\PresetSection;
use App\Domain\Presets\PresetSelection;
use App\Models\ClientTag;
use App\Models\Location;
use App\Models\LocationOpeningHour;
use App\Models\MessageTemplate;
use App\Models\Organization;
use App\Models\PresetApplication;
use App\Models\PresetFlag;
use App\Models\PriceItem;
use App\Models\Resource;
use App\Models\Service;
use App\Models\ServicePackage;
use App\Models\ServicePhase;
use App\Models\User;
use App\Models\VoucherTemplate;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * Spec 005: primjena preseta je idempotentna, transakciona, poštuje plan i tenant izolaciju.
 */
final class PresetApplierTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    private function applier(): PresetApplier
    {
        return app(PresetApplier::class);
    }

    /**
     * @return array{0: Organization, 1: Location}
     */
    private function business(?string $plan = null, string $country = 'BA', ?string $currency = null): array
    {
        $organization = $this->makeOrganization(['country_code' => $country]);

        if ($currency !== null) {
            $organization->forceFill(['default_currency' => $currency])->save();
        }

        if ($plan !== null) {
            app(SubscriptionService::class)->startTrial($organization, $plan);
        }

        $location = $this->makeLocation($organization, ['name' => 'Glavna']);

        return [$organization, $location];
    }

    /**
     * @return array<string, int>
     */
    private function counts(string $organizationId): array
    {
        return app(TenantContext::class)->runFor($organizationId, fn (): array => [
            'services' => Service::query()->count(),
            'prices' => PriceItem::query()->count(),
            'resources' => Resource::query()->count(),
            'messages' => MessageTemplate::query()->count(),
            'tags' => ClientTag::query()->count(),
            'packages' => ServicePackage::query()->count(),
            'hours' => LocationOpeningHour::query()->count(),
            'applications' => PresetApplication::query()->count(),
        ]);
    }

    public function test_dry_run_writes_nothing_and_lists_what_would_be_created(): void
    {
        [$org] = $this->business('pro');

        $plan = $this->applier()->plan($org->id, 'nails', PresetSelection::all());

        $this->assertGreaterThan(10, count($plan->creates()));
        $this->assertSame(array_fill_keys(array_keys($this->counts($org->id)), 0), $this->counts($org->id));
    }

    public function test_apply_creates_everything_and_second_apply_is_idempotent(): void
    {
        [$org, $location] = $this->business('pro');

        $first = $this->applier()->apply($org->id, 'nails', PresetSelection::all('bs'));
        $after = $this->counts($org->id);

        $this->assertSame(9, $after['services']);
        $this->assertSame(9, $after['prices']);
        $this->assertSame(4, $after['resources']);
        $this->assertSame(5, $after['messages']);
        $this->assertSame(4, $after['tags']);
        $this->assertSame(1, $after['packages']);
        $this->assertSame(6, $after['hours']);
        $this->assertGreaterThan(0, $first->counts()['create']);

        $second = $this->applier()->apply($org->id, 'nails', PresetSelection::all('bs'));
        $this->assertSame(0, $second->counts()['create']);
        $this->assertSame([...$after, 'applications' => 2], $this->counts($org->id));

        app(TenantContext::class)->runFor($org->id, function () use ($location): void {
            $fresh = Location::query()->findOrFail($location->id);
            $this->assertSame(180, $fresh->booking_min_notice_minutes);
            $this->assertSame(45, $fresh->booking_max_advance_days);
            $this->assertSame(12, $fresh->patient_cancel_notice_hours);
            $this->assertNotNull(Service::query()->where('preset_key', 'nails:manicure')->first());
        });
    }

    public function test_reapply_does_not_overwrite_owner_edits(): void
    {
        [$org] = $this->business('pro');
        $this->applier()->apply($org->id, 'general', PresetSelection::all('bs'));

        app(TenantContext::class)->runFor($org->id, fn () => Service::query()->where('preset_key', 'general:consultation')->update(['name' => 'Moja konsultacija', 'duration_min' => 40]));

        $this->applier()->apply($org->id, 'general', PresetSelection::all('bs'));

        app(TenantContext::class)->runFor($org->id, function (): void {
            $service = Service::query()->where('preset_key', 'general:consultation')->firstOrFail();
            $this->assertSame('Moja konsultacija', $service->name);
            $this->assertSame(40, $service->duration_min);
            $this->assertSame(3, Service::query()->count());
        });
    }

    public function test_section_and_group_selection_is_respected(): void
    {
        [$org] = $this->business('pro');

        $this->applier()->apply($org->id, 'salon', PresetSelection::of(['services', 'resources'], ['barber'], null, 'bs'));

        app(TenantContext::class)->runFor($org->id, function (): void {
            $this->assertSame(['salon:beard_trim', 'salon:hot_shave', 'salon:mens_cut', 'salon:mens_cut_beard'], Service::query()->orderBy('preset_key')->pluck('preset_key')->all());
            $this->assertSame(3, Resource::query()->count());
            $this->assertSame(0, MessageTemplate::query()->count());
            $this->assertSame(0, ClientTag::query()->count());
        });
    }

    public function test_free_plan_gets_partial_preset_with_clear_reasons(): void
    {
        config(['plans.unsubscribed_plan' => 'free']);
        [$org] = $this->business();

        $plan = $this->applier()->apply($org->id, 'tattoo', PresetSelection::all('bs'));

        $reasons = $plan->skipReasons();
        $this->assertContains('plan_feature:deposits', $reasons);
        $this->assertContains('requires_core:multi_session_design', $reasons);
        $this->assertContains('requires_core:reference_upload', $reasons);

        app(TenantContext::class)->runFor($org->id, function (): void {
            $large = Service::query()->where('preset_key', 'tattoo:tattoo_large')->firstOrFail();
            $this->assertSame('none', $large->deposit_type->value);
            $this->assertSame('indirect', $large->booking_mode->value);
            $this->assertSame('direct', Service::query()->where('preset_key', 'tattoo:piercing_ear')->firstOrFail()->booking_mode->value);
            $this->assertNull(Service::query()->where('preset_key', 'tattoo:tattoo_multi_session')->first());
        });

        $salon = $this->applier()->apply($org->id, 'salon', PresetSelection::all('bs'));
        $this->assertContains('plan_feature:packages', $salon->skipReasons());
        $this->assertSame(0, $this->counts($org->id)['packages']);
    }

    public function test_paid_plan_gets_required_deposit_and_packages(): void
    {
        [$org] = $this->business('pro');

        $this->applier()->apply($org->id, 'tattoo', PresetSelection::all('bs'));
        $this->applier()->apply($org->id, 'physio', PresetSelection::all('bs'));

        app(TenantContext::class)->runFor($org->id, function (): void {
            $large = Service::query()->where('preset_key', 'tattoo:tattoo_large')->firstOrFail();
            $this->assertSame('percent', $large->deposit_type->value);
            $this->assertSame('30.00', $large->deposit_value);
            $this->assertSame('fixed', Service::query()->where('preset_key', 'tattoo:tattoo_small')->firstOrFail()->deposit_type->value);
            $this->assertSame(3, ServicePackage::query()->where('preset_key', 'like', 'physio:%')->count());
            $package = ServicePackage::query()->where('preset_key', 'physio:therapy_10')->firstOrFail();
            $this->assertSame(10, $package->sessions);
            $this->assertSame(Service::query()->where('preset_key', 'physio:therapy_45')->value('id'), $package->service_id);
            $this->assertNotNull(Service::query()->where('preset_key', 'tattoo:tattoo_small')->value('aftercare_instructions'));
        });
    }

    public function test_voucher_amounts_become_templates_on_plans_with_vouchers(): void
    {
        [$pro] = $this->business('pro');
        config(['plans.unsubscribed_plan' => 'free']);
        [$free] = $this->business();

        $this->applier()->apply($pro->id, 'salon', PresetSelection::all('bs'));
        $again = $this->applier()->apply($pro->id, 'salon', PresetSelection::all('bs'));
        $freePlan = $this->applier()->apply($free->id, 'salon', PresetSelection::all('bs'));

        app(TenantContext::class)->runFor($pro->id, function (): void {
            $this->assertSame([30.0, 50.0, 100.0], VoucherTemplate::query()->orderBy('amount')->get()->map(fn (VoucherTemplate $t): float => (float) $t->amount)->all());
            $this->assertSame('Poklon bon 30 BAM', VoucherTemplate::query()->where('preset_key', 'salon:30')->firstOrFail()->name);
        });
        $this->assertSame(0, $again->counts()['create']);

        app(TenantContext::class)->runFor($free->id, fn () => $this->assertSame(0, VoucherTemplate::query()->count()));
        $this->assertContains('plan_feature', array_map(fn (PresetPlanItem $i): ?string => $i->reason, $freePlan->skipped()));
    }

    public function test_unsupported_capabilities_are_skipped_until_core_supports_them(): void
    {
        [$org] = $this->business('pro');
        $plan = $this->applier()->plan($org->id, 'massage_spa', PresetSelection::all('bs'));
        $skipped = array_map(static fn (PresetPlanItem $i): string => $i->code, $plan->skipped());
        $this->assertContains('couples_60', $skipped);
        $this->assertContains('couples_room_1', $skipped);

        config(['business_presets.supported_capabilities' => ['multi_resource_booking']]);
        $plan = $this->applier()->plan($org->id, 'massage_spa', PresetSelection::all('bs'));
        $this->assertSame([], array_values(array_filter($plan->skipped(), static fn (PresetPlanItem $i): bool => $i->code === 'couples_60')));
    }

    public function test_prices_are_converted_to_the_business_currency(): void
    {
        [$org] = $this->business('pro', 'RS', 'RSD');
        $this->applier()->apply($org->id, 'nails', PresetSelection::of(['services'], null, null, 'sr'));

        app(TenantContext::class)->runFor($org->id, function (): void {
            $service = Service::query()->where('preset_key', 'nails:manicure')->firstOrFail();
            $price = PriceItem::query()->where('service_id', $service->id)->firstOrFail();
            $this->assertSame('RSD', $price->currency);
            $this->assertSame('1100.00', $price->amount_min);
        });
    }

    public function test_apply_is_isolated_between_tenants(): void
    {
        [$orgA, $locationA] = $this->business('pro');
        [$orgB] = $this->business('pro');

        $this->applier()->apply($orgA->id, 'general', PresetSelection::all('bs'));

        $this->assertSame(0, $this->counts($orgB->id)['services']);
        $this->assertSame(3, $this->counts($orgA->id)['services']);

        // Lokacija tudjeg biznisa se ne moze podmetnuti: tenant-scoped upit je ne nalazi.
        $plan = $this->applier()->plan($orgB->id, 'general', PresetSelection::all('bs', $locationA->id));
        $codes = array_map(static fn (PresetPlanItem $i): string => $i->reason ?? $i->action, array_filter($plan->items, static fn (PresetPlanItem $i): bool => $i->section === PresetSection::Resources));
        $this->assertSame(['no_location'], array_values(array_unique($codes)));

        $this->applier()->apply($orgB->id, 'general', PresetSelection::all('bs', $locationA->id));
        $this->assertSame(0, $this->counts($orgB->id)['resources']);
        $this->assertSame(1, $this->counts($orgA->id)['resources']);

        app(TenantContext::class)->runFor($orgB->id, function (): void {
            $this->assertSame(0, Service::query()->where('preset_key', 'like', 'general:%')->where('organization_id', '!=', app(TenantContext::class)->id())->count());
        });
    }

    public function test_failure_rolls_back_everything(): void
    {
        [$org] = $this->business('pro');
        $created = 0;

        Service::creating(static function () use (&$created): void {
            if (++$created === 3) {
                throw new RuntimeException('boom');
            }
        });

        try {
            $this->applier()->apply($org->id, 'nails', PresetSelection::all('bs'));
            $this->fail('Ocekivan izuzetak.');
        } catch (RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        } finally {
            Service::flushEventListeners();
        }

        $this->assertSame(array_fill_keys(array_keys($this->counts($org->id)), 0), $this->counts($org->id));
    }

    public function test_message_and_tag_name_collisions_are_skipped_not_overwritten(): void
    {
        [$org] = $this->business('pro');
        app(TenantContext::class)->runFor($org->id, function () use ($org): void {
            MessageTemplate::create(['organization_id' => $org->id, 'name' => 'Potvrda termina', 'body' => 'Moj tekst']);
            ClientTag::create(['organization_id' => $org->id, 'name' => 'VIP', 'color' => 'gray']);
        });

        $plan = $this->applier()->apply($org->id, 'general', PresetSelection::all('bs'));

        $this->assertContains('name_taken', $plan->skipReasons());
        app(TenantContext::class)->runFor($org->id, function (): void {
            $this->assertSame('Moj tekst', MessageTemplate::query()->where('name', 'Potvrda termina')->value('body'));
            $this->assertSame(4, MessageTemplate::query()->count());
        });
    }

    public function test_disabled_preset_cannot_be_applied_and_is_hidden(): void
    {
        [$org] = $this->business('pro');
        PresetFlag::create(['preset_key' => 'tutor', 'enabled' => false, 'updated_at' => now()]);
        app(PresetRegistry::class)->forgetFlags();

        $this->assertNotContains('tutor', app(PresetRegistry::class)->enabledBuiltinKeys());
        $this->assertNotContains('tutor', array_column(app(PresetRegistry::class)->catalog('bs'), 'key'));

        try {
            $this->applier()->plan($org->id, 'tutor', PresetSelection::all('bs'));
            $this->fail('Ocekivan PresetException.');
        } catch (PresetException $e) {
            $this->assertSame(PresetException::DISABLED, $e->reason);
        }

        $this->expectException(PresetException::class);
        $this->applier()->plan($org->id, 'nepostojeci', PresetSelection::all('bs'));
    }

    public function test_apply_writes_application_log_and_audit_event(): void
    {
        [$org] = $this->business('pro');
        $user = User::create(['email' => 'owner-'.uniqid().'@example.test', 'password_hash' => bcrypt('secret'), 'locale' => 'bs']);

        $this->applier()->apply($org->id, 'tutor', PresetSelection::all('bs'), $user->id);
        app(AuditLogger::class)->flush();

        app(TenantContext::class)->runFor($org->id, function () use ($user): void {
            $application = PresetApplication::query()->firstOrFail();
            $this->assertSame('tutor', $application->preset_key);
            $this->assertSame($user->id, $application->applied_by_user_id);
            $this->assertContains('services', $application->sections);
            $this->assertSame('client', PresetArr::map($application->summary, 'terminology')['client'] ?? null);
        });

        $this->assertSame(1, DB::table('access_audit_logs')->where('action', 'presets.applied')->where('acting_organization_id', $org->id)->count());
    }

    public function test_salon_services_carry_passive_phases_and_fitness_class_carries_capacity(): void
    {
        [$org] = $this->business('pro');
        $this->applier()->apply($org->id, 'salon', PresetSelection::of(['services'], null, null, 'sr'));
        $this->applier()->apply($org->id, 'fitness', PresetSelection::of(['services'], null, null, 'sr'));

        app(TenantContext::class)->runFor($org->id, function (): void {
            $color = Service::query()->where('preset_key', 'salon:color_root')->firstOrFail();
            $phases = ServicePhase::query()->where('service_id', $color->id)->orderBy('position')->get();

            $this->assertSame(['active', 'passive', 'active'], $phases->pluck('kind')->all());
            $this->assertSame($color->duration_min, array_sum($phases->pluck('duration_min')->all()), 'zbir faza je trajanje usluge');
            $this->assertSame(0, ServicePhase::query()->where('service_id', Service::query()->where('preset_key', 'salon:mens_cut')->value('id'))->count());
            $this->assertSame(12, Service::query()->where('preset_key', 'fitness:group_class')->value('group_capacity'));
        });

        $again = $this->applier()->apply($org->id, 'salon', PresetSelection::of(['services'], null, null, 'sr'));
        $this->assertSame(0, $again->counts()['create'], 'idempotentno, faze se ne dupliraju');
    }
}
