<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('flutterwave:test', function () {
    return $this->call(\App\Console\Commands\TestFlutterwaveCommand::class);
})->purpose('Test Flutterwave v4 live credentials and payment endpoints');

Artisan::command('devices:fix-geo', function () {
    return $this->call(\App\Console\Commands\FixDeviceGeoCommand::class);
})->purpose('Re-geolocate existing devices from their stored real IP address');

