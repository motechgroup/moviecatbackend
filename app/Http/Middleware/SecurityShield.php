<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Api\DeviceController;
use App\Models\AppSetting;
use App\Models\BlockedIp;
use App\Models\SecurityEvent;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class SecurityShield
{
    public const TRAVEL_BYPASS_COOKIE = 'mc_admin_travel_pass';

    public function handle(Request $request, Closure $next): Response
    {
        $ip = self::resolveIp($request);

        // Allow local loopback & public crawler verification files (AdMob app-ads.txt, robots.txt, health /up)
        if (
            in_array($ip, ['127.0.0.1', '::1'], true) ||
            ($request->isMethod('GET') && $request->is('app-ads.txt', 'robots.txt', 'up'))
        ) {
            return $next($request);
        }

        $isAdminSession = Auth::check() && Auth::user()?->role === 'admin';
        $isWhitelisted = self::isIpWhitelisted($ip);

        // 0. Emergency Travel Unlock Link (?unlock=<secret>) so travelling admin can never be locked out
        if ($request->is('admin/login') && $request->filled('unlock')) {
            $bypassKey = self::getOrCreateTravelBypassKey();
            $provided = (string)$request->query('unlock');
            if ($bypassKey !== '' && hash_equals($bypassKey, $provided)) {
                $tokenHash = hash_hmac('sha256', $bypassKey, (string)config('app.key'));
                $cookie = Cookie::make(
                    self::TRAVEL_BYPASS_COOKIE,
                    $tokenHash,
                    60 * 24, // 24 hours
                    '/',
                    null,
                    $request->isSecure(),
                    true,
                    false,
                    'Lax'
                );
                return redirect()->route('admin.login')->withCookie($cookie);
            }
        }

        // 1. Instant Block Check for Banned IPs (microsecond cache lookup)
        if (!$isWhitelisted && BlockedIp::isBlocked($ip)) {
            $isAdminSecurity = $request->is('admin/security*') && $isAdminSession;
            if (!$isAdminSecurity) {
                $this->recordBlockedHit($ip, $request);
                return $this->denyResponse($request, 'Access denied. Your IP address has been blocked by MovieCat Security Shield.');
            }
        }

        // 2. Geo-Fencing & IP Fencing for Admin Portal & Non-API Web Endpoints (Kenya default)
        // Mobile API (/api/*), payment checkouts (/checkout/*), and public share previews (/share/*) stay globally accessible
        $isPublicApiOrCheckout = $request->is('api/*', 'checkout/*', 'share/*');
        if (!$isPublicApiOrCheckout && !$isWhitelisted && !$isAdminSession) {
            $geoBlocked = $this->checkGeoFence($ip, $request);
            if ($geoBlocked !== null) {
                return $geoBlocked;
            }
        }

        // 3. Skip payload inspection for authenticated admin dashboard POSTs (settings/banners contain HTML/URLs)
        if ($request->is('admin/*') && $isAdminSession) {
            return $next($request);
        }

        // 4. Inspect request for malicious attack signatures
        $detection = $this->detectThreat($request);
        if ($detection !== null) {
            $this->logAndAutoBan($ip, $request, $detection);
            return $this->denyResponse($request, 'Suspicious request blocked by MovieCat Security Shield.');
        }

        return $next($request);
    }

    public static function resolveIp(Request $request): string
    {
        $candidates = [
            $request->header('CF-Connecting-IP'),
            $request->header('X-Real-IP'),
            explode(',', (string)$request->header('X-Forwarded-For'))[0] ?? null,
            $request->ip(),
        ];

        foreach ($candidates as $cand) {
            $clean = trim((string)$cand);
            if ($clean && filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $clean;
            }
        }

        return (string)($request->ip() ?: '0.0.0.0');
    }

    public static function getGeoFenceConfig(): array
    {
        return Cache::remember('security_geo_fence_config_v1', now()->addMinutes(5), function () {
            try {
                if (!Schema::hasTable('app_settings')) {
                    return [
                        'enabled' => true,
                        'allowed_countries' => ['KE'],
                        'whitelisted_ips' => [],
                    ];
                }

                $enabled = (bool)AppSetting::get('security_geo_fence_enabled', true);
                $countries = AppSetting::get('security_allowed_countries', ['KE']);
                if (!is_array($countries) || empty($countries)) {
                    $countries = ['KE'];
                }
                $countries = array_values(array_unique(array_filter(array_map(
                    fn ($c) => strtoupper(trim((string)$c)),
                    $countries
                ), fn ($c) => strlen($c) === 2)));
                if (empty($countries)) {
                    $countries = ['KE'];
                }

                $ips = AppSetting::get('security_whitelisted_ips', []);
                if (!is_array($ips)) {
                    $ips = [];
                }
                $ips = array_values(array_unique(array_filter(array_map(
                    fn ($v) => trim((string)$v),
                    $ips
                ))));

                return [
                    'enabled' => $enabled,
                    'allowed_countries' => $countries,
                    'whitelisted_ips' => $ips,
                ];
            } catch (Throwable) {
                return [
                    'enabled' => true,
                    'allowed_countries' => ['KE'],
                    'whitelisted_ips' => [],
                ];
            }
        });
    }

    public static function clearGeoFenceCache(): void
    {
        Cache::forget('security_geo_fence_config_v1');
    }

    public static function getOrCreateTravelBypassKey(): string
    {
        try {
            if (!Schema::hasTable('app_settings')) {
                return '';
            }
            $existing = (string)AppSetting::get('security_travel_bypass_key', '');
            if (strlen($existing) >= 24) {
                return $existing;
            }
            $generated = Str::random(36);
            AppSetting::set('security_travel_bypass_key', $generated, 'security');
            return $generated;
        } catch (Throwable) {
            return '';
        }
    }

    public static function isIpWhitelisted(string $ip): bool
    {
        $cfg = self::getGeoFenceConfig();
        foreach ($cfg['whitelisted_ips'] as $entry) {
            if ($entry === $ip) {
                return true;
            }
            if (str_contains($entry, '/') && self::ipInCidr($ip, $entry)) {
                return true;
            }
        }
        return false;
    }

    private static function ipInCidr(string $ip, string $cidr): bool
    {
        $parts = explode('/', $cidr, 2);
        if (count($parts) !== 2) {
            return false;
        }
        [$subnet, $bits] = $parts;
        $bits = (int)$bits;
        $ipBin = @inet_pton($ip);
        $subBin = @inet_pton($subnet);
        if ($ipBin === false || $subBin === false || strlen($ipBin) !== strlen($subBin)) {
            return false;
        }
        $maxBits = strlen($ipBin) * 8;
        if ($bits < 0 || $bits > $maxBits) {
            return false;
        }
        $bytes = intdiv($bits, 8);
        $rem = $bits % 8;
        if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subBin, 0, $bytes)) {
            return false;
        }
        if ($rem > 0) {
            $mask = (~((1 << (8 - $rem)) - 1)) & 0xFF;
            if ((ord($ipBin[$bytes]) & $mask) !== (ord($subBin[$bytes]) & $mask)) {
                return false;
            }
        }
        return true;
    }

    private function hasValidTravelBypassCookie(Request $request): bool
    {
        $cookieVal = (string)$request->cookie(self::TRAVEL_BYPASS_COOKIE, '');
        if ($cookieVal === '') {
            return false;
        }
        $bypassKey = self::getOrCreateTravelBypassKey();
        if ($bypassKey === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $bypassKey, (string)config('app.key'));
        return hash_equals($expected, $cookieVal);
    }

    private function resolveCountryCode(string $ip, Request $request): array
    {
        $cfCode = strtoupper(trim((string)$request->header('CF-IPCountry', '')));
        if (strlen($cfCode) === 2 && !in_array($cfCode, ['XX', 'T1'], true)) {
            return ['country_code' => $cfCode, 'country' => $cfCode, 'city' => null];
        }

        return Cache::remember('waf_geo_ip_' . md5($ip), now()->addHours(12), function () use ($ip) {
            try {
                return DeviceController::lookupGeoByIp($ip);
            } catch (Throwable) {
                return ['country_code' => null, 'country' => null, 'city' => null];
            }
        });
    }

    private function checkGeoFence(string $ip, Request $request): ?Response
    {
        $cfg = self::getGeoFenceConfig();
        if (!$cfg['enabled']) {
            return null;
        }

        if ($this->hasValidTravelBypassCookie($request)) {
            return null;
        }

        // Private / LAN IPs should not be blocked by geo-fence
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }

        $geo = $this->resolveCountryCode($ip, $request);
        $countryCode = strtoupper(trim((string)($geo['country_code'] ?? '')));

        if ($countryCode !== '' && in_array($countryCode, $cfg['allowed_countries'], true)) {
            return null;
        }

        // Log geo-fence block (throttled per IP per 60s to prevent DB flooding)
        try {
            $throttleKey = 'waf_geoblock_' . md5($ip);
            if (!Cache::has($throttleKey) && Schema::hasTable('security_events')) {
                Cache::put($throttleKey, '1', now()->addMinute());
                $allowedLabel = implode(', ', $cfg['allowed_countries']);
                $originLabel = ($geo['country'] ?: ($countryCode ?: 'Unknown Region'));
                SecurityEvent::create([
                    'ip_address' => $ip,
                    'country_code' => $countryCode ?: null,
                    'country' => $geo['country'] ?? ($countryCode ?: 'Unknown'),
                    'city' => $geo['city'] ?? null,
                    'attack_type' => 'geo_fence_block',
                    'severity' => 'high',
                    'target_interest' => "Geo-Fence Blocked ({$originLabel} outside allowed: {$allowedLabel})",
                    'method' => $request->method(),
                    'path' => substr('/' . ltrim((string)$request->path(), '/'), 0, 250),
                    'query_string' => $request->getQueryString() ? substr((string)$request->getQueryString(), 0, 500) : null,
                    'user_agent' => substr((string)$request->userAgent(), 0, 250),
                    'payload_snippet' => "Blocked by Geo-Fence (Allowed: {$allowedLabel})",
                    'blocked' => true,
                ]);
            }

            // Auto-ban persistent foreign probers (5+ geo-blocked requests in 10 minutes)
            $counterKey = 'waf_geohits_' . md5($ip);
            $hits = (int)Cache::get($counterKey, 0) + 1;
            Cache::put($counterKey, $hits, now()->addMinutes(10));
            if ($hits >= 5) {
                BlockedIp::ban(
                    ip: $ip,
                    reason: 'Auto-banned: Repeated Geo-Fence violations from ' . ($geo['country'] ?: ($countryCode ?: 'Outside Allowed Region')),
                    attackType: 'geo_fence_block',
                    countryCode: $countryCode ?: null,
                    country: $geo['country'] ?? null,
                    isAutoBanned: true,
                    durationHours: 168, // 7 days
                    blockedBy: 'Geo-Fence Shield'
                );
            }
        } catch (Throwable) {}

        return $this->denyResponse(
            $request,
            'Access restricted. Administrative access is geo-fenced to authorized regions only.'
        );
    }

    /**
     * Classifies incoming threats and identifies exactly what the attacker was interested in
     */
    private function detectThreat(Request $request): ?array
    {
        $path = '/' . ltrim((string)$request->path(), '/');
        $rawUri = urldecode((string)$request->getRequestUri());
        $query = urldecode((string)$request->getQueryString());
        $ua = (string)$request->userAgent();
        $uaLower = strtolower($ua);
        $pathLower = strtolower($path);
        $uriLower = strtolower($rawUri);

        // A. Automated Vulnerability Scanners (User-Agent)
        $badScanners = [
            'sqlmap', 'nikto', 'nmap', 'masscan', 'zgrab', 'acunetix',
            'nuclei', 'dirbuster', 'gobuster', 'wpscan', 'hydra', 'havij',
            'nessus', 'openvas', 'netsparker', 'burpsuite', 'wfuzz',
            'censys', 'shodan', 'python-requests', 'go-http-client', 'curl/',
        ];
        // Allow curl/go/python on /api/* webhooks, block scanner UAs on web/admin
        $isWebRoute = !$request->is('api/*');
        foreach ($badScanners as $scanner) {
            if (in_array($scanner, ['python-requests', 'go-http-client', 'curl/'], true) && !$isWebRoute) {
                continue;
            }
            if (str_contains($uaLower, $scanner)) {
                return [
                    'attack_type' => 'malicious_bot',
                    'severity' => 'high',
                    'target_interest' => 'Automated Vulnerability Scanning (' . strtoupper(rtrim($scanner, '/')) . ')',
                    'snippet' => 'User-Agent: ' . substr($ua, 0, 180),
                ];
            }
        }

        // B. Secrets, Environment Files, Git Repo, PHPInfo & Config Probing
        if (preg_match('#(\.env|\.git/|\.git$|\.svn|\.hg|\.htaccess|\.htpasswd|composer\.(json|lock)|storage/logs|laravel\.log|id_rsa|\.ssh/|aws/credentials|\.DS_Store|phpinfo\.php|pinfo\.php|info\.php|test\.php|config\.php|debug\.log|backup\.sql|dump\.sql|database\.sqlite)#i', $uriLower, $m)) {
            $interest = match (true) {
                str_contains($uriLower, '.env') => 'Environment Secrets & API Keys (.env)',
                str_contains($uriLower, '.git') => 'Git Source Code & Commit History (.git)',
                str_contains($uriLower, '.sql') || str_contains($uriLower, 'sqlite') => 'Database Backup / Dump Extraction',
                str_contains($uriLower, 'log') => 'Server Application Logs & Debug Info',
                default => 'Server Configuration & Secret Files (' . $m[1] . ')',
            };
            return [
                'attack_type' => 'env_probe',
                'severity' => 'critical',
                'target_interest' => $interest,
                'snippet' => substr($rawUri, 0, 220),
            ];
        }

        // B2. Spring Boot Actuator, DevOps & Debug Endpoint Probing (/actuator/heapdump, /swagger, /telescope, etc.)
        if (preg_match('#(/actuator/|/heapdump|/configprops|/jolokia|/swagger|/api-docs|/_profiler|/telescope|/horizon|/server-status|/debug/default|/solr/|/jenkins/|/manager/html)#i', $pathLower, $m)) {
            return [
                'attack_type' => 'actuator_probe',
                'severity' => 'critical',
                'target_interest' => 'Framework / DevOps Internal Endpoint Probe (' . $m[1] . ')',
                'snippet' => substr($rawUri, 0, 220),
            ];
        }

        // C. Path Traversal / Local File Inclusion
        if (preg_match('#(\.\./|\.\.\\\\|/etc/passwd|/etc/shadow|/proc/self|win\.ini|boot\.ini|php://(input|filter|expect))#i', $uriLower)) {
            return [
                'attack_type' => 'path_traversal',
                'severity' => 'critical',
                'target_interest' => 'Server File System / Local File Inclusion (LFI)',
                'snippet' => substr($rawUri, 0, 220),
            ];
        }

        // D. Webshell / RCE / PHPUnit Exploit Probes
        if (preg_match('#(vendor/phpunit|eval-stdin\.php|shell\.php|c99\.php|r57\.php|alfa\.php|wso\.php|cgi-bin/|xdebug|invokefunction|call_user_func_array|base64_decode\s*\()#i', $uriLower)) {
            return [
                'attack_type' => 'shell_probe',
                'severity' => 'critical',
                'target_interest' => 'Remote Code Execution (RCE) / Webshell Backdoor',
                'snippet' => substr($rawUri, 0, 220),
            ];
        }

        // E. WordPress / CMS / phpMyAdmin Scanners
        if (preg_match('#(wp-login\.php|wp-admin|wp-content|wp-includes|xmlrpc\.php|phpmyadmin|pma/|myadmin|adminer\.php|wlwmanifest\.xml|typo3|joomla)#i', $pathLower)) {
            $interest = str_contains($pathLower, 'phpmyadmin') || str_contains($pathLower, 'adminer') || str_contains($pathLower, 'pma')
                ? 'Database Admin Panel (phpMyAdmin / Adminer)'
                : 'WordPress / CMS Admin & Plugin Exploits';
            return [
                'attack_type' => 'wp_scanner',
                'severity' => 'medium',
                'target_interest' => $interest,
                'snippet' => substr($rawUri, 0, 220),
            ];
        }

        // F. SQL Injection & XSS in Query String or POST Body (skip webhook/sync JSON payloads that legitimately hold movie titles)
        $inspectPayload = $query;
        if (!$request->is('api/v1/subscription/webhook/*') && !$request->is('api/v1/webhooks/*') && !$request->is('api/v1/sync/*') && !$request->is('api/v1/telemetry/*')) {
            $bodyStr = substr((string)$request->getContent(), 0, 2000);
            if ($bodyStr !== '') {
                $inspectPayload .= ' ' . urldecode($bodyStr);
            }
        }

        if ($inspectPayload !== '') {
            if (preg_match('#(\bunion\s+(all\s+)?select\b|\binformation_schema\b|\bsleep\s*\(\s*\d+\s*\)|\bbenchmark\s*\(|\bdrop\s+table\b|\bwaitfor\s+delay\b|(\'|")\s*or\s*(\'|")?1(\'|")?\s*=\s*(\'|")?1)#i', $inspectPayload)) {
                return [
                    'attack_type' => 'sqli',
                    'severity' => 'critical',
                    'target_interest' => 'Database Extraction / SQL Injection on ' . $path,
                    'snippet' => substr(trim($inspectPayload), 0, 240),
                ];
            }

            if (preg_match('#(<\s*script\b|javascript\s*:|on(error|load|mouseover|focus)\s*=|<\s*iframe\b|document\.cookie)#i', $inspectPayload)) {
                return [
                    'attack_type' => 'xss',
                    'severity' => 'high',
                    'target_interest' => 'Cross-Site Scripting (XSS) Injection on ' . $path,
                    'snippet' => substr(trim($inspectPayload), 0, 240),
                ];
            }
        }

        return null;
    }

    private function logAndAutoBan(string $ip, Request $request, array $detection): void
    {
        try {
            if (!Schema::hasTable('security_events')) {
                return;
            }

            $geo = DeviceController::lookupGeoByIp($ip);

            SecurityEvent::create([
                'ip_address' => $ip,
                'country_code' => $geo['country_code'] ?? null,
                'country' => $geo['country'] ?? null,
                'city' => $geo['city'] ?? null,
                'attack_type' => $detection['attack_type'],
                'severity' => $detection['severity'],
                'target_interest' => $detection['target_interest'],
                'method' => $request->method(),
                'path' => substr('/' . ltrim((string)$request->path(), '/'), 0, 250),
                'query_string' => $request->getQueryString() ? substr((string)$request->getQueryString(), 0, 500) : null,
                'user_agent' => substr((string)$request->userAgent(), 0, 250),
                'payload_snippet' => substr((string)($detection['snippet'] ?? ''), 0, 500),
                'blocked' => true,
            ]);

            // Auto-Ban IP if 2+ critical/high attacks occur within 10 minutes
            if (in_array($detection['severity'], ['critical', 'high'], true)) {
                $recentCount = SecurityEvent::where('ip_address', $ip)
                    ->whereIn('severity', ['critical', 'high'])
                    ->where('created_at', '>=', now()->subMinutes(10))
                    ->count();

                if ($recentCount >= 2) {
                    BlockedIp::ban(
                        ip: $ip,
                        reason: 'Auto-banned: ' . $detection['target_interest'] . " ({$recentCount} attempts in 10m)",
                        attackType: $detection['attack_type'],
                        countryCode: $geo['country_code'] ?? null,
                        country: $geo['country'] ?? null,
                        isAutoBanned: true,
                        durationHours: null,
                        blockedBy: 'Auto-WAF'
                    );
                }
            }
        } catch (Throwable) {}
    }

    private function recordBlockedHit(string $ip, Request $request): void
    {
        try {
            if (Schema::hasTable('blocked_ips')) {
                BlockedIp::where('ip_address', $ip)->increment('hits_blocked');
            }
            // Throttle blocked-IP hit logs to at most 1 per minute per IP to prevent log flooding
            $logThrottleKey = 'waf_hit_logged_' . md5($ip);
            if (!Cache::has($logThrottleKey) && Schema::hasTable('security_events')) {
                Cache::put($logThrottleKey, '1', now()->addMinute());
                $geo = DeviceController::lookupGeoByIp($ip);
                SecurityEvent::create([
                    'ip_address' => $ip,
                    'country_code' => $geo['country_code'] ?? null,
                    'country' => $geo['country'] ?? null,
                    'city' => $geo['city'] ?? null,
                    'attack_type' => 'blocked_ip_hit',
                    'severity' => 'medium',
                    'target_interest' => 'Banned IP Re-attempting Access (' . substr('/' . ltrim((string)$request->path(), '/'), 0, 80) . ')',
                    'method' => $request->method(),
                    'path' => substr('/' . ltrim((string)$request->path(), '/'), 0, 250),
                    'query_string' => $request->getQueryString() ? substr((string)$request->getQueryString(), 0, 500) : null,
                    'user_agent' => substr((string)$request->userAgent(), 0, 250),
                    'payload_snippet' => 'Dropped by active IP blocklist',
                    'blocked' => true,
                ]);
            }
        } catch (Throwable) {}
    }

    private function denyResponse(Request $request, string $message): Response
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json([
                'success' => false,
                'error' => 'Forbidden',
                'message' => $message,
            ], 403);
        }

        return response('403 Forbidden — ' . $message, 403, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
