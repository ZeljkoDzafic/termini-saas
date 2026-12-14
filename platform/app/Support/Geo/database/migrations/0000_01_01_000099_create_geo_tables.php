<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Global reference tables for the geo module. NOT tenant data: no organization_id, no RLS by design
 * (classified as "no tenant data / reference" in the tenant isolation inventory). Names are prefixed `geo_`
 * because several apps already own a `countries` table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('geo_countries', function (Blueprint $table) {
            $table->char('code', 2)->primary();
            $table->char('iso3', 3)->nullable();
            $table->string('name_sr')->nullable();
            $table->string('name_sr_cyrl')->nullable();
            $table->string('name_bs')->nullable();
            $table->string('name_hr')->nullable();
            $table->string('name_en')->nullable();
            $table->string('phone_code', 8)->nullable();
            $table->char('currency_code', 3)->nullable();
            $table->string('currency_name', 40)->nullable();
            $table->unsignedBigInteger('geonames_id')->nullable();
            $table->boolean('separate_mode_only')->default(false);
        });

        Schema::create('geo_regions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->char('country_code', 2)->index();
            $table->unsignedBigInteger('parent_id')->nullable()->index();
            $table->string('type', 20);
            $table->string('name');
            $table->string('name_cyr')->nullable();
            $table->string('name_en')->nullable();
            $table->string('area_code', 20)->nullable();
            $table->unsignedBigInteger('geonames_id')->nullable();
            $table->string('wikidata_id', 20)->nullable();
            $table->double('lat')->nullable();
            $table->double('lon')->nullable();
            $table->unsignedInteger('population')->nullable();
            $table->index(['country_code', 'type']);
        });

        Schema::create('geo_cities', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('geonames_id')->unique();
            $table->char('country_code', 2);
            $table->unsignedBigInteger('region_id')->nullable()->index();
            $table->string('area_code', 20)->nullable();
            $table->string('name');
            $table->string('name_cyr')->nullable();
            $table->string('name_en')->nullable();
            $table->string('kind', 20);
            $table->string('postal_code', 12)->nullable();
            $table->double('lat')->nullable();
            $table->double('lon')->nullable();
            $table->unsignedInteger('population')->nullable();
            $table->text('aliases')->nullable();
            $table->text('search');
            $table->boolean('is_active')->default(true);
            $table->index(['country_code', 'area_code']);
            $table->index(['country_code', 'population']);
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('geo_cities');
        Schema::dropIfExists('geo_regions');
        Schema::dropIfExists('geo_countries');
    }
};
