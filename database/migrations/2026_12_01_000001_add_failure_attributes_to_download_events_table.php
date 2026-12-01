<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('download_events')) {
            return;
        }

        Schema::table('download_events', function (Blueprint $table) {
            if (!Schema::hasColumn('download_events', 'progress_percent')) {
                $table->unsignedTinyInteger('progress_percent')->nullable()->after('file_size_bytes');
            }
            if (!Schema::hasColumn('download_events', 'total_bytes')) {
                $table->unsignedBigInteger('total_bytes')->nullable()->after('progress_percent');
            }
            if (!Schema::hasColumn('download_events', 'error_message')) {
                $table->string('error_message', 500)->nullable()->after('status');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('download_events')) {
            return;
        }

        Schema::table('download_events', function (Blueprint $table) {
            $cols = array_filter(
                ['progress_percent', 'total_bytes', 'error_message'],
                fn (string $col) => Schema::hasColumn('download_events', $col)
            );
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
