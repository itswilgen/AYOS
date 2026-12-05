<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "All cities and municipalities": a service area without a city covers its whole province, or its whole region
 * when the region has no provinces (NCR). One such area per province or region per provider.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE provider_service_areas ALTER COLUMN city_municipality_code DROP NOT NULL');
        } else {
            Schema::table('provider_service_areas', fn (Blueprint $table) => $table->string('city_municipality_code', 10)->nullable()->change());
        }
        // Rebuilding the table (SQLite) can drop partial indexes, so make sure the existing ones are there too.
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS provider_areas_city_unique ON provider_service_areas (provider_profile_id, city_municipality_code) WHERE barangay_code IS NULL');
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS provider_areas_barangay_unique ON provider_service_areas (provider_profile_id, city_municipality_code, barangay_code) WHERE barangay_code IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX provider_areas_province_unique ON provider_service_areas (provider_profile_id, province_code) WHERE city_municipality_code IS NULL AND province_code IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX provider_areas_region_unique ON provider_service_areas (provider_profile_id, region_code) WHERE city_municipality_code IS NULL AND province_code IS NULL');
    }

    public function down(): void
    {
        DB::table('provider_service_areas')->whereNull('city_municipality_code')->delete();
        DB::statement('DROP INDEX IF EXISTS provider_areas_province_unique');
        DB::statement('DROP INDEX IF EXISTS provider_areas_region_unique');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE provider_service_areas ALTER COLUMN city_municipality_code SET NOT NULL');
        } else {
            Schema::table('provider_service_areas', fn (Blueprint $table) => $table->string('city_municipality_code', 10)->nullable(false)->change());
        }
    }
};
