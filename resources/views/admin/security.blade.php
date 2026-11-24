@extends('layouts.app', ['title' => 'Security Shield & Intrusion Prevention'])

@section('content')
<div class="space-y-6 max-w-7xl mx-auto">

    <!-- HERO HEADER -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 p-6 sm:p-8 rounded-3xl glass-panel relative overflow-hidden border border-rose-500/25 shadow-2xl">
        <div class="absolute -top-24 -right-24 w-96 h-96 bg-gradient-to-br from-rose-500/15 via-amber-500/10 to-transparent rounded-full blur-3xl pointer-events-none"></div>

        <div class="space-y-2 relative z-10">
            <div class="flex items-center gap-2 flex-wrap">
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
                    <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                    WAF &amp; Auto-Ban Shield Active
                </span>
                <span class="text-xs text-slate-400 font-mono">• Your IP: {{ $adminIp }} (Protected)</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-black text-white tracking-tight">
                🛡️ Security Shield &amp; Threat Intelligence
            </h1>
            <p class="text-xs sm:text-sm text-slate-400 max-w-2xl leading-relaxed">
                Real-time Web Application Firewall (WAF) inspecting every incoming request for SQLi, XSS, <code class="text-rose-300">.env</code>/secret probes, RCE webshells, path traversal, and admin brute-force attacks — with automatic IP banning and attacker intent reporting.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 relative z-10">
            <form method="POST" action="{{ route('admin.security.clear-logs') }}" onsubmit="return confirm('Clear security logs older than 7 days?')">
                @csrf
                @method('DELETE')
                <button type="submit" class="px-3.5 py-2 rounded-xl bg-white/5 hover:bg-white/10 text-slate-300 border border-white/10 text-xs font-bold transition-all">
                    🧹 Clear Old Logs (7d+)
                </button>
            </form>
        </div>
    </div>

    @if(session('success'))
        <div class="p-4 rounded-2xl bg-emerald-500/15 border border-emerald-500/30 text-emerald-300 text-xs font-bold">
            ✔ {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="p-4 rounded-2xl bg-rose-500/15 border border-rose-500/30 text-rose-300 text-xs font-bold">
            ✘ {{ session('error') }}
        </div>
    @endif

    @if(!$tablesReady)
        <div class="p-6 rounded-3xl bg-amber-500/10 border border-amber-500/30 text-amber-200 text-sm">
            <strong>Migration Required:</strong> Run <code class="bg-black/40 px-2 py-1 rounded">php artisan migrate --force</code> on your server to activate the Security Shield database tables.
        </div>
    @else

    <!-- 4-CARD SECURITY KPI ROW -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="p-5 rounded-3xl glass-panel border border-white/10 hover:border-rose-500/40 transition-all">
            <div class="text-slate-400 text-xs font-bold uppercase tracking-wider">Threats Blocked (24h)</div>
            <div class="text-3xl font-black text-rose-400 mt-2 font-mono">{{ number_format($stats['threats24h']) }}</div>
            <div class="text-[11px] text-slate-400 mt-2 pt-2 border-t border-white/5 flex justify-between">
                <span>All-Time Logged:</span>
                <span class="font-mono text-white font-bold">{{ number_format($stats['totalThreats']) }}</span>
            </div>
        </div>

        <div class="p-5 rounded-3xl glass-panel border border-white/10 hover:border-amber-500/40 transition-all">
            <div class="text-slate-400 text-xs font-bold uppercase tracking-wider">Active Blocked IPs</div>
            <div class="text-3xl font-black text-amber-400 mt-2 font-mono">{{ number_format($stats['blockedIpsCount']) }}</div>
            <div class="text-[11px] text-slate-400 mt-2 pt-2 border-t border-white/5 flex justify-between">
                <span>Total Blocked Hits:</span>
                <span class="font-mono text-amber-300 font-bold">{{ number_format($stats['totalBlockedHits']) }}</span>
            </div>
        </div>

        <div class="p-5 rounded-3xl glass-panel border border-white/10 hover:border-purple-500/40 transition-all">
            <div class="text-slate-400 text-xs font-bold uppercase tracking-wider">Critical / High Attacks</div>
            <div class="text-3xl font-black text-purple-300 mt-2 font-mono">{{ number_format($stats['criticalCount']) }}</div>
            <div class="text-[11px] text-slate-400 mt-2 pt-2 border-t border-white/5 flex justify-between">
                <span>Auto-Ban Threshold:</span>
                <span class="font-mono text-emerald-400 font-bold">3 hits / 10 min</span>
            </div>
        </div>

        <div class="p-5 rounded-3xl glass-panel border border-white/10 hover:border-teal-500/40 transition-all">
            <div class="text-slate-400 text-xs font-bold uppercase tracking-wider">Top Attacker Target</div>
            <div class="text-sm font-black text-white mt-2.5 leading-snug line-clamp-2">{{ $stats['topTarget'] }}</div>
            <div class="text-[11px] text-slate-400 mt-2 pt-2 border-t border-white/5 flex justify-between">
                <span>Protection Status:</span>
                <span class="font-mono text-emerald-400 font-bold">100% Enforced</span>
            </div>
        </div>
    </div>

    <!-- ATTACKER INTENT INTELLIGENCE + MANUAL IP BLOCKER -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Left 7 Cols: What Attackers Were Interested In -->
        <div class="lg:col-span-7 p-6 rounded-3xl glass-panel border border-white/10 shadow-2xl space-y-4">
            <div class="flex items-center justify-between border-b border-white/10 pb-3">
                <div>
                    <h2 class="text-base font-bold text-white">🎯 What Attackers Were Interested In</h2>
                    <p class="text-xs text-slate-400">Classified breakdown of assets, secrets, and vulnerabilities probed on your backend.</p>
                </div>
                <span class="px-2.5 py-1 rounded-lg text-[10px] font-mono font-bold bg-rose-500/15 text-rose-300 border border-rose-500/30">Intent Report</span>
            </div>

            <div class="space-y-3">
                @php $maxHits = max(1, (int)($targetInterests->max('total_hits') ?? 1)); @endphp
                @forelse($targetInterests as $ti)
                    @php $pct = round(($ti->total_hits / $maxHits) * 100); @endphp
                    <div class="p-3 rounded-2xl bg-white/[0.025] border border-white/5 space-y-1.5">
                        <div class="flex items-center justify-between gap-2 text-xs">
                            <span class="font-bold text-white truncate">{{ $ti->target_interest }}</span>
                            <span class="font-mono text-rose-300 font-bold shrink-0">{{ number_format($ti->total_hits) }} hits • {{ $ti->unique_ips }} IPs</span>
                        </div>
                        <div class="w-full h-1.5 rounded-full bg-white/5 overflow-hidden">
                            <div class="h-full rounded-full bg-gradient-to-r from-rose-500 to-amber-400" style="width: {{ max(4, $pct) }}%"></div>
                        </div>
                    </div>
                @empty
                    <div class="py-10 text-center text-xs text-emerald-400 font-semibold">
                        🛡️ Clean perimeter — no malicious probes recorded yet.
                    </div>
                @endforelse
            </div>
        </div>

        <!-- Right 5 Cols: Manual IP Blocker & Active Ban List -->
        <div class="lg:col-span-5 p-6 rounded-3xl glass-panel border border-white/10 shadow-2xl space-y-4">
            <div class="border-b border-white/10 pb-3">
                <h2 class="text-base font-bold text-white">🚫 Block Malicious IP</h2>
                <p class="text-xs text-slate-400">Instantly drop all traffic from an IP at the edge middleware.</p>
            </div>

            <form method="POST" action="{{ route('admin.security.block') }}" class="space-y-3">
                @csrf
                <div>
                    <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">IP Address (IPv4 or IPv6)</label>
                    <input type="text" name="ip_address" required placeholder="e.g. 185.220.101.42" class="w-full px-3 py-2 rounded-xl bg-white/5 border border-white/10 text-white text-xs font-mono focus:outline-none focus:border-rose-500">
                </div>
                <div class="grid grid-cols-2 gap-2.5">
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Reason</label>
                        <input type="text" name="reason" placeholder="Malicious scanner" class="w-full px-3 py-2 rounded-xl bg-white/5 border border-white/10 text-white text-xs focus:outline-none focus:border-rose-500">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Duration</label>
                        <select name="duration_hours" class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-white/10 text-white text-xs focus:outline-none focus:border-rose-500">
                            <option value="">Permanent Ban</option>
                            <option value="24">24 Hours</option>
                            <option value="168">7 Days</option>
                            <option value="720">30 Days</option>
                        </select>
                    </div>
                </div>
                <button type="submit" class="w-full py-2.5 rounded-xl bg-gradient-to-r from-rose-600 to-red-600 hover:from-rose-500 hover:to-red-500 text-white text-xs font-extrabold shadow-lg shadow-rose-600/30 transition-all">
                    🚫 Block IP Immediately
                </button>
            </form>

            <!-- Active Blocked IPs -->
            <div class="pt-3 border-t border-white/10 space-y-2">
                <div class="flex items-center justify-between text-[11px] font-bold text-slate-400 uppercase">
                    <span>Active Blocked IPs ({{ $blockedIps->count() }})</span>
                    <span>Hits Dropped</span>
                </div>
                <div class="space-y-2 max-h-[240px] overflow-y-auto pr-1">
                    @forelse($blockedIps as $ban)
                        <div class="p-3 rounded-xl bg-rose-500/5 border border-rose-500/20 flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5">
                                    @if($ban->country_code && strlen($ban->country_code) === 2 && strtoupper($ban->country_code) !== 'XX')
                                        <img src="https://flagcdn.com/w40/{{ strtolower($ban->country_code) }}.png" alt="{{ $ban->country }}" class="w-4 h-3 rounded-sm object-cover shrink-0" onerror="this.style.display='none'">
                                    @endif
                                    <span class="font-mono text-xs font-bold text-rose-300">{{ $ban->ip_address }}</span>
                                    @if($ban->is_auto_banned)
                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-amber-500/20 text-amber-300">AUTO</span>
                                    @endif
                                </div>
                                <div class="text-[10px] text-slate-400 truncate mt-0.5">{{ $ban->reason }}</div>
                                <div class="text-[9px] text-slate-500 font-mono mt-0.5">
                                    {{ $ban->hits_blocked }} hits dropped • {{ $ban->expires_at ? 'Expires ' . $ban->expires_at->diffForHumans() : 'Permanent' }}
                                </div>
                            </div>
                            <form method="POST" action="{{ route('admin.security.unblock', $ban->id) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-white/5 hover:bg-emerald-500/20 text-slate-300 hover:text-emerald-300 border border-white/10 text-[10px] font-bold transition-all shrink-0">
                                    Unblock
                                </button>
                            </form>
                        </div>
                    @empty
                        <div class="py-4 text-center text-xs text-slate-500">No IPs are currently blocked.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <!-- LIVE INTRUSION & ATTACK REPORT TABLE -->
    <div class="p-6 rounded-3xl glass-panel border border-white/10 shadow-2xl space-y-4">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
            <div>
                <h2 class="text-base sm:text-lg font-bold text-white">📋 Attacker Activity &amp; Intrusion Log</h2>
                <p class="text-xs text-slate-400">Detailed forensic report of every blocked probe, payload, and attacker IP.</p>
            </div>
            <form method="GET" action="{{ route('admin.security.index') }}" class="flex flex-wrap items-center gap-2">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Search IP, path, target..." class="px-3 py-1.5 rounded-xl bg-white/5 border border-white/10 text-white text-xs focus:outline-none focus:border-rose-500">
                <select name="severity" class="px-3 py-1.5 rounded-xl bg-slate-900 border border-white/10 text-white text-xs">
                    <option value="">All Severities</option>
                    <option value="critical" {{ request('severity') === 'critical' ? 'selected' : '' }}>Critical</option>
                    <option value="high" {{ request('severity') === 'high' ? 'selected' : '' }}>High</option>
                    <option value="medium" {{ request('severity') === 'medium' ? 'selected' : '' }}>Medium</option>
                </select>
                <button type="submit" class="px-3.5 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold">Filter</button>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-white/10 text-[10px] uppercase tracking-wider text-slate-400">
                        <th class="py-3 px-3">Time</th>
                        <th class="py-3 px-3">Attacker IP &amp; Origin</th>
                        <th class="py-3 px-3">Severity</th>
                        <th class="py-3 px-3">What They Were Interested In</th>
                        <th class="py-3 px-3">Path / Payload</th>
                        <th class="py-3 px-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-white/5">
                    @forelse($events as $ev)
                        @php
                            $sevClass = match($ev->severity) {
                                'critical' => 'bg-rose-500/20 text-rose-300 border-rose-500/40',
                                'high' => 'bg-amber-500/20 text-amber-300 border-amber-500/40',
                                default => 'bg-sky-500/20 text-sky-300 border-sky-500/40',
                            };
                            $isAlreadyBlocked = isset($blockedIpSet[$ev->ip_address]);
                        @endphp
                        <tr class="hover:bg-white/[0.02] transition-colors">
                            <td class="py-3 px-3 font-mono text-[11px] text-slate-400 whitespace-nowrap">
                                {{ $ev->created_at->diffForHumans() }}
                                <div class="text-[9px] text-slate-500">{{ $ev->created_at->format('M d H:i:s') }}</div>
                            </td>
                            <td class="py-3 px-3">
                                <div class="flex items-center gap-1.5">
                                    @if($ev->country_code && strlen($ev->country_code) === 2 && strtoupper($ev->country_code) !== 'XX')
                                        <img src="https://flagcdn.com/w40/{{ strtolower($ev->country_code) }}.png" alt="{{ $ev->country }}" class="w-4 h-3 rounded-sm object-cover shrink-0" onerror="this.style.display='none'">
                                    @endif
                                    <span class="font-mono font-bold text-white">{{ $ev->ip_address }}</span>
                                </div>
                                <div class="text-[10px] text-slate-400">{{ $ev->city ? $ev->city . ', ' : '' }}{{ $ev->country ?: 'Unknown' }}</div>
                            </td>
                            <td class="py-3 px-3 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-extrabold uppercase border {{ $sevClass }}">
                                    {{ $ev->severity }}
                                </span>
                                <div class="text-[9px] font-mono text-slate-500 mt-0.5">{{ $ev->attack_type }}</div>
                            </td>
                            <td class="py-3 px-3">
                                <div class="font-bold text-rose-200">{{ $ev->target_interest }}</div>
                                <div class="text-[10px] text-slate-500 truncate max-w-[240px]" title="{{ $ev->user_agent }}">{{ $ev->user_agent ?: 'No User-Agent' }}</div>
                            </td>
                            <td class="py-3 px-3 font-mono text-[11px] text-slate-300 max-w-[260px]">
                                <div class="truncate" title="{{ $ev->method }} {{ $ev->path }}">
                                    <span class="text-amber-400 font-bold">{{ $ev->method }}</span> {{ $ev->path }}
                                </div>
                                @if($ev->payload_snippet)
                                    <div class="text-[10px] text-slate-500 truncate" title="{{ $ev->payload_snippet }}">{{ $ev->payload_snippet }}</div>
                                @endif
                            </td>
                            <td class="py-3 px-3 text-right whitespace-nowrap">
                                @if($isAlreadyBlocked)
                                    <span class="px-2.5 py-1 rounded-lg bg-rose-500/15 text-rose-300 border border-rose-500/30 text-[10px] font-bold">Banned</span>
                                @elseif($ev->ip_address !== $adminIp)
                                    <form method="POST" action="{{ route('admin.security.block') }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="ip_address" value="{{ $ev->ip_address }}">
                                        <input type="hidden" name="attack_type" value="{{ $ev->attack_type }}">
                                        <input type="hidden" name="reason" value="Blocked from log: {{ $ev->target_interest }}">
                                        <button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-600/20 hover:bg-rose-600 text-rose-300 hover:text-white border border-rose-500/40 text-[10px] font-bold transition-all">
                                            🚫 Block IP
                                        </button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-12 text-center text-xs text-slate-400">
                                No security incidents match your filter. Your backend perimeter is clean.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($events instanceof \Illuminate\Pagination\LengthAwarePaginator && $events->hasPages())
            <div class="pt-4 border-t border-white/5">
                {{ $events->links() }}
            </div>
        @endif
    </div>

    @endif
</div>
@endsection
