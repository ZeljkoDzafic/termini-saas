<?php

declare(strict_types=1);

namespace Tests\Feature\Authorization\Support;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Models\ApiKey;
use App\Models\Appointment;
use App\Models\AppointmentAttendee;
use App\Models\AppointmentDeposit;
use App\Models\AppointmentSeries;
use App\Models\BookingLink;
use App\Models\BulkMessage;
use App\Models\CalendarConnection;
use App\Models\CalendarEventLink;
use App\Models\CalendarFeedToken;
use App\Models\ClientNote;
use App\Models\ClientPackage;
use App\Models\ClientSegment;
use App\Models\ClientTag;
use App\Models\ClientTagAssignment;
use App\Models\CommissionRule;
use App\Models\CrmSettings;
use App\Models\CustomPreset;
use App\Models\DiningArea;
use App\Models\DiningTable;
use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\EngagementSchedule;
use App\Models\FiscalItemCode;
use App\Models\FiscalOutbox;
use App\Models\FiscalReceipt;
use App\Models\FiscalSetting;
use App\Models\IntakeConsent;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\Invoice;
use App\Models\InvoiceInstallment;
use App\Models\InvoiceLine;
use App\Models\Location;
use App\Models\LocationClosure;
use App\Models\LocationLanguage;
use App\Models\LocationOpeningHour;
use App\Models\LoyaltyLedgerEntry;
use App\Models\MarketingConsent;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\MessageThread;
use App\Models\NotificationLog;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\OrganizationPatientRecord;
use App\Models\PackageRedemption;
use App\Models\PatientIdentity;
use App\Models\PatientIntake;
use App\Models\Payment;
use App\Models\PracticeMedia;
use App\Models\PracticeNotice;
use App\Models\PracticeRelationship;
use App\Models\PracticeTeamMember;
use App\Models\PresetApplication;
use App\Models\PresetForm;
use App\Models\PriceItem;
use App\Models\Provider;
use App\Models\ProviderAbsence;
use App\Models\ProviderEngagement;
use App\Models\PublicProfile;
use App\Models\Resource;
use App\Models\ResourceBlock;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServicePackage;
use App\Models\ServicePhase;
use App\Models\ServiceVariant;
use App\Models\SponsoredCampaign;
use App\Models\StaffInvitation;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\TableAdjacency;
use App\Models\TableDwellRule;
use App\Models\TableGuestKey;
use App\Models\TableReservation;
use App\Models\TableSetting;
use App\Models\TableShift;
use App\Models\TableWaitlistEntry;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherTemplate;
use App\Models\VoucherTransaction;
use App\Models\WaitlistEntry;
use App\Support\Database\Values\TimeRange;
use App\Support\Fiscal\FiscalKind;
use Carbon\CarbonImmutable;
use Database\Factories\PriceItemFactory;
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
            Appointment::class => Appointment::create([
                'organization_id' => $organizationId,
                'location_id' => $this->location($organizationId)->id,
                'slot' => $this->slot(),
            ]),
            AppointmentSeries::class => AppointmentSeries::create([
                'organization_id' => $organizationId,
                'location_id' => $this->location($organizationId)->id,
                'service_id' => $this->service($organizationId)->id,
                'provider_id' => $this->provider($organizationId)->id,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
                'frequency' => 'weekly',
                'starts_at' => CarbonImmutable::now()->addDay(),
                'occurrences' => 4,
            ]),
            AppointmentDeposit::class => AppointmentDeposit::create([
                'organization_id' => $organizationId,
                'appointment_id' => $this->appointment($organizationId)->id,
                'invoice_id' => $this->invoice($organizationId)->id,
                'amount' => '20.00',
                'expires_at' => CarbonImmutable::now()->addHour(),
            ]),
            ClientPackage::class => $this->clientPackage($organizationId),
            PackageRedemption::class => PackageRedemption::create([
                'organization_id' => $organizationId,
                'client_package_id' => $this->clientPackage($organizationId)->id,
                'type' => 'sale',
                'sessions' => 5,
                'balance_after' => 5,
            ]),
            ServicePackage::class => $this->servicePackage($organizationId),
            Voucher::class => $this->voucher($organizationId),
            VoucherTransaction::class => VoucherTransaction::create([
                'organization_id' => $organizationId,
                'voucher_id' => $this->voucher($organizationId)->id,
                'type' => 'issue',
                'amount' => '50.00',
                'balance_after' => '50.00',
            ]),
            Document::class => $this->document($organizationId),
            DocumentLink::class => DocumentLink::create([
                'organization_id' => $organizationId,
                'document_id' => $this->document($organizationId)->id,
                'linked_type' => 'appointment',
                // Polimorfna referenca bez FK (schema.sql sekcija 10) — bilo koji uuid je validan.
                'linked_id' => (string) Str::uuid(),
            ]),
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
            BulkMessage::class => BulkMessage::create([
                'organization_id' => $organizationId,
                'body' => 'Test obavijest',
            ]),
            Message::class => Message::create([
                'organization_id' => $organizationId,
                'thread_id' => $this->messageThread($organizationId)->id,
                'direction' => 'in',
                'body_enc' => EncryptedBinary::encrypt('test'),
            ]),
            MessageTemplate::class => MessageTemplate::create([
                'organization_id' => $organizationId,
                'name' => 'Test sablon',
                'body' => 'Tekst sablona',
            ]),
            MessageThread::class => $this->messageThread($organizationId),
            BookingLink::class => BookingLink::create([
                'organization_id' => $organizationId,
                'location_id' => $this->location($organizationId)->id,
                'code' => Str::lower(Str::random(8)),
                'label' => 'Test link',
            ]),
            CalendarConnection::class => $this->calendarConnection($organizationId),
            CalendarEventLink::class => CalendarEventLink::create([
                'organization_id' => $organizationId,
                'connection_id' => $this->calendarConnection($organizationId)->id,
                'appointment_id' => $this->appointment($organizationId)->id,
                'external_event_id' => 'evt-'.Str::random(6),
            ]),
            CalendarFeedToken::class => CalendarFeedToken::create([
                'organization_id' => $organizationId,
                'provider_id' => $this->provider($organizationId)->id,
                'token_hash' => hash('sha256', Str::random(40)),
                'label' => 'Test feed',
            ]),
            ClientNote::class => ClientNote::create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
                'body_enc' => EncryptedBinary::encrypt('test'),
            ]),
            ClientSegment::class => ClientSegment::create([
                'organization_id' => $organizationId,
                'name' => 'Test segment',
            ]),
            ClientTag::class => ClientTag::create([
                'organization_id' => $organizationId,
                'name' => 'Test oznaka',
            ]),
            ClientTagAssignment::class => ClientTagAssignment::create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
                'tag_id' => ClientTag::create(['organization_id' => $organizationId, 'name' => 'Dodijeljena'])->id,
            ]),
            CrmSettings::class => CrmSettings::create([
                'organization_id' => $organizationId,
            ]),
            LoyaltyLedgerEntry::class => LoyaltyLedgerEntry::create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
                'points' => 5,
                'reason' => 'manual',
            ]),
            NotificationLog::class => NotificationLog::create([
                'organization_id' => $organizationId,
                'channel' => 'sms',
                'template_key' => 'appointment_reminder',
            ]),
            OrganizationMembership::class => OrganizationMembership::create([
                'organization_id' => $organizationId,
                'user_id' => User::create(['email' => 'member-'.Str::uuid().'@example.test'])->id,
                'role' => 'owner_admin',
                'active_from' => CarbonImmutable::now()->toDateString(),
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
            PriceItem::class => PriceItem::create([
                'organization_id' => $organizationId,
                'name' => 'Pregled',
                // estimate_after_exam izbjegava CHECK koji zahtijeva amount_min/max za fixed/range.
                'price_type' => 'estimate_after_exam',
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
            WaitlistEntry::class => WaitlistEntry::create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
                'service_id' => $this->service($organizationId)->id,
            ]),
            CustomPreset::class => CustomPreset::create([
                'organization_id' => $organizationId,
                'preset_key' => 'custom_test',
                'name' => 'Test preset',
                'definition' => ['key' => 'custom_test'],
            ]),
            PresetApplication::class => PresetApplication::create([
                'organization_id' => $organizationId,
                'preset_key' => 'general',
                'applied_at' => now(),
            ]),
            IntakeConsent::class => IntakeConsent::create([
                'organization_id' => $organizationId,
                'patient_intake_id' => $this->create(PatientIntake::class, $organizationId)->getKey(),
                'scope' => 'privacy',
                'consent_version' => 'test-1',
                'text_sha256' => str_repeat('a', 64),
                'locale' => 'bs',
                'granted_at' => now()->utc(),
            ]),
            AppointmentAttendee::class => AppointmentAttendee::create([
                'organization_id' => $organizationId,
                'appointment_id' => $this->appointment($organizationId)->id,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
            ]),
            ServicePhase::class => ServicePhase::create([
                'organization_id' => $organizationId,
                'service_id' => $this->service($organizationId)->id,
                'position' => 0,
                'kind' => 'active',
                'duration_min' => 20,
            ]),
            ServiceVariant::class => ServiceVariant::create([
                'organization_id' => $organizationId,
                'service_id' => $this->service($organizationId)->id,
                'name' => 'Kratko',
                'duration_min' => 30,
                'price_amount' => '15.00',
            ]),
            TableSetting::class => TableSetting::create([
                'location_id' => $this->location($organizationId)->id,
                'organization_id' => $organizationId,
            ]),
            DiningArea::class => $this->diningArea($organizationId),
            DiningTable::class => $this->diningTable($organizationId, 'a'),
            TableAdjacency::class => $this->tableAdjacency($organizationId),
            TableGuestKey::class => TableGuestKey::create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
                'kind' => 'phone',
                'key_hash' => hash('sha256', $organizationId),
                'consent_source' => 'staff_entry',
            ]),
            TableShift::class => TableShift::create([
                'organization_id' => $organizationId,
                'location_id' => $this->location($organizationId)->id,
                'weekday' => 1,
                'name' => 'Rucak',
                'starts_at' => '12:00:00',
                'last_seating_at' => '14:00:00',
                'ends_at' => '16:00:00',
            ]),
            TableDwellRule::class => TableDwellRule::create([
                'organization_id' => $organizationId,
                'location_id' => $this->location($organizationId)->id,
                'party_min' => 1,
                'party_max' => 4,
                'duration_min' => 90,
            ]),
            TableReservation::class => TableReservation::create([
                'appointment_id' => $this->appointment($organizationId)->id,
                'organization_id' => $organizationId,
                'location_id' => $this->location($organizationId)->id,
                'party_size' => 2,
            ]),
            TableWaitlistEntry::class => TableWaitlistEntry::create([
                'organization_id' => $organizationId,
                'location_id' => $this->location($organizationId)->id,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
                'party_size' => 2,
                'desired_date' => '2030-01-01',
                'from_time' => '18:00:00',
                'to_time' => '21:00:00',
            ]),
            CommissionRule::class => CommissionRule::create([
                'organization_id' => $organizationId,
                'type' => 'percent',
                'value' => '10.00',
            ]),
            ApiKey::class => ApiKey::create([
                'organization_id' => $organizationId,
                'name' => 'Test kljuc',
                'prefix' => 'abcd1234',
                'key_hash' => hash('sha256', 'test-secret'),
                'scopes' => ['locations:read'],
                'expires_at' => CarbonImmutable::now()->addDays(30),
                'created_at' => CarbonImmutable::now(),
            ]),
            MarketingConsent::class => MarketingConsent::create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $this->patientIdentity($organizationId)->id,
                'purpose' => MarketingConsent::PURPOSE_BIRTHDAY,
                'source' => MarketingConsent::SOURCE_PRACTICE,
                'notice_version' => 'test-1',
            ]),
            VoucherTemplate::class => VoucherTemplate::create([
                'organization_id' => $organizationId,
                'name' => 'Bon 50',
                'amount' => '50.00',
            ]),
            PresetForm::class => PresetForm::create([
                'organization_id' => $organizationId,
                'preset_key' => 'general',
                'form_key' => 'intake',
                'definition' => ['title' => 'Test', 'fields' => []],
            ]),
            SubscriptionPayment::class => SubscriptionPayment::create([
                'organization_id' => $organizationId,
                'plan_code' => 'pro',
                'driver' => 'manual',
                'status' => 'pending',
                'amount_minor' => 4900,
                'currency' => 'BAM',
                'reference_number' => (string) random_int(1_000_000_000, 9_999_999_999),
            ]),
            FiscalSetting::class => FiscalSetting::create(['organization_id' => $organizationId]),
            FiscalItemCode::class => FiscalItemCode::create(['organization_id' => $organizationId, 'price_item_id' => PriceItemFactory::new(Organization::query()->findOrFail($organizationId))->id]),
            InvoiceLine::class => InvoiceLine::create([
                'organization_id' => $organizationId,
                'invoice_id' => $this->invoice($organizationId)->id,
                'price_item_id' => PriceItemFactory::new(Organization::query()->findOrFail($organizationId))->id,
                'unit_amount' => '10.00',
            ]),
            FiscalOutbox::class => $this->fiscalOutbox($organizationId),
            FiscalReceipt::class => FiscalReceipt::create([
                'organization_id' => $organizationId,
                'invoice_id' => $this->invoice($organizationId)->id,
                'outbox_id' => $this->fiscalOutbox($organizationId)->id,
                'jurisdiction' => 'ba-srp',
                'kind' => FiscalKind::Sale,
                'request_id' => Str::random(32),
                'fiscal_number' => 'N-'.Str::random(8),
            ]),
            default => throw new InvalidArgumentException(sprintf(
                '%s nema registrovanu fixture definiciju u %s — dodaj granu u create() (novi tenant-owned model).',
                $modelClass,
                self::class,
            )),
        };
    }

    private function messageThread(string $organizationId): MessageThread
    {
        /** @var MessageThread */
        return $this->cache[$organizationId]['message_thread'] ??= MessageThread::create([
            'organization_id' => $organizationId,
            'patient_identity_id' => $this->patientIdentity($organizationId)->id,
        ]);
    }

    private function calendarConnection(string $organizationId): CalendarConnection
    {
        /** @var CalendarConnection */
        return $this->cache[$organizationId]['calendar_connection'] ??= CalendarConnection::create([
            'organization_id' => $organizationId,
            'provider_id' => $this->provider($organizationId)->id,
            'kind' => 'google',
        ]);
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

    private function diningArea(string $organizationId): DiningArea
    {
        /** @var DiningArea */
        return $this->cache[$organizationId]['area'] ??= DiningArea::create([
            'organization_id' => $organizationId,
            'location_id' => $this->location($organizationId)->id,
            'name' => 'Sala',
        ]);
    }

    private function diningTable(string $organizationId, string $key): DiningTable
    {
        /** @var DiningTable */
        return $this->cache[$organizationId]['table_'.$key] ??= DiningTable::create([
            'organization_id' => $organizationId,
            'location_id' => $this->location($organizationId)->id,
            'area_id' => $this->diningArea($organizationId)->id,
            'resource_id' => Resource::create([
                'organization_id' => $organizationId,
                'location_id' => $this->location($organizationId)->id,
                'resource_type' => 'table',
                'name' => 'Sto '.$key,
            ])->id,
            'label' => 'Sto '.$key,
            'capacity_max' => 4,
        ]);
    }

    private function tableAdjacency(string $organizationId): TableAdjacency
    {
        [$a, $b] = [$this->diningTable($organizationId, 'a')->id, $this->diningTable($organizationId, 'b')->id];

        return TableAdjacency::create([
            'organization_id' => $organizationId,
            'table_id' => min($a, $b),
            'adjacent_table_id' => max($a, $b),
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

    private function fiscalOutbox(string $organizationId): FiscalOutbox
    {
        /** @var FiscalOutbox */
        return $this->cache[$organizationId]['fiscal_outbox'] ??= FiscalOutbox::create([
            'organization_id' => $organizationId,
            'invoice_id' => $this->invoice($organizationId)->id,
            'kind' => FiscalKind::Sale,
            'idempotency_key' => $this->invoice($organizationId)->id.':sale:'.Str::random(6),
            'request_id' => str_replace('-', '', (string) Str::uuid()),
            'status' => 'pending',
            'payload' => ['kind' => 'sale'],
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

    private function servicePackage(string $organizationId): ServicePackage
    {
        /** @var ServicePackage */
        return $this->cache[$organizationId]['service_package'] ??= ServicePackage::create([
            'organization_id' => $organizationId,
            'name' => 'Paket 5',
            'sessions' => 5,
            'price' => '200.00',
        ]);
    }

    private function clientPackage(string $organizationId): ClientPackage
    {
        /** @var ClientPackage */
        return $this->cache[$organizationId]['client_package'] ??= ClientPackage::create([
            'organization_id' => $organizationId,
            'service_package_id' => $this->servicePackage($organizationId)->id,
            'patient_identity_id' => $this->patientIdentity($organizationId)->id,
            'name' => 'Paket 5',
            'sessions_total' => 5,
            'sessions_remaining' => 5,
            'session_value' => '40.00',
        ]);
    }

    private function voucher(string $organizationId): Voucher
    {
        /** @var Voucher */
        return $this->cache[$organizationId]['voucher'] ??= Voucher::create([
            'organization_id' => $organizationId,
            'code' => strtoupper(Str::random(12)),
            'initial_amount' => '50.00',
            'balance' => '50.00',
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
