<?php

declare(strict_types=1);

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Lab\LabOrderService;
use App\Filament\Practice\Resources\LabOrders\Pages\CreateLabOrder;
use App\Filament\Practice\Resources\LabOrders\Pages\ViewLabOrder;
use App\Models\LabOrder;
use App\Models\PracticeRelationship;
use App\Models\TreatmentConsent;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\ReadAuditAggregator;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 002 PX-18 — nalog laboratoriji: link bez imena pacijenta, laboratorija javlja cijenu i
 * status, ordinacija zatvara nalog.
 */
final class LabOrderTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    public function test_dentist_creates_order_and_lab_updates_it_without_seeing_patient_name(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->makeBookablePractice(Role::Dentist);
        $this->actAs($practice);
        $patient = $this->makePatient($practice['organization'], 'Tajno Ime');

        $create = Livewire::test(CreateLabOrder::class);
        $create->fillForm(['patient_identity_id' => $patient->id, 'lab_name' => 'Zubni laboratorij Dent', 'work_type' => 'crown', 'teeth' => '26', 'shade' => 'A2', 'instructions' => 'Cirkonij']);
        $create->call('create');
        $create->assertHasNoFormErrors();

        $order = LabOrder::query()->sole();
        $this->assertSame('sent', $order->status);
        $link = app(LabOrderService::class)->labLink($order);
        app(TenantContext::class)->forget();

        $this->get($link)->assertOk()->assertSee('T.I.')->assertSee('A2')->assertDontSee('Tajno Ime');
        $this->post($link, ['status' => 'ready', 'lab_price' => '120', 'lab_note' => 'Gotovo u petak'])->assertRedirect();

        app(TenantContext::class)->set($practice['organization']->id);
        $order->refresh();
        $this->assertSame('ready', $order->status);
        $this->assertSame('120.00', (string) $order->lab_price);
        $this->assertTrue(DB::table('access_audit_logs')->where('action', 'lab_order.lab_updated')->where('resource_id', $order->id)->exists());

        $view = Livewire::test(ViewLabOrder::class, ['record' => $order->getRouteKey()]);
        $view->callAction('delivered');
        $this->assertSame('delivered', $order->refresh()->status);

        // Zatvoren nalog laboratorija vise ne mijenja.
        app(TenantContext::class)->forget();
        $this->post($link, ['status' => 'in_progress'])->assertSessionHasErrors('status');
    }

    public function test_lab_cannot_set_delivered_or_cancelled(): void
    {
        $practice = $this->makeBookablePractice(Role::Dentist);
        $this->actAs($practice);
        $order = LabOrder::query()->create(['organization_id' => $practice['organization']->id, 'patient_identity_id' => $this->makePatient($practice['organization'], 'X')->id, 'lab_name' => 'L', 'work_type' => 'crown']);
        $link = app(LabOrderService::class)->labLink($order);
        app(TenantContext::class)->forget();

        $this->post($link, ['status' => 'delivered'])->assertSessionHasErrors('status');
    }

    public function test_record_access_requires_active_care_relationship_and_reads_are_audited(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->makeBookablePractice(Role::Dentist);
        $this->actAs($practice);
        $patient = $this->makePatient($practice['organization'], 'Bivsi Pacijent');
        $order = LabOrder::query()->create(['organization_id' => $practice['organization']->id, 'patient_identity_id' => $patient->id, 'lab_name' => 'L', 'work_type' => 'crown']);
        $consent = TreatmentConsent::query()->create(['organization_id' => $practice['organization']->id, 'patient_identity_id' => $patient->id, 'template_key' => 'general', 'title' => 'T', 'body' => 'B', 'status' => 'pending']);

        $this->assertTrue($practice['user']->can('view', $order));

        PracticeRelationship::query()->where('patient_identity_id', $patient->id)->update(['status' => 'ended']);
        $order->refresh();
        $consent->refresh();

        $this->assertFalse($practice['user']->can('view', $order));
        $this->assertFalse($practice['user']->can('update', $order));
        $this->assertFalse($practice['user']->can('view', $consent));

        PracticeRelationship::query()->where('patient_identity_id', $patient->id)->update(['status' => 'active']);
        LabOrder::query()->whereKey($order->id)->first();
        $logger = app(AuditLogger::class);
        app(ReadAuditAggregator::class)->flushInto($logger);
        $logger->flush();
        $this->assertTrue(DB::table('access_audit_logs')->where('action', 'read')->where('resource_type', 'LabOrder')->exists());
    }
}
