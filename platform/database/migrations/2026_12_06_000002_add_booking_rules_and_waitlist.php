<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->unsignedInteger('booking_min_notice_minutes')->default(0)->after('settings');
            $table->unsignedInteger('booking_max_advance_days')->default(90)->after('booking_min_notice_minutes');
            $table->unsignedInteger('cancel_min_notice_minutes')->default(0)->after('booking_max_advance_days');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->string('idempotency_key')->nullable()->after('source');
            $table->unique(['organization_id', 'idempotency_key'], 'bookings_org_idempotency_unique');
        });

        Schema::create('waitlist_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('staff_profile_id')->nullable()->constrained('staff_profiles')->nullOnDelete();
            $table->date('desired_date')->nullable();
            $table->string('desired_time_hint')->nullable();
            $table->string('status')->default('open'); // open/notified/booked/cancelled
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('waitlist_entries');
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropUnique('bookings_org_idempotency_unique');
            $table->dropColumn('idempotency_key');
        });
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['booking_min_notice_minutes', 'booking_max_advance_days', 'cancel_min_notice_minutes']);
        });
    }
};
