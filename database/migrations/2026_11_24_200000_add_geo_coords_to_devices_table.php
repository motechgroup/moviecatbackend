<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            if (!Schema::hasColumn('devices', 'latitude')) {
                $table->decimal('latitude', 10, 6)->nullable()->after('city');
            }
            if (!Schema::hasColumn('devices', 'longitude')) {
                $table->decimal('longitude', 10, 6)->nullable()->after('latitude');
            }
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            if (Schema::hasColumn('devices', 'longitude')) {
                $table->dropColumn('longitude');
            }
            if (Schema::hasColumn('devices', 'latitude')) {
                $table->dropColumn('latitude');
            }
        });
    }
};
