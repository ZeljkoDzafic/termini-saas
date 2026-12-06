<?php

declare(strict_types=1);

namespace Tests\Feature\Authorization\Support;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Models\Allergy;
use App\Models\Appointment;
use App\Models\ClinicalNote;
use App\Models\Condition;
use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\EmergencyDutyShift;
use App\Models\Encounter;
use App\Models\EngagementSchedule;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\Invoice;
use App\Models\InvoiceInstallment;
use App\Models\LabOrder;
use App\Models\Location;
use App\Models\LocationClosure;
use App\Models\LocationLanguage;
use App\Models\LocationOpeningHour;
use App\Models\Medication;
use App\Models\NotificationLog;
use App\Models\Observation;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIdentity;
use App\Models\PatientIntake;
use App\Models\Payment;
use App\Models\PracticeInvitation;
use App\Models\PracticeMedia;
use App\Models\PracticeNotice;
use App\Models\PracticeRelationship;
use App\Models\PracticeTeamMember;
use App\Models\PriceItem;
use App\Models\Procedure;
use App\Models\Provider;
use App\Models\ProviderAbsence;
use App\Models\ProviderEngagement;
use App\Models\PublicProfile;
use App\Models\Resource;
use App\Models\ResourceBlock;
use App\Models\Review;
use App\Models\Service;
use App\Models\SponsoredCampaign;
use App\Models\StaffInvitation;
use App\Models\Subscription;
use App\Models\ToothEvent;
use App\Models\TreatmentConsent;
use App\Models\TreatmentPlan;
use App\Models\TriageAssessment;
use App\Models\WaitlistEntry;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Pomocna fabrika za Zadatak 1 (tests/Feature/Authorization/TenantIsolationTest): pravi TACNO
 * jedan validan red modela M za datu organizaciju, uz minimalne obavezne FK zavisnosti (Location,
 * PatientIdentity, Provider, Service, ...), keširane po organizaciji tako da dvije uzastopne
 * kreacije istog "roditelja" (npr. Location) za istu organizaciju vracaju isti red.
 *
 * Napomena: create() NE zahtijeva TenantContext — Eloquent::save()/performInsert() koristi
 * newModelQuery() koji NE primjenjuje global scope (za razliku od newQuery() koji ga
 * primjenjuje), pa BelongsToTenant scope ne smeta pri pisanju (vidi i tests/Feature/Tenancy/TenantScopeTest
 * koji radi isto — Location::create() prije nego je TenantContext uopste postavljen).
 */
final class TenantOwnedRowFactory
{
    /** @var array<string, array<string, Model>> */
    private array $cache = [];

