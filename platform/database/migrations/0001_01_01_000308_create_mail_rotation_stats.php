<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Durable, aggregate-only send statistics of the mail rotation: one counter row per provider /
 * UTC hour / message class / outcome. Never recipients, subjects or content. Global table (no tenant column).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_rotation_stats', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 40);
            $table->timestampTz('bucket_hour');
            $table->string('priority', 16);
            $table->string('outcome', 40);
            $table->unsignedInteger('count')->default(0);
            $table->unsignedBigInteger('duration_ms_total')->default(0);
            $table->timestampsTz();

            $table->unique(['provider', 'bucket_hour', 'priority', 'outcome'], 'mail_rotation_stats_unique');
            $table->index('bucket_hour');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_rotation_stats');
    }
};
