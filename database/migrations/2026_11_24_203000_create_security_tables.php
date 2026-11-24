<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('security_events')) {
            Schema::create('security_events', function (Blueprint $table) {
                $table->id();
                $table->string('ip_address', 64)->index();
                $table->string('country_code', 8)->nullable()->index();
                $table->string('country', 64)->nullable();
                $table->string('city', 64)->nullable();
                $table->string('attack_type', 48)->index();
                $table->string('severity', 16)->default('medium')->index();
                $table->string('target_interest', 160)->index();
                $table->string('method', 16)->default('GET');
                $table->string('path', 255);
                $table->text('query_string')->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->text('payload_snippet')->nullable();
                $table->boolean('blocked')->default(true);
                $table->timestamps();
                $table->index('created_at');
            });
        }

        if (!Schema::hasTable('blocked_ips')) {
            Schema::create('blocked_ips', function (Blueprint $table) {
                $table->id();
                $table->string('ip_address', 64)->unique();
                $table->string('reason', 255)->nullable();
                $table->string('attack_type', 48)->nullable();
                $table->string('country_code', 8)->nullable();
                $table->string('country', 64)->nullable();
                $table->unsignedInteger('hits_blocked')->default(0);
                $table->boolean('is_auto_banned')->default(false);
                $table->timestamp('expires_at')->nullable();
                $table->string('blocked_by', 64)->default('System WAF');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('security_events');
        Schema::dropIfExists('blocked_ips');
    }
};