    /**
     * @param  class-string<Model>  $modelClass
     */
    public function create(string $modelClass, string $organizationId): Model
    {
        return match ($modelClass) {
            Allergy::class => Allergy::create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
                'substance_text' => 'Penicilin',
            ]),
            Appointment::class => Appointment::create([
                'organization_id' => $organizationId,
                'location_id' => $this->location($organizationId)->id,
                'slot' => $this->slot(),
            ]),
            ClinicalNote::class => ClinicalNote::create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
                'note_type' => 'progress',
                'content_enc' => EncryptedBinary::encrypt('fixture note content'),
            ]),
            Condition::class => Condition::create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
                'condition_text' => 'Gingivitis',
            ]),
            Document::class => $this->document($organizationId),
            DocumentLink::class => DocumentLink::create([
                'organization_id' => $organizationId,
                'document_id' => $this->document($organizationId)->id,
                'linked_type' => 'encounter',
                // Polimorfna referenca bez FK (schema.sql sekcija 10) — bilo koji uuid je validan.
                'linked_id' => (string) Str::uuid(),
            ]),
            EmergencyDutyShift::class => EmergencyDutyShift::create([
                'organization_id' => $organizationId,
                'location_id' => $this->location($organizationId)->id,
                'slot' => $this->slot(),
            ]),
            Encounter::class => $this->encounter($organizationId),
            EngagementSchedule::class => EngagementSchedule::create([
                'organization_id' => $organizationId,
                'engagement_id' => $this->providerEngagement($organizationId)->id,
                'weekday' => 1,
                'starts_at' => '08:00:00',
                'ends_at' => '16:00:00',
            ]),
            Invoice::class => $this->invoice($organizationId),
            InventoryItem::class => $this->inventoryItem($organizationId),
            InventoryMovement::class => InventoryMovement::create([
                'organization_id' => $organizationId,
                'item_id' => $this->inventoryItem($organizationId)->id,
                'type' => 'receipt',
                'quantity' => '5.00',
                'balance_after' => '5.00',
            ]),
            PracticeTeamMember::class => $this->teamMember($organizationId),
            PracticeMedia::class => PracticeMedia::create([
                'organization_id' => $organizationId,
                'location_id' => $this->location($organizationId)->id,
                'kind' => 'team',
                'team_member_id' => $this->teamMember($organizationId)->id,
                'object_key' => 'organizations/'.$organizationId.'/public/test.jpg',
                'mime_type' => 'image/jpeg',
                'width' => 10,
                'height' => 10,
            ]),
            StaffInvitation::class => StaffInvitation::create([
                'organization_id' => $organizationId,
                'email' => 'pozvan@test.test',
                'role' => 'reception',
                'token_hash' => hash('sha256', $organizationId.'-invite'),
                'expires_at' => now()->addDay(),
            ]),
            InvoiceInstallment::class => InvoiceInstallment::create([
                'organization_id' => $organizationId,
                'invoice_id' => $this->invoice($organizationId)->id,
                'sequence' => 1,
                'due_on' => '2027-01-15',
                'amount' => '50.00',
            ]),
            Location::class => $this->location($organizationId),
            LabOrder::class => LabOrder::create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
                'lab_name' => 'Test lab',
                'work_type' => 'crown',
            ]),
            TreatmentConsent::class => TreatmentConsent::create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
                'template_key' => 'general',
                'title' => 'Saglasnost',
                'body' => 'Tekst',
                'status' => 'pending',
            ]),
            PracticeNotice::class => PracticeNotice::create([
                'organization_id' => $organizationId,
                'body' => 'Obavjestenje za test',
                'audience' => 'all',
            ]),
            PatientIntake::class => PatientIntake::create([
                'organization_id' => $organizationId,
                'location_id' => $this->location($organizationId)->id,
                'legal_name_enc' => EncryptedBinary::encrypt('Samoprijava'),
                'status' => 'pending',
            ]),
            LocationClosure::class => LocationClosure::create([
                'organization_id' => $organizationId,
                'location_id' => $this->location($organizationId)->id,
                'closure_type' => 'renovation',
                'period' => $this->slot(),
            ]),
            LocationLanguage::class => LocationLanguage::create([
                'organization_id' => $organizationId,
                'location_id' => $this->location($organizationId)->id,
                'language_code' => 'bs',
            ]),
            LocationOpeningHour::class => LocationOpeningHour::create([
                'organization_id' => $organizationId,
                'location_id' => $this->location($organizationId)->id,
                'weekday' => 1,
            ]),
            Medication::class => Medication::create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
                'medication_text' => 'Ibuprofen 400mg',
            ]),
            NotificationLog::class => NotificationLog::create([
                'organization_id' => $organizationId,
                'channel' => 'sms',
                'template_key' => 'appointment_reminder',
            ]),
            Observation::class => Observation::create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
            ]),
            OrganizationPatientRecord::class => OrganizationPatientRecord::create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
            ]),
            Payment::class => Payment::create([
                'organization_id' => $organizationId,
                'invoice_id' => $this->invoice($organizationId)->id,
                'amount' => 42,
                'method' => 'cash',
            ]),
            PracticeRelationship::class => PracticeRelationship::create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
                'status' => 'active',
            ]),
            PracticeInvitation::class => PracticeInvitation::create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
                'token_hash' => EncryptedBinary::deterministicHash(Str::random(32)),
                'expires_at' => CarbonImmutable::now()->addDay(),
            ]),
            PriceItem::class => PriceItem::create([
                'organization_id' => $organizationId,
                'name' => 'Pregled',
                // estimate_after_exam izbjegava CHECK koji zahtijeva amount_min/max za fixed/range.
                'price_type' => 'estimate_after_exam',
            ]),
            Procedure::class => Procedure::create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
                'procedure_text' => 'Plombiranje',
            ]),
            ProviderAbsence::class => ProviderAbsence::create([
                'organization_id' => $organizationId,
                'provider_id' => $this->provider($organizationId)->id,
                'absence_type' => 'sick',
                'slot' => $this->slot(),
            ]),
            ProviderEngagement::class => $this->providerEngagement($organizationId),
            PublicProfile::class => PublicProfile::create([
                'organization_id' => $organizationId,
            ]),
            Resource::class => $this->resource($organizationId),
            ResourceBlock::class => ResourceBlock::create([
                'organization_id' => $organizationId,
                'resource_id' => $this->resource($organizationId)->id,
                'slot' => $this->slot(),
            ]),
            Review::class => Review::create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
                'appointment_id' => $this->appointment($organizationId)->id,
                'rating' => 5,
            ]),
            Service::class => $this->service($organizationId),
            SponsoredCampaign::class => SponsoredCampaign::create([
                'organization_id' => $organizationId,
                'period' => $this->slot(),
            ]),
            Subscription::class => Subscription::create([
                'organization_id' => $organizationId,
                'plan_code' => 'basic',
            ]),
            ToothEvent::class => ToothEvent::create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
                'dentition' => 'permanent',
                'tooth_code' => '11',
                'event_type' => 'caries',
            ]),
            TreatmentPlan::class => TreatmentPlan::create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
                'title' => 'Plan terapije',
            ]),
            TriageAssessment::class => TriageAssessment::create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
                'output' => ['urgency' => 'low'],
                'urgency' => 'low',
            ]),
            WaitlistEntry::class => WaitlistEntry::create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
                'service_id' => $this->service($organizationId)->id,
            ]),
            default => throw new InvalidArgumentException(sprintf(
                '%s nema registrovanu fixture definiciju u %s — dodaj granu u create() (novi tenant-owned model).',
                $modelClass,
                self::class,
            )),
        };
    }

    private function location(string $organizationId): Location
    {
        /** @var Location */
        return $this->cache[$organizationId]['location'] ??= Location::create([
            'organization_id' => $organizationId,
            'name' => 'Test lokacija',
        ]);
    }

    private function patientIdentity(string $organizationId): PatientIdentity
    {
        /** @var PatientIdentity */
        return $this->cache[$organizationId]['patient'] ??= PatientIdentity::create([]);
    }

    private function provider(string $organizationId): Provider
    {
        /** @var Provider */
        return $this->cache[$organizationId]['provider'] ??= Provider::create([
            'display_name' => 'Dr. Test',
        ]);
    }

    private function providerEngagement(string $organizationId): ProviderEngagement
    {
        /** @var ProviderEngagement */
        return $this->cache[$organizationId]['engagement'] ??= ProviderEngagement::create([
            'provider_id' => $this->provider($organizationId)->id,
            'organization_id' => $organizationId,
            'relationship_type' => 'employed',
            'starts_on' => CarbonImmutable::now()->toDateString(),
        ]);
    }

    private function service(string $organizationId): Service
    {
        /** @var Service */
        return $this->cache[$organizationId]['service'] ??= Service::create([
            'organization_id' => $organizationId,
            'name' => 'Pregled',
            'category' => 'general',
            'duration_min' => 30,
            'booking_mode' => 'direct',
        ]);
    }

    private function resource(string $organizationId): Resource
    {
        /** @var resource */
        return $this->cache[$organizationId]['resource'] ??= Resource::create([
            'organization_id' => $organizationId,
            'location_id' => $this->location($organizationId)->id,
            'resource_type' => 'chair',
            'name' => 'Stolica 1',
        ]);
    }

    private function encounter(string $organizationId): Encounter
    {
        /** @var Encounter */
        return $this->cache[$organizationId]['encounter'] ??= Encounter::create([
            'organization_id' => $organizationId,
            'patient_identity_id' => $this->patientIdentity($organizationId)->id,
            'provider_id' => $this->provider($organizationId)->id,
            'started_at' => CarbonImmutable::now(),
        ]);
    }

    private function invoice(string $organizationId): Invoice
    {
        /** @var Invoice */
        return $this->cache[$organizationId]['invoice'] ??= Invoice::create([
            'organization_id' => $organizationId,
            'patient_identity_id' => $this->patientIdentity($organizationId)->id,
        ]);
    }

    private function inventoryItem(string $organizationId): InventoryItem
    {
        /** @var InventoryItem */
        return $this->cache[$organizationId]['inventory_item'] ??= InventoryItem::create([
            'organization_id' => $organizationId,
            'name' => 'Rukavice M',
        ]);
    }

    private function teamMember(string $organizationId): PracticeTeamMember
    {
        /** @var PracticeTeamMember */
        return $this->cache[$organizationId]['team_member'] ??= PracticeTeamMember::create([
            'organization_id' => $organizationId,
            'location_id' => $this->location($organizationId)->id,
            'display_name' => 'Sestra Test',
            'role' => 'dental_nurse',
        ]);
    }

    private function appointment(string $organizationId): Appointment
    {
        /** @var Appointment */
        return $this->cache[$organizationId]['appointment'] ??= Appointment::create([
            'organization_id' => $organizationId,
            'location_id' => $this->location($organizationId)->id,
            'slot' => $this->slot(),
        ]);
    }

    private function document(string $organizationId): Document
    {
        /** @var Document */
        return $this->cache[$organizationId]['document'] ??= Document::create([
            'organization_id' => $organizationId,
            'patient_identity_id' => $this->patientIdentity($organizationId)->id,
            'object_key' => 'fixtures/'.Str::uuid(),
            'filename' => 'nalaz.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
            'sha256' => str_repeat('a', 64),
        ]);
    }

    private function slot(): TimeRange
    {
        $start = CarbonImmutable::now()->addDay();

        return new TimeRange($start, $start->addHour());
    }
}
