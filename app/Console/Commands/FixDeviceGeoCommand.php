<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\DeviceController;
use App\Models\Device;
use Illuminate\Console\Command;

class FixDeviceGeoCommand extends Command
{
    protected $signature = 'devices:fix-geo';
    protected $description = 'Re-geolocate existing devices from their stored real IP address to fix US/UK language-locale mismatches';

    public function handle(): int
    {
        $devices = Device::whereNotNull('ip_address')->where('ip_address', '!=', '')->get();
        $this->info("Checking geolocation for {$devices->count()} devices...");

        $updated = 0;
        foreach ($devices as $device) {
            $geo = DeviceController::lookupGeoByIp($device->ip_address);
            if ($geo && !empty($geo['country_code'])) {
                $changed = $device->country_code !== $geo['country_code']
                    || $device->country !== $geo['country']
                    || $device->city !== ($geo['city'] ?: $device->city)
                    || $device->latitude === null;
                $device->update([
                    'country_code' => $geo['country_code'],
                    'country' => $geo['country'],
                    'city' => $geo['city'] ?: $device->city,
                    'latitude' => $geo['lat'] ?? $device->latitude,
                    'longitude' => $geo['lng'] ?? $device->longitude,
                ]);
                if ($changed) {
                    $updated++;
                    $cityLabel = $geo['city'] ?: 'Unknown City';
                    $this->line("  ✔ {$device->username} ({$device->ip_address}) -> {$cityLabel}, {$geo['country']} ({$geo['country_code']})");
                }
            }
        }

        $this->info("Done! Updated geolocation for {$updated} devices.");
        return 0;
    }
}
