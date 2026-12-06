<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// db/schema.sql sekcija 09 "Komercijalno".
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_items', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('organization_id')->references('id')->on('organizations');
            $table->foreignUuid('service_id')->nullable()->references('id')->on('services');
            $table->text('name');
            $table->text('price_type');
            $table->decimal('amount_min', 10, 2)->nullable();
            $table->decimal('amount_max', 10, 2)->nullable();
            $table->char('currency', 3)->default('BAM');
            $table->boolean('active')->default(true);
            $table->timestampTz('created_at')->useCurrent();
        });
        DB::statement("
            ALTER TABLE price_items ADD CONSTRAINT price_items_price_type_check
              CHECK (price_type IN ('fixed','range','estimate_after_exam'))
        ");
        DB::statement("
            ALTER TABLE price_items ADD CONSTRAINT price_items_amount_check
              CHECK (
                (price_type = 'fixed' AND amount_min IS NOT NULL AND amount_max IS NULL)
                OR (price_type = 'range' AND amount_min IS NOT NULL AND amount_max IS NOT NULL AND amount_min <= amount_max)
                OR (price_type = 'estimate_after_exam')
              )
        ");

        Schema::create('invoices', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('organization_id')->references('id')->on('organizations');
            $table->foreignUuid('patient_identity_id')->references('id')->on('patient_identities');
            $table->foreignUuid('appointment_id')->nullable()->references('id')->on('appointments');
            $table->text('status')->default('draft');
            $table->decimal('total_amount', 10, 2)->default(0);
            $table->char('currency', 3)->default('BAM');
            $table->timestampTz('issued_at')->nullable();
            $table->timestampTz('due_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });
        DB::statement("
            ALTER TABLE invoices ADD CONSTRAINT invoices_status_check
              CHECK (status IN ('draft','issued','paid','void','overdue'))
        ");

        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('organization_id')->references('id')->on('organizations');
            $table->foreignUuid('invoice_id')->references('id')->on('invoices');
            $table->decimal('amount', 10, 2);
            $table->char('currency', 3)->default('BAM');
            $table->text('method');
            $table->text('status')->default('pending');
            $table->timestampTz('paid_at')->nullable();
            $table->text('provider_reference')->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });
        DB::statement("
            ALTER TABLE payments ADD CONSTRAINT payments_method_check
              CHECK (method IN ('card','cash','bank_transfer','insurance'))
        ");
        DB::statement("
            ALTER TABLE payments ADD CONSTRAINT payments_status_check
              CHECK (status IN ('pending','completed','failed','refunded'))
        ");

        DB::statement("
            CREATE TABLE subscriptions (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              plan_code text NOT NULL,
              status text NOT NULL DEFAULT 'trialing'
                CHECK (status IN ('trialing','active','past_due','cancelled')),
              seats integer NOT NULL DEFAULT 1,
              current_period tstzrange,
              created_at timestamptz NOT NULL DEFAULT now(),
              CHECK (current_period IS NULL OR lower(current_period) < upper(current_period))
            )
        ");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS subscriptions');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('price_items');
    }
};
