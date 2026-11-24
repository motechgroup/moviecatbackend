<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Api\DeviceController;
use App\Http\Controllers\Controller;
use App\Models\BlockedIp;
use App\Models\SecurityEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class SecurityController extends Controller
{
    public function index(Request $request): View
    {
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
                    'topTarget' => 'None yet',
                ],
                'targetInterests' => collect(),
                'topAttackers' => collect(),
                'blockedIps' => collect(),
                'events' => collect(),
                'adminIp' => $request->ip(),
            ]);
        }

        // Purge expired temporary bans
        BlockedIp::whereNotNull('expires_at')->where('expires_at', '<=', now())->delete();

        $threats24h = SecurityEvent::where('created_at', '>=', now()->subHours(24))->count();
        $totalThreats = SecurityEvent::count();
        $criticalCount = SecurityEvent::whereIn('severity', ['critical', 'high'])->count();
        $blockedIpsCount = BlockedIp::count();
        $totalBlockedHits = (int)BlockedIp::sum('hits_blocked');

        // What attackers were interested in (Intelligence Breakdown)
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

        // Top Attacking IPs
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

        $blockedIps = BlockedIp::orderByDesc('created_at')->get();
        $blockedIpSet = $blockedIps->pluck('ip_address')->flip()->all();

        // Filterable Attack Log
        $query = SecurityEvent::query();
        if ($type = $request->query('type')) {
            $query->where('attack_type', $type);
        }
        if ($severity = $request->query('severity')) {
            $query->where('severity', $severity);
        }
        if ($search = trim((string)$request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('ip_address', 'like', "%{$search}%")
                  ->orWhere('path', 'like', "%{$search}%")
                  ->orWhere('target_interest', 'like', "%{$search}%")
                  ->orWhere('country', 'like', "%{$search}%");
            });
        }

        $events = $query->orderByDesc('created_at')->paginate(25)->withQueryString();

        $stats = [
            'threats24h' => $threats24h,
            'totalThreats' => $totalThreats,
            'criticalCount' => $criticalCount,
            'blockedIpsCount' => $blockedIpsCount,
            'totalBlockedHits' => $totalBlockedHits,
            'topTarget' => $targetInterests->first()->target_interest ?? 'No threats detected',
        ];

        return view('admin.security', [
            'tablesReady' => true,
            'stats' => $stats,
            'targetInterests' => $targetInterests,
            'topAttackers' => $topAttackers,
            'blockedIps' => $blockedIps,
            'blockedIpSet' => $blockedIpSet,
            'events' => $events,
            'adminIp' => $request->ip(),
        ]);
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
        if ($ip === $request->ip() || in_array($ip, ['127.0.0.1', '::1'], true)) {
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
