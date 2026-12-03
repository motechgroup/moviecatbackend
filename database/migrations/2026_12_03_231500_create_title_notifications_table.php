<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('title_notifications')) {
            return;
        }

        Schema::create('title_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('device_id', 191)->index();
            $table->string('title', 255);
            $table->string('media_type', 20)->default('movie');
            $table->string('media_id', 64)->nullable();
            $table->string('year', 16)->nullable();
            $table->unsignedInteger('season')->nullable();
            $table->unsignedInteger('episode')->nullable();
            $table->string('poster_url', 512)->nullable();
            $table->text('message')->nullable();
            $table->string('notified_by', 120)->nullable();
            $table->timestamp('seen_at')->nullable()->index();
            $table->timestamps();

            $table->index(['device_id', 'seen_at'], 'title_notif_device_seen_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('title_notifications');
    }
};
