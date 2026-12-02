<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each service is done at the client's home (as until now), at the provider's shop, or both. A shop visit has no
 * client address, so `service_location_id` becomes optional. The shop's street line is stored encrypted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('provider_services', function (Blueprint $table): void {
            $table->boolean('home_service')->default(true);
            $table->boolean('shop_visit')->default(false);
        });
        Schema::table('provider_profiles', function (Blueprint $table): void {
            $table->string('shop_city_code', 10)->nullable();
            $table->string('shop_barangay_code', 10)->nullable();
            $table->text('shop_address_line')->nullable();
        });
        Schema::table('service_requests', function (Blueprint $table): void {
            $table->string('service_mode', 8)->default('home'); // home | shop
            $table->unsignedBigInteger('service_location_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Shop requests have no address to go back to, so the column can only become required again without them.
        if (DB::table('service_requests')->whereNull('service_location_id')->exists()) {
            throw new RuntimeException('Shop visit requests exist: they have no client address, so this migration can’t be undone.');
        }
        Schema::table('service_requests', function (Blueprint $table): void {
            $table->unsignedBigInteger('service_location_id')->nullable(false)->change();
            $table->dropColumn('service_mode');
        });
        Schema::table('provider_profiles', fn (Blueprint $table) => $table->dropColumn(['shop_city_code', 'shop_barangay_code', 'shop_address_line']));
        Schema::table('provider_services', fn (Blueprint $table) => $table->dropColumn(['home_service', 'shop_visit']));
    }
};
