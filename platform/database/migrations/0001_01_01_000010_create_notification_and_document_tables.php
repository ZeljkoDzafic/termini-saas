<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// db/schema.sql sekcija 10 "Notifikacije i dokumenti".
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('organization_id')->references('id')->on('organizations');
            $table->foreignUuid('patient_identity_id')->references('id')->on('patient_identities');
            $table->foreignUuid('uploaded_by')->nullable()->references('id')->on('users');
            $table->text('object_key')->unique();
            $table->text('filename');
            $table->text('mime_type');
            $table->bigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->text('malware_status')->default('pending');
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('created_at')->useCurrent();
        });

        // linked_id je polimorfna referenca (bez FK) ka tabeli odredjenoj kolonom linked_type.
        Schema::create('document_links', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('organization_id')->references('id')->on('organizations');
            $table->foreignUuid('document_id')->references('id')->on('documents')->cascadeOnDelete();
            $table->text('linked_type');
            $table->uuid('linked_id');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['document_id', 'linked_type', 'linked_id']);
        });
        DB::statement("
            ALTER TABLE document_links ADD CONSTRAINT document_links_linked_type_check
              CHECK (linked_type IN
                ('encounter','clinical_note','tooth_event','treatment_plan','procedure','appointment','triage_assessment'))
        ");

        // Samo metapodaci o slanju; sadrzaj poruke se ovdje ne cuva.
        Schema::create('notification_log', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('organization_id')->references('id')->on('organizations');
            $table->foreignUuid('patient_identity_id')->nullable()->references('id')->on('patient_identities');
            $table->text('channel');
            $table->text('template_key');
            $table->text('status')->default('queued');
            $table->text('provider_message_id')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->text('error')->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });
        DB::statement("
            ALTER TABLE notification_log ADD CONSTRAINT notification_log_channel_check
              CHECK (channel IN ('sms','email','whatsapp','push'))
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_log');
        Schema::dropIfExists('document_links');
        Schema::dropIfExists('documents');
    }
};
