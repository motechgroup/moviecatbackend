<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Api\DeviceController;
use App\Models\BlockedIp;
use App\Models\SecurityEvent;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class SecurityShield
{
    public function handle(Request $request, Closure $next): Response
    {
        $ip = $this->resolveIp($request);

        // Allow local loopback & public crawler verification files (AdMob app-ads.txt & robots.txt)
        if (in_array($ip, ['127.0.0.1', '::1'], true) || ($request->isMethod('GET') && $request->is('app-ads.txt', 'robots.txt'))) {
            return $next($request);
        }

        // 1. Instant Block Check for Banned IPs (microsecond cache lookup)
        if (BlockedIp::isBlocked($ip)) {
            // Never lock out an already-authenticated admin trying to access the security panel
            $isAdminSecurity = $request->is('admin/security*') && Auth::check() && Auth::user()?->role === 'admin';
            if (!$isAdminSecurity) {
                $this->recordBlockedHit($ip, $request);
                return $this->denyResponse($request, 'Access denied. Your IP address has been blocked by MovieCat Security Shield.');
            }
        }

        // 2. Skip payload inspection for authenticated admin dashboard POSTs (settings/banners contain HTML/URLs)
        if ($request->is('admin/*') && Auth::check() && Auth::user()?->role === 'admin') {
            return $next($request);
        }

        // 3. Inspect request for malicious attack signatures
        $detection = $this->detectThreat($request);
        if ($detection !== null) {
            $this->logAndAutoBan($ip, $request, $detection);
            return $this->denyResponse($request, 'Suspicious request blocked by MovieCat Security Shield.');
        }

        return $next($request);
    }

    private function resolveIp(Request $request): string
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
        ];
        foreach ($badScanners as $scanner) {
            if (str_contains($uaLower, $scanner)) {
                return [
                    'attack_type' => 'malicious_bot',
                    'severity' => 'high',
                    'target_interest' => 'Automated Vulnerability Scanning (' . strtoupper($scanner) . ')',
                    'snippet' => 'User-Agent: ' . substr($ua, 0, 180),
                ];
            }
        }

        // B. Secrets, Environment Files, Git Repo & Config Probing
        if (preg_match('#(\.env|\.git/|\.git$|\.svn|\.hg|\.htaccess|\.htpasswd|composer\.(json|lock)|storage/logs|laravel\.log|id_rsa|\.ssh/|aws/credentials|\.DS_Store|phpinfo\.php|info\.php|debug\.log|backup\.sql|dump\.sql|database\.sqlite)#i', $uriLower, $m)) {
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
            if (preg_match('#(\bunion\s+(all\s+)?select\b|\binformation_schema\b|\bsleep\s*\(\s*\d+\s*\)|\bbenchmark\s*\(|\bdrop\s+table\b|\bwaitfor\s+delay\b|(\'|")\s*or\s*(\'|")?1(\'|")?\s*=\s*(\'|")?1)#i', $inspectPayload, $m)) {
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

            // Auto-Ban IP if 3+ critical/high attacks occur within 10 minutes
            if (in_array($detection['severity'], ['critical', 'high'], true)) {
                $recentCount = SecurityEvent::where('ip_address', $ip)
                    ->whereIn('severity', ['critical', 'high'])
                    ->where('created_at', '>=', now()->subMinutes(10))
                    ->count();

                if ($recentCount >= 3) {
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

        return response('403 Forbidden', 403, ['Content-Type' => 'text/plain']);
    }
}
