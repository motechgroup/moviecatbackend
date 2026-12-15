<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Device;
use App\Models\Subscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class DeviceController extends Controller
{
    private static array $countryNames = [
        'US' => 'United States',
        'GB' => 'United Kingdom',
        'CA' => 'Canada',
        'AU' => 'Australia',
        'DE' => 'Germany',
        'FR' => 'France',
        'KE' => 'Kenya',
        'NG' => 'Nigeria',
        'ZA' => 'South Africa',
        'IN' => 'India',
        'PH' => 'Philippines',
        'BR' => 'Brazil',
        'MX' => 'Mexico',
        'ES' => 'Spain',
        'IT' => 'Italy',
        'NL' => 'Netherlands',
        'SE' => 'Sweden',
        'JP' => 'Japan',
        'KR' => 'South Korea',
        'AE' => 'United Arab Emirates',
        'SA' => 'Saudi Arabia',
        'EG' => 'Egypt',
        'GH' => 'Ghana',
        'TZ' => 'Tanzania',
        'UG' => 'Uganda',
    ];

    public function heartbeat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'app_id' => 'nullable|string|max:32',
            'device_id' => 'required|string|max:128',
            'username' => 'nullable|string|max:64',
            'platform' => 'nullable|string|max:32',
            'device_name' => 'nullable|string|max:128',
            'os_version' => 'nullable|string|max:64',
            'app_version' => 'nullable|string|max:32',
            'country' => 'nullable|string|max:64',
            'country_code' => 'nullable|string|max:8',
            'city' => 'nullable|string|max:64',
            'timezone' => 'nullable|string|max:64',
        ]);

        $appId = strtolower(trim((string)($request->header('X-App-Id') ?: ($validated['app_id'] ?? 'moviecat'))));
        $brandPrefix = ($appId === 'dramacat') ? 'DramaCat #' : 'MovieCat #';

        $deviceId = $validated['device_id'];
        $username = $validated['username'] ?? null;
        $ip = $this->resolveClientIp($request);

        // 1. Authoritative Server-Side Geo Detection: Cloudflare header -> Real IP Geolocation -> Timezone -> Payload
        $cfCountry = strtoupper(trim((string)$request->header('CF-IPCountry')));
        $countryCode = (strlen($cfCountry) === 2 && $cfCountry !== 'XX') ? $cfCountry : null;
        $countryName = $countryCode ? (self::$countryNames[$countryCode] ?? $countryCode) : null;
        $city = $request->header('CF-IPCity') ?: null;

        // 2. Real IP-to-Country & Coordinates lookup (cached 7 days per IP)
        $latitude = null;
        $longitude = null;
        if ($ip) {
            $geo = self::lookupGeoByIp($ip);
            if ($geo) {
                if (!$countryCode) {
                    $countryCode = $geo['country_code'] ?? null;
                    $countryName = $geo['country'] ?? ($countryCode ? (self::$countryNames[$countryCode] ?? $countryCode) : null);
                }
                if (!$city && !empty($geo['city'])) {
                    $city = $geo['city'];
                }
                if (isset($geo['lat'], $geo['lng']) && is_numeric($geo['lat']) && is_numeric($geo['lng'])) {
                    $latitude = (float)$geo['lat'];
                    $longitude = (float)$geo['lng'];
                }
            }
        }

        // 3. Fallback: Infer from device timezone (much more accurate than phone language en-US/en-GB)
        if (!$countryCode && !empty($validated['timezone'])) {
            $tz = $validated['timezone'];
            if (str_contains($tz, 'Africa/Nairobi')) $countryCode = 'KE';
            elseif (str_contains($tz, 'Africa/Kampala')) $countryCode = 'UG';
            elseif (str_contains($tz, 'Africa/Dar_es_Salaam')) $countryCode = 'TZ';
            elseif (str_contains($tz, 'Africa/Kigali')) $countryCode = 'RW';
            elseif (str_contains($tz, 'Africa/Lagos')) $countryCode = 'NG';
            elseif (str_contains($tz, 'Africa/Johannesburg')) $countryCode = 'ZA';
            elseif (str_contains($tz, 'Africa/Accra')) $countryCode = 'GH';
            elseif (str_contains($tz, 'Africa/Addis_Ababa')) $countryCode = 'ET';
            elseif (str_contains($tz, 'Africa/Cairo')) $countryCode = 'EG';
            elseif (str_contains($tz, 'Europe/London')) $countryCode = 'GB';
            elseif (str_contains($tz, 'Europe/Berlin')) $countryCode = 'DE';
            elseif (str_contains($tz, 'Europe/Paris')) $countryCode = 'FR';
            elseif (str_contains($tz, 'Asia/Kolkata') || str_contains($tz, 'Asia/Calcutta')) $countryCode = 'IN';
            elseif (str_contains($tz, 'America/')) $countryCode = 'US';
        }

        // 4. Last resort: passed country_code only if still unresolved
        if (!$countryCode) {
            $passedCountryCode = strtoupper(trim((string)($validated['country_code'] ?? '')));
            if (strlen($passedCountryCode) === 2) {
                $countryCode = $passedCountryCode;
            }
        }

        $countryName = $countryName ?: ($validated['country'] ?? (self::$countryNames[$countryCode] ?? ($countryCode ?: null)));
        $city = $city ?: ($validated['city'] ?? null);

        $registered = false;
        $deviceUsername = $username;

        try {
            $device = Device::where('device_id', $deviceId)->first();

            if ($device) {
                $finalUsername = !empty($username) ? $username : ($device->username ?: $brandPrefix . strtoupper(substr(md5($deviceId), 0, 4)));
                $updateAttrs = [
                    'username' => $finalUsername,
                    'platform' => $validated['platform'] ?? $device->platform,
                    'device_name' => $validated['device_name'] ?? $device->device_name,
                    'os_version' => $validated['os_version'] ?? $device->os_version,
                    'app_version' => $validated['app_version'] ?? $device->app_version,
                    'ip_address' => $ip,
                    'country' => $countryName ?: $device->country,
                    'country_code' => $countryCode ?: $device->country_code,
                    'city' => $city ?: $device->city,
                    'latitude' => $latitude ?? $device->latitude,
                    'longitude' => $longitude ?? $device->longitude,
                    'last_active_at' => now(),
                    'sessions_count' => $device->sessions_count + 1,
                ];
                if (\Illuminate\Support\Facades\Schema::hasColumn('devices', 'app_id')) {
                    $updateAttrs['app_id'] = $appId;
                }
                $device->update($updateAttrs);
                $deviceUsername = $finalUsername;
            } else {
                $finalUsername = !empty($username) ? $username : $brandPrefix . strtoupper(substr(md5($deviceId), 0, 4));
                $createAttrs = [
                    'device_id' => $deviceId,
                    'username' => $finalUsername,
                    'platform' => $validated['platform'] ?? 'android',
                    'device_name' => $validated['device_name'] ?? 'Mobile Device',
                    'os_version' => $validated['os_version'] ?? null,
                    'app_version' => $validated['app_version'] ?? '1.0.0',
                    'ip_address' => $ip,
                    'country' => $countryName ?: 'Unknown',
                    'country_code' => $countryCode ?: 'XX',
                    'city' => $city ?: null,
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'last_active_at' => now(),
                    'sessions_count' => 1,
                ];
                if (\Illuminate\Support\Facades\Schema::hasColumn('devices', 'app_id')) {
                    $createAttrs['app_id'] = $appId;
                }
                $device = Device::create($createAttrs);
                $deviceUsername = $finalUsername;
            }
            $registered = true;
        } catch (Throwable) {
            $registered = false;
        }

        $adsEnabled = (bool)AppSetting::get('ads_enabled', true);
        $movieCatAdsEnabled = (bool)AppSetting::get('moviecat_ads_enabled', true);
        $isDramaCat = ($appId === 'dramacat');
        $dcAccessMode = (string)AppSetting::get('dramacat_access_mode', 'vault_vip');
        if (!in_array($dcAccessMode, ['free', 'vault_vip', 'all_vip'], true)) {
            $dcAccessMode = 'vault_vip';
        }
        $dcVaultEnabled = (bool)AppSetting::get('dramacat_vault_enabled', true);
        $downloadsEnabled = $isDramaCat
            ? $dcVaultEnabled
            : (bool)AppSetting::get('feature_downloads_enabled', true);

        $vaultSubEnabled = $isDramaCat
            ? ($dcAccessMode !== 'free')
            : (bool)AppSetting::get('vault_subscription_enabled', false);
        $activeSub = Subscription::getActiveFor($deviceId, $deviceUsername);

        $gateways = self::resolveGatewaysForCountry($countryCode ?: 'KE');

        return response()->json([
            'success' => true,
            'device' => [
                'deviceId' => $deviceId,
                'username' => $deviceUsername,
                'country' => $countryName,
                'countryCode' => $countryCode,
                'registered' => $registered,
            ],
            'ads' => [
                'enabled' => $adsEnabled,
                'admobBannersEnabled' => $adsEnabled,
                'systemBannersEnabled' => $movieCatAdsEnabled,
            ],
            'moviecatAds' => [
                'enabled' => $movieCatAdsEnabled,
                'items' => AppSetting::get('moviecat_ads_items', []),
            ],
            'systemBanners' => [
                'enabled' => $movieCatAdsEnabled,
                'items' => AppSetting::get('moviecat_ads_items', []),
            ],
            'features' => [
                'downloads' => $downloadsEnabled,
                'resumeModal' => (bool)AppSetting::get('feature_resume_modal_enabled', true),
            ],
            'subscription' => [
                'enabled' => $vaultSubEnabled,
                'access_mode' => $isDramaCat ? $dcAccessMode : ($vaultSubEnabled ? 'vault_vip' : 'free'),
                'vault_enabled' => $downloadsEnabled,
                'is_active' => $activeSub ? true : false,
                'expires_at' => $activeSub ? $activeSub->expires_at->toIso8601String() : null,
                'gateways' => $gateways,
            ],
        ]);
    }

    /**
     * Extracts the true client IP address behind reverse proxies / Cloudflare / cPanel
     */
    private function resolveClientIp(Request $request): ?string
    {
        $candidates = [
            $request->header('CF-Connecting-IP'),
            $request->header('X-Real-IP'),
            explode(',', (string)$request->header('X-Forwarded-For'))[0] ?? null,
            $request->ip(),
        ];

        foreach ($candidates as $candidate) {
            $clean = trim((string)$candidate);
            if ($clean && filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $clean;
            }
        }

        return $request->ip();
    }

    /**
     * Resolves real country/city from an IP address with 7-day caching per IP
     */
    public static function lookupGeoByIp(string $ip): ?array
    {
        $ip = trim($ip);
        if (!$ip || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }

        $cacheKey = 'geo_ip_v2_' . md5($ip);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return !empty($cached['country_code']) ? $cached : null;
        }

        // Primary: ip-api.com (fast, accurate city + lat/lon for Kenyan ISPs: Safaricom, Airtel, Telkom, Faiba)
        try {
            $res = Http::timeout(4)->get("http://ip-api.com/json/{$ip}", [
                'fields' => 'status,country,countryCode,regionName,city,lat,lon',
            ]);
            if ($res->successful() && $res->json('status') === 'success' && $res->json('countryCode')) {
                $result = [
                    'country_code' => strtoupper((string)$res->json('countryCode')),
                    'country' => (string)$res->json('country'),
                    'city' => (string)($res->json('city') ?: $res->json('regionName')),
                    'lat' => $res->json('lat') !== null ? (float)$res->json('lat') : null,
                    'lng' => $res->json('lon') !== null ? (float)$res->json('lon') : null,
                ];
                Cache::put($cacheKey, $result, now()->addDays(7));
                return $result;
            }
        } catch (Throwable) {}

        // Fallback: ipwho.is
        try {
            $res = Http::timeout(4)->get("https://ipwho.is/{$ip}");
            if ($res->successful() && $res->json('success') === true && $res->json('country_code')) {
                $result = [
                    'country_code' => strtoupper((string)$res->json('country_code')),
                    'country' => (string)$res->json('country'),
                    'city' => (string)($res->json('city') ?: $res->json('region')),
                    'lat' => $res->json('latitude') !== null ? (float)$res->json('latitude') : null,
                    'lng' => $res->json('longitude') !== null ? (float)$res->json('longitude') : null,
                ];
                Cache::put($cacheKey, $result, now()->addDays(7));
                return $result;
            }
        } catch (Throwable) {}

        // Short negative cache (30 min) so failed lookups don't slow down heartbeats
        Cache::put($cacheKey, [], now()->addMinutes(30));
        return null;
    }

    /**
     * Resolves the authoritative 2-letter ISO country code for an incoming API request
     */
    public static function resolveCountryCodeForRequest(Request $request): string
    {
        $cfCountry = strtoupper(trim((string)$request->header('CF-IPCountry')));
        if (strlen($cfCountry) === 2 && $cfCountry !== 'XX') {
            return $cfCountry;
        }

        $candidates = [
            $request->header('CF-Connecting-IP'),
            $request->header('X-Real-IP'),
            explode(',', (string)$request->header('X-Forwarded-For'))[0] ?? null,
            $request->ip(),
        ];
        foreach ($candidates as $cand) {
            $ip = trim((string)$cand);
            if ($ip && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                $geo = self::lookupGeoByIp($ip);
                if ($geo && !empty($geo['country_code']) && strlen($geo['country_code']) === 2 && $geo['country_code'] !== 'XX') {
                    return strtoupper($geo['country_code']);
                }
                break;
            }
        }

        $deviceId = $request->header('X-Device-Id', $request->query('device_id'));
        if ($deviceId) {
            $storedCode = strtoupper(trim((string)Device::where('device_id', $deviceId)->value('country_code')));
            if (strlen($storedCode) === 2 && $storedCode !== 'XX') {
                return $storedCode;
            }
        }

        $headerCode = strtoupper(trim((string)($request->header('X-Country-Code') ?: $request->query('country_code', ''))));
        if (strlen($headerCode) === 2 && $headerCode !== 'XX') {
            return $headerCode;
        }

        return 'KE';
    }

    /**
     * Filters enabled payment gateways based on user's detected country:
     * - Kenya (KE): shows active M-Pesa / PayHero (and Flutterwave only if KE is explicitly enabled in Flutterwave countries)
     * - Other countries: hides Kenya-only gateways and shows Flutterwave only if the country (or '*' All International) is enabled by admin
     */
    public static function resolveGatewaysForCountry(string $countryCode): array
    {
        $code = strtoupper(trim($countryCode ?: 'KE'));
        $gateways = [];

        $mpesaEnabled = (bool)AppSetting::get('gateway_mpesa_enabled', true);
        $payheroEnabled = (bool)AppSetting::get('gateway_payhero_enabled', true);
        $flutterwaveEnabled = (bool)AppSetting::get('gateway_flutterwave_enabled', true);

        $rawAllowed = (string)AppSetting::get('flutterwave_allowed_countries', 'UG,TZ,RW,NG,GH,ZA,ZM,MW,GB,US,QA,AE,CA,*');
        $allowedCountries = array_values(array_filter(array_map(
            fn($c) => strtoupper(trim($c)),
            explode(',', $rawAllowed)
        )));

        if ($code === 'KE') {
            if ($mpesaEnabled) {
                $gateways[] = [
                    'id' => 'mpesa',
                    'name' => 'M-Pesa (Direct STK Push)',
                    'subtitle' => 'Instant Safaricom PIN prompt on your phone',
                    'badge' => 'Instant',
                    'icon' => 'phone-portrait-outline',
                ];
            }
            if ($payheroEnabled) {
                $gateways[] = [
                    'id' => 'payhero',
                    'name' => 'PayHero',
                    'subtitle' => 'Fast M-Pesa & Mobile Money checkout',
                    'badge' => 'Fast',
                    'icon' => 'flash-outline',
                ];
            }
            if ($flutterwaveEnabled && in_array('KE', $allowedCountries, true)) {
                $gateways[] = [
                    'id' => 'flutterwave',
                    'name' => 'Flutterwave (Card & Mobile Money)',
                    'subtitle' => 'M-Pesa, Airtel, Visa & Mastercard',
                    'badge' => 'Card / Mobile',
                    'icon' => 'globe-outline',
                ];
            }
        } else {
            $flwAllowedForCountry = in_array($code, $allowedCountries, true)
                || in_array('*', $allowedCountries, true)
                || in_array('ALL', $allowedCountries, true);

            if ($flutterwaveEnabled && $flwAllowedForCountry) {
                $gateways[] = [
                    'id' => 'flutterwave',
                    'name' => 'Flutterwave (Card & Regional)',
                    'subtitle' => 'Mobile Money, Visa & Mastercard',
                    'badge' => 'Global',
                    'icon' => 'globe-outline',
                ];
            }
        }

        return $gateways;
    }
}
