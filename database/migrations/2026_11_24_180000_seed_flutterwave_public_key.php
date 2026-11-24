<?php

use App\Models\AppSetting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        AppSetting::set('flutterwave_public_key', 'FLWPUBK-4f45d70013bfc83af828d2eb963d723e-X', 'flutterwave');
    }

    public function down(): void
    {
        // Keep configured key intact
    }
};
