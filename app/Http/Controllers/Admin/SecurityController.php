<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Api\DeviceController;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SecurityShield;
use App\Models\AppSetting;
use App\Models\BlockedIp;
use App\Models\SecurityEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SecurityController extends Controller
{
    public const COUNTRY_CATALOG = [
        'KE' => 'Kenya',
        'UG' => 'Uganda',
        'TZ' => 'Tanzania',
        'RW' => 'Rwanda',
        'ET' => 'Ethiopia',
        'ZA' => 'South Africa',
        'NG' => 'Nigeria',
        'GH' => 'Ghana',
        'EG' => 'Egypt',
        'AE' => 'United Arab Emirates',
        'GB' => 'United Kingdom',
        'US' => 'United States',
        'CA' => 'Canada',
        'DE' => 'Germany',
        'FR' => 'France',
        'NL' => 'Netherlands',
        'IN' => 'India',
        'AU' => 'Australia',
    ];

    public const CONTINENT_PRESETS = [
        'kenya_only' => ['label' => 'Kenya Only (Strict Default)', 'codes' => ['KE']],
        'east_africa' => ['label' => 'East Africa (KE, UG, TZ, RW, ET)', 'codes' => ['KE', 'UG', 'TZ', 'RW', 'ET']],
        'africa' => ['label' => 'Africa Hub (KE, UG, TZ, RW, ZA, NG, GH, EG)', 'codes' => ['KE', 'UG', 'TZ', 'RW', 'ZA', 'NG', 'GH', 'EG']],
        'europe' => ['label' => 'Europe Travel (KE + GB, DE, FR, NL)', 'codes' => ['KE', 'GB', 'DE', 'FR', 'NL']],
        'north_america' => ['label' => 'North America Travel (KE + US, CA)', 'codes' => ['KE', 'US', 'CA']],
        'middle_east' => ['label' => 'Middle East Travel (KE + AE)', 'codes' => ['KE', 'AE']],
    ];

    public function index(Request $request): View
    {
        $adminIp = SecurityShield::resolveIp($request);
        $geoFence = SecurityShield::getGeoFenceConfig();
        $travelBypassKey = SecurityShield::getOrCreateTravelBypassKey();
        $travelUnlockUrl = $travelBypassKey !== ''
            ? route('admin.login', ['unlock' => $travelBypassKey])
            : '';

        $tablesReady = Schema::hasTable('security_events') && Schema::hasTable('blocked_ips');

        if (!$tablesReady) {
            return view('admin.security', [
                'tablesReady' => false,
                'stats' => [
                    'threats24h' => 0,
                    'totalThreats' => 0,
                    'criticalCount' => 0,
                    'blockedIpsCount' => 0,
                    'totalBlockedHits' => 0,
                    'geoBlockedCount' => 0,
                    'topTarget' => 'None yet',
                ],
                'targetInterests' => collect(),
                'topAttackers' => collect(),
                'byCountry' => collect(),
                'byAttackType' => collect(),
                'topPaths' => collect(),
                'dailyTrend' => [],
                'severityBreakdown' => ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0],
                'blockedIps' => collect(),
                'blockedIpSet' => [],
                'events' => collect(),
                'adminIp' => $adminIp,
                'geoFence' => $geoFence,
                'travelUnlockUrl' => $travelUnlockUrl,
                'countryCatalog' => self::COUNTRY_CATALOG,
                'continentPresets' => self::CONTINENT_PRESETS,
            ]);
        }

        // Purge expired temporary bans
        BlockedIp::whereNotNull('expires_at')->where('expires_at', '<=', now())->delete();

        $threats24h = SecurityEvent::where('created_at', '>=', now()->subHours(24))->count();
        $totalThreats = SecurityEvent::count();
        $criticalCount = SecurityEvent::whereIn('severity', ['critical', 'high'])->count();
        $geoBlockedCount = SecurityEvent::where('attack_type', 'geo_fence_block')->count();
        $blockedIpsCount = BlockedIp::count();
        $totalBlockedHits = (int)BlockedIp::sum('hits_blocked');

        // 1. What attackers were interested in (Intent Breakdown)
        $targetInterests = SecurityEvent::select(
                'target_interest',
                'attack_type',
                DB::raw('count(*) as total_hits'),
                DB::raw('count(distinct ip_address) as unique_ips'),
                DB::raw('max(created_at) as last_seen')
            )
            ->groupBy('target_interest', 'attack_type')
            ->orderByDesc('total_hits')
            ->take(10)
            ->get();

        // 2. Top Attacking IPs
        $topAttackers = SecurityEvent::select(
                'ip_address',
                'country_code',
                'country',
                DB::raw('count(*) as attempts'),
                DB::raw('max(severity) as max_severity'),
                DB::raw('max(created_at) as last_seen')
            )
            ->groupBy('ip_address', 'country_code', 'country')
            ->orderByDesc('attempts')
            ->take(10)
            ->get();

        // 3. Detailed Analysis: Attack Origins by Country
        $byCountry = SecurityEvent::select(
                DB::raw("COALESCE(NULLIF(country_code, ''), 'XX') as country_code"),
                DB::raw("COALESCE(NULLIF(country, ''), 'Unknown') as country"),
                DB::raw('count(*) as total_hits'),
                DB::raw('count(distinct ip_address) as unique_ips'),
                DB::raw('max(created_at) as last_seen')
            )
            ->groupBy('country_code', 'country')
            ->orderByDesc('total_hits')
            ->take(8)
            ->get();

        // 4. Detailed Analysis: Attack Vectors (Type Breakdown)
        $byAttackType = SecurityEvent::select(
                'attack_type',
                DB::raw('count(*) as total_hits'),
                DB::raw('count(distinct ip_address) as unique_ips')
            )
            ->groupBy('attack_type')
            ->orderByDesc('total_hits')
            ->get();

        // 5. Detailed Analysis: Top Probed Paths
        $topPaths = SecurityEvent::select(
                'path',
                'method',
                DB::raw('count(*) as total_hits'),
                DB::raw('count(distinct ip_address) as unique_ips'),
                DB::raw('max(created_at) as last_seen')
            )
            ->groupBy('path', 'method')
            ->orderByDesc('total_hits')
            ->take(8)
            ->get();

        // 6. Detailed Analysis: 7-Day Attack Velocity Timeline
        $dailyTrend = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = now()->subDays($i);
            $dayStart = $day->copy()->startOfDay();
            $dayEnd = $day->copy()->endOfDay();
            $dailyTrend[] = [
                'label' => $day->format('D d'),
                'date' => $day->format('Y-m-d'),
                'count' => SecurityEvent::whereBetween('created_at', [$dayStart, $dayEnd])->count(),
                'critical' => SecurityEvent::whereBetween('created_at', [$dayStart, $dayEnd])
                    ->whereIn('severity', ['critical', 'high'])
                    ->count(),
            ];
        }

        // 7. Severity Breakdown
        $sevRaw = SecurityEvent::select('severity', DB::raw('count(*) as cnt'))
            ->groupBy('severity')
            ->pluck('cnt', 'severity')
            ->all();
        $severityBreakdown = [
            'critical' => (int)($sevRaw['critical'] ?? 0),
            'high' => (int)($sevRaw['high'] ?? 0),
            'medium' => (int)($sevRaw['medium'] ?? 0),
            'low' => (int)($sevRaw['low'] ?? 0),
        ];

        $blockedIps = BlockedIp::orderByDesc('created_at')->get();
        $blockedIpSet = $blockedIps->pluck('ip_address')->flip()->all();

        // Filterable Attack Log
        $query = $this->buildFilteredEventsQuery($request);
        $events = $query->orderByDesc('created_at')->paginate(25)->withQueryString();

        $stats = [
            'threats24h' => $threats24h,
            'totalThreats' => $totalThreats,
            'criticalCount' => $criticalCount,
            'geoBlockedCount' => $geoBlockedCount,
            'blockedIpsCount' => $blockedIpsCount,
            'totalBlockedHits' => $totalBlockedHits,
            'topTarget' => $targetInterests->first()->target_interest ?? 'No threats detected',
        ];

        return view('admin.security', [
            'tablesReady' => true,
            'stats' => $stats,
            'targetInterests' => $targetInterests,
            'topAttackers' => $topAttackers,
            'byCountry' => $byCountry,
            'byAttackType' => $byAttackType,
            'topPaths' => $topPaths,
            'dailyTrend' => $dailyTrend,
            'severityBreakdown' => $severityBreakdown,
            'blockedIps' => $blockedIps,
            'blockedIpSet' => $blockedIpSet,
            'events' => $events,
            'adminIp' => $adminIp,
            'geoFence' => $geoFence,
            'travelUnlockUrl' => $travelUnlockUrl,
            'countryCatalog' => self::COUNTRY_CATALOG,
            'continentPresets' => self::CONTINENT_PRESETS,
        ]);
    }

    public function updateGeoFence(Request $request): RedirectResponse
    {
        $enabled = $request->boolean('geo_fence_enabled');

        $preset = trim((string)$request->input('continent_preset', ''));
        if ($preset !== '' && isset(self::CONTINENT_PRESETS[$preset])) {
            $countries = self::CONTINENT_PRESETS[$preset]['codes'];
        } else {
            $rawCountries = $request->input('allowed_countries', []);
            if (!is_array($rawCountries)) {
                $rawCountries = [];
            }
            $customCodes = preg_split('/[\s,;]+/', strtoupper((string)$request->input('custom_country_codes', '')), -1, PREG_SPLIT_NO_EMPTY);
            $countries = array_values(array_unique(array_filter(
                array_map(fn ($c) => strtoupper(trim((string)$c)), array_merge($rawCountries, $customCodes ?: [])),
                fn ($c) => strlen($c) === 2 && ctype_alpha($c)
            )));
            if (empty($countries)) {
                $countries = ['KE'];
            }
        }

        // Parse whitelisted IPs / CIDRs (newline or comma separated)
        $rawIps = preg_split('/[\r\n,;]+/', (string)$request->input('whitelisted_ips', ''), -1, PREG_SPLIT_NO_EMPTY);
        $validIps = [];
        foreach ($rawIps ?: [] as $entry) {
            $entry = trim($entry);
            if ($entry === '') continue;
            if (filter_var($entry, FILTER_VALIDATE_IP)) {
                $validIps[] = $entry;
            } elseif (str_contains($entry, '/')) {
                [$net, $mask] = explode('/', $entry, 2);
                if (filter_var($net, FILTER_VALIDATE_IP) && is_numeric($mask) && (int)$mask >= 0 && (int)$mask <= 128) {
                    $validIps[] = $net . '/' . (int)$mask;
                }
            }
        }
        $validIps = array_values(array_unique($validIps));

        AppSetting::set('security_geo_fence_enabled', $enabled, 'security');
        AppSetting::set('security_allowed_countries', $countries, 'security');
        AppSetting::set('security_whitelisted_ips', $validIps, 'security');
        SecurityShield::clearGeoFenceCache();

        $countrySummary = implode(', ', $countries);
        $statusText = $enabled ? "ENABLED (Allowed: {$countrySummary})" : 'PAUSED';
        return back()->with('success', "Geo-Fence & IP Whitelist updated — Status: {$statusText}, Trusted IPs: " . count($validIps) . '.');
    }

    public function trustCurrentIp(Request $request): RedirectResponse
    {
        $ip = SecurityShield::resolveIp($request);
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return back()->with('error', 'Could not resolve a valid IP address to trust.');
        }

        $cfg = SecurityShield::getGeoFenceConfig();
        $ips = $cfg['whitelisted_ips'];
        if (!in_array($ip, $ips, true)) {
            $ips[] = $ip;
            AppSetting::set('security_whitelisted_ips', array_values(array_unique($ips)), 'security');
            SecurityShield::clearGeoFenceCache();
        }

        return back()->with('success', "Your current IP ({$ip}) has been added to the Trusted IP Whitelist.");
    }

    public function rotateTravelBypass(): RedirectResponse
    {
        $newKey = Str::random(36);
        AppSetting::set('security_travel_bypass_key', $newKey, 'security');
        return back()->with('success', 'Emergency Travel Unlock Link rotated. Previous bypass links and cookies are now invalid.');
    }

    public function exportReport(Request $request): StreamedResponse|\Illuminate\Http\JsonResponse
    {
        $format = strtolower((string)$request->query('format', 'csv'));
        $events = $this->buildFilteredEventsQuery($request)
            ->orderByDesc('created_at')
            ->limit(2500)
            ->get();

        $dateStamp = now()->format('Y-m-d_His');

        if ($format === 'json') {
            $payload = [
                'generated_at' => now()->toIso8601String(),
                'generated_by' => Auth::user()?->email ?? 'admin',
                'geo_fence' => SecurityShield::getGeoFenceConfig(),
                'filters' => [
                    'severity' => $request->query('severity'),
                    'type' => $request->query('type'),
                    'country' => $request->query('country'),
                    'search' => $request->query('search'),
                ],
                'summary' => [
                    'exported_events' => $events->count(),
                    'total_events_all_time' => SecurityEvent::count(),
                    'active_blocked_ips' => BlockedIp::count(),
                    'total_hits_dropped' => (int)BlockedIp::sum('hits_blocked'),
                ],
                'active_blocked_ips' => BlockedIp::orderByDesc('hits_blocked')->get([
                    'ip_address', 'country_code', 'country', 'attack_type', 'reason', 'hits_blocked', 'is_auto_banned', 'expires_at', 'created_at',
                ]),
                'events' => $events->map(fn (SecurityEvent $e) => [
                    'timestamp' => $e->created_at?->toIso8601String(),
                    'ip_address' => $e->ip_address,
                    'country_code' => $e->country_code,
                    'country' => $e->country,
                    'city' => $e->city,
                    'severity' => $e->severity,
                    'attack_type' => $e->attack_type,
                    'target_interest' => $e->target_interest,
                    'method' => $e->method,
                    'path' => $e->path,
                    'query_string' => $e->query_string,
                    'user_agent' => $e->user_agent,
                    'payload_snippet' => $e->payload_snippet,
                    'blocked' => (bool)$e->blocked,
                ]),
            ];

            return response()->json($payload, 200, [
                'Content-Disposition' => "attachment; filename=\"moviecat-security-forensics-{$dateStamp}.json\"",
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        }

        // Default: CSV Forensic Report
        $filename = "moviecat-security-forensics-{$dateStamp}.csv";
        return response()->streamDownload(function () use ($events) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'Timestamp (UTC)',
                'IP Address',
                'Country Code',
                'Country',
                'City',
                'Severity',
                'Attack Type',
                'Target Interest',
                'Method',
                'Path',
                'Query String',
                'User-Agent',
                'Payload Snippet',
                'Blocked',
            ]);

            foreach ($events as $e) {
                fputcsv($out, [
                    $e->created_at?->format('Y-m-d H:i:s') ?? '',
                    $e->ip_address,
                    $e->country_code ?? '',
                    $e->country ?? '',
                    $e->city ?? '',
                    strtoupper((string)$e->severity),
                    $e->attack_type,
                    $e->target_interest,
                    $e->method,
                    $e->path,
                    $e->query_string ?? '',
                    $e->user_agent ?? '',
                    $e->payload_snippet ?? '',
                    $e->blocked ? 'YES' : 'NO',
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function buildFilteredEventsQuery(Request $request)
    {
        $query = SecurityEvent::query();
        if ($type = $request->query('type')) {
            $query->where('attack_type', $type);
        }
        if ($severity = $request->query('severity')) {
            $query->where('severity', $severity);
        }
        if ($country = strtoupper(trim((string)$request->query('country', '')))) {
            $query->where('country_code', $country);
        }
        if ($search = trim((string)$request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('ip_address', 'like', "%{$search}%")
                  ->orWhere('path', 'like', "%{$search}%")
                  ->orWhere('target_interest', 'like', "%{$search}%")
                  ->orWhere('country', 'like', "%{$search}%")
                  ->orWhere('user_agent', 'like', "%{$search}%");
            });
        }
        return $query;
    }

    public function blockIp(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ip_address' => 'required|ip',
            'reason' => 'nullable|string|max:240',
            'attack_type' => 'nullable|string|max:48',
            'duration_hours' => 'nullable|integer|min:1|max:8760',
        ]);

        $ip = trim($data['ip_address']);
        $adminIp = SecurityShield::resolveIp($request);
        if ($ip === $adminIp || in_array($ip, ['127.0.0.1', '::1'], true)) {
            return back()->with('error', 'Safety check: You cannot block your own current IP address (' . $ip . ').');
        }

        $geo = DeviceController::lookupGeoByIp($ip);

        BlockedIp::ban(
            ip: $ip,
            reason: $data['reason'] ?: 'Manually blocked by administrator',
            attackType: $data['attack_type'] ?: 'manual_ban',
            countryCode: $geo['country_code'] ?? null,
            country: $geo['country'] ?? null,
            isAutoBanned: false,
            durationHours: !empty($data['duration_hours']) ? (int)$data['duration_hours'] : null,
            blockedBy: Auth::user()?->name ?: 'Admin'
        );

        return back()->with('success', "IP {$ip} has been blocked immediately across all endpoints.");
    }

    public function unblockIp(int $id): RedirectResponse
    {
        $record = BlockedIp::find($id);
        if ($record) {
            $ip = $record->ip_address;
            BlockedIp::unban($ip);
            return back()->with('success', "IP {$ip} has been unblocked.");
        }

        return back()->with('error', 'Blocked IP record not found.');
    }

    public function clearLogs(): RedirectResponse
    {
        if (Schema::hasTable('security_events')) {
            SecurityEvent::where('created_at', '<', now()->subDays(7))->delete();
        }
        return back()->with('success', 'Security logs older than 7 days have been cleared.');
    }
}
