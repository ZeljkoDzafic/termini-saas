<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional reference to the shared geo list. `locations.city` stays free text and the source of truth for existing rows;
 * `geo_city_id` is filled by the form picker or by `php artisan geo:backfill locations --city-id-column=geo_city_id`.
 * Nothing is dropped or rewritten. The older `cities` catalogue (CityLookup) is untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->foreignId('geo_city_id')->nullable()->constrained('geo_cities')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('geo_city_id');
        });
    }
};
