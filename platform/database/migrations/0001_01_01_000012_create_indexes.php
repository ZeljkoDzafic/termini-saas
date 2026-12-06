<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 12 "Indeksi". Vecina su GiST/partial/expression indeksi koje Schema
// Builder ne izrazava vjerno, pa je citava sekcija prenesena kao DB::statement() radi
// dosljednosti i tacnog poklapanja sa izvorom.
return new class extends Migration
{
    public function up(): void
    {
        // Osnovni klinicki i scheduling indeksi
        DB::statement('CREATE INDEX idx_patient_record_patient ON organization_patient_records(patient_identity_id)');
        DB::statement('CREATE INDEX idx_encounter_patient_time ON encounters(patient_identity_id, started_at DESC)');
        DB::statement('CREATE INDEX idx_tooth_history ON tooth_events(patient_identity_id, tooth_code, effective_at DESC)');
        DB::statement('CREATE INDEX idx_appointment_org_slot ON appointments USING gist(organization_id, slot)');
        DB::statement('CREATE INDEX idx_consent_recipient ON consent_grants(recipient_organization_id, patient_identity_id)');

        // Audit
        DB::statement('CREATE INDEX idx_audit_patient_time ON access_audit_logs (patient_identity_id, occurred_at DESC)');
        DB::statement('CREATE INDEX idx_audit_actor_time ON access_audit_logs (actor_user_id, occurred_at DESC)');

        // Geo i direktorijum (Faza 2C). ll_to_earth vraca domain "earth" nad cube; GiST radi
        // nad njim preko earthdistance ekstenzije. Argumenti se eksplicitno kastuju u float8
        // jer numeric->float8 nije implicitni cast u razresavanju argumenata funkcije.
        DB::statement("
            CREATE INDEX idx_locations_geo ON locations
              USING gist (ll_to_earth(latitude::float8, longitude::float8))
              WHERE public_listed AND geocode_status = 'geocoded'
        ");
        DB::statement('CREATE INDEX idx_location_opening_hours_day ON location_opening_hours(location_id, weekday)');
        DB::statement('CREATE INDEX idx_location_closures_org_period ON location_closures USING gist (organization_id, period)');
        DB::statement('CREATE INDEX idx_provider_absences_provider_slot ON provider_absences USING gist (provider_id, slot)');

        // organization_id indeksi na tenant-owned tabelama (performanse i preduslov za RLS iz sekcije 13)
        DB::statement('CREATE INDEX idx_locations_org ON locations(organization_id)');
        DB::statement('CREATE INDEX idx_provider_engagements_org ON provider_engagements(organization_id)');
        DB::statement('CREATE INDEX idx_resources_org ON resources(organization_id, location_id)');
        DB::statement('CREATE INDEX idx_resource_blocks_org ON resource_blocks(organization_id)');
        DB::statement('CREATE INDEX idx_location_opening_hours_org ON location_opening_hours(organization_id)');
        DB::statement('CREATE INDEX idx_provider_absences_org ON provider_absences(organization_id) WHERE organization_id IS NOT NULL');
        DB::statement('CREATE INDEX idx_engagement_schedules_org ON engagement_schedules(organization_id)');
        DB::statement('CREATE INDEX idx_location_languages_org ON location_languages(organization_id)');
        DB::statement('CREATE INDEX idx_encounters_org ON encounters(organization_id)');
        DB::statement('CREATE INDEX idx_clinical_notes_org ON clinical_notes(organization_id)');
        DB::statement('CREATE INDEX idx_allergies_org ON allergies(organization_id)');
        DB::statement('CREATE INDEX idx_medications_org ON medications(organization_id, patient_identity_id)');
        DB::statement('CREATE INDEX idx_conditions_org ON conditions(organization_id, patient_identity_id)');
        DB::statement('CREATE INDEX idx_observations_org ON observations(organization_id, patient_identity_id)');
        DB::statement('CREATE INDEX idx_tooth_events_org ON tooth_events(organization_id)');
        DB::statement('CREATE INDEX idx_treatment_plans_org ON treatment_plans(organization_id, patient_identity_id)');
        DB::statement('CREATE INDEX idx_procedures_org ON procedures(organization_id, patient_identity_id)');
        DB::statement('CREATE INDEX idx_services_org ON services(organization_id)');
        DB::statement('CREATE INDEX idx_waitlist_org ON waitlist_entries(organization_id, status)');
        DB::statement('CREATE INDEX idx_emergency_duty_shifts_org ON emergency_duty_shifts(organization_id)');
        DB::statement('CREATE INDEX idx_documents_org ON documents(organization_id)');
        DB::statement('CREATE INDEX idx_document_links_org ON document_links(organization_id)');
        DB::statement('CREATE INDEX idx_notification_log_org ON notification_log(organization_id)');
        DB::statement('CREATE INDEX idx_triage_org ON triage_assessments(organization_id)');
        DB::statement('CREATE INDEX idx_public_profiles_org ON public_profiles(organization_id)');
        DB::statement('CREATE INDEX idx_reviews_org ON reviews(organization_id)');
        DB::statement('CREATE INDEX idx_sponsored_campaigns_org ON sponsored_campaigns(organization_id)');
        DB::statement('CREATE INDEX idx_price_items_org ON price_items(organization_id)');
        DB::statement('CREATE INDEX idx_invoices_org ON invoices(organization_id)');
        DB::statement('CREATE INDEX idx_payments_org ON payments(organization_id)');
        DB::statement('CREATE INDEX idx_subscriptions_org ON subscriptions(organization_id)');
    }

    public function down(): void
    {
        $indexes = [
            'idx_subscriptions_org', 'idx_payments_org', 'idx_invoices_org', 'idx_price_items_org',
            'idx_sponsored_campaigns_org', 'idx_reviews_org', 'idx_public_profiles_org', 'idx_triage_org',
            'idx_notification_log_org', 'idx_document_links_org', 'idx_documents_org',
            'idx_emergency_duty_shifts_org', 'idx_waitlist_org', 'idx_services_org', 'idx_procedures_org',
            'idx_treatment_plans_org', 'idx_tooth_events_org', 'idx_observations_org', 'idx_conditions_org',
            'idx_medications_org', 'idx_allergies_org', 'idx_clinical_notes_org', 'idx_encounters_org',
            'idx_location_languages_org', 'idx_engagement_schedules_org', 'idx_provider_absences_org',
            'idx_location_opening_hours_org', 'idx_resource_blocks_org', 'idx_resources_org',
            'idx_provider_engagements_org', 'idx_locations_org',
            'idx_provider_absences_provider_slot', 'idx_location_closures_org_period',
            'idx_location_opening_hours_day', 'idx_locations_geo',
            'idx_audit_actor_time', 'idx_audit_patient_time',
            'idx_consent_recipient', 'idx_appointment_org_slot', 'idx_tooth_history',
            'idx_encounter_patient_time', 'idx_patient_record_patient',
        ];

        foreach ($indexes as $index) {
            DB::statement("DROP INDEX IF EXISTS {$index}");
        }
    }
};
