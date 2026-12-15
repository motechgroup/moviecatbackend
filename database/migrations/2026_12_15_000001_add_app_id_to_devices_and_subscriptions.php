<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('devices') && !Schema::hasColumn('devices', 'app_id')) {
            Schema::table('devices', function (Blueprint $table) {
                $table->string('app_id', 32)->default('moviecat')->index()->after('device_id');
            });
        }

        if (Schema::hasTable('subscriptions') && !Schema::hasColumn('subscriptions', 'app_id')) {
            Schema::table('subscriptions', function (Blueprint $table) {
                $table->string('app_id', 32)->default('moviecat')->index()->after('device_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('devices') && Schema::hasColumn('devices', 'app_id')) {
            Schema::table('devices', function (Blueprint $table) {
                $table->dropColumn('app_id');
            });
        }

        if (Schema::hasTable('subscriptions') && Schema::hasColumn('subscriptions', 'app_id')) {
            Schema::table('subscriptions', function (Blueprint $table) {
                $table->dropColumn('app_id');
            });
        }
    }
};
