<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('battery_complaints', function (Blueprint $table) {
            $table->string('party_type', 20)->default('customer')->after('customer_name');
            $table->string('retailer_name', 150)->nullable()->after('party_type');
            $table->string('battery_source', 10)->default('AF')->after('battery_type');
        });
    }

    public function down(): void
    {
        Schema::table('battery_complaints', function (Blueprint $table) {
            $table->dropColumn(['party_type', 'retailer_name', 'battery_source']);
        });
    }
};
