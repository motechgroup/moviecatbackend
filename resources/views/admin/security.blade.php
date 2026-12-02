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
            <a href="{{ route('admin.security.export', array_merge(request()->query(), ['format' => 'csv'])) }}" class="px-3.5 py-2 rounded-xl bg-emerald-500/15 hover:bg-emerald-500/25 text-emerald-300 border border-emerald-500/30 text-xs font-bold transition-all flex items-center gap-1.5">
                <span>📥</span>
                <span>Export CSV</span>
            </a>
            <a href="{{ route('admin.security.export', array_merge(request()->query(), ['format' => 'json'])) }}" class="px-3.5 py-2 rounded-xl bg-sky-500/15 hover:bg-sky-500/25 text-sky-300 border border-sky-500/30 text-xs font-bold transition-all flex items-center gap-1.5">
                <span>🧾</span>
                <span>Export JSON</span>
            </a>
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
            <div class="text-slate-400 text-xs font-bold uppercase tracking-wider">Geo-Fence &amp; IP Bans</div>
            <div class="text-3xl font-black text-amber-400 mt-2 font-mono">{{ number_format($stats['blockedIpsCount']) }}</div>
            <div class="text-[11px] text-slate-400 mt-2 pt-2 border-t border-white/5 flex justify-between">
                <span>Geo Blocks / Drops:</span>
                <span class="font-mono text-amber-300 font-bold">{{ number_format($stats['geoBlockedCount'] ?? 0) }} / {{ number_format($stats['totalBlockedHits']) }}</span>
            </div>
        </div>

        <div class="p-5 rounded-3xl glass-panel border border-white/10 hover:border-purple-500/40 transition-all">
            <div class="text-slate-400 text-xs font-bold uppercase tracking-wider">Critical / High Attacks</div>
            <div class="text-3xl font-black text-purple-300 mt-2 font-mono">{{ number_format($stats['criticalCount']) }}</div>
            <div class="text-[11px] text-slate-400 mt-2 pt-2 border-t border-white/5 flex justify-between">
                <span>Auto-Ban Threshold:</span>
                <span class="font-mono text-emerald-400 font-bold">2 hits / 10 min</span>
            </div>
        </div>

        <div class="p-5 rounded-3xl glass-panel border border-white/10 hover:border-teal-500/40 transition-all">
            <div class="text-slate-400 text-xs font-bold uppercase tracking-wider">Active Geo-Fence</div>
            <div class="text-sm font-black mt-2.5 leading-snug {{ ($geoFence['enabled'] ?? true) ? 'text-emerald-400' : 'text-amber-400' }}">
                {{ ($geoFence['enabled'] ?? true) ? 'ENFORCED: ' . implode(', ', $geoFence['allowed_countries'] ?? ['KE']) : 'PAUSED (Global Access)' }}
            </div>
            <div class="text-[11px] text-slate-400 mt-2 pt-2 border-t border-white/5 flex justify-between">
                <span>Trusted IPs:</span>
                <span class="font-mono text-sky-400 font-bold">{{ count($geoFence['whitelisted_ips'] ?? []) }} whitelisted</span>
            </div>
        </div>
    </div>

    <!-- GEO-FENCING & IP FENCING CONTROL CENTER (KENYA DEFAULT + TRAVEL MODE) -->
    <div class="p-6 rounded-3xl glass-panel border border-emerald-500/25 shadow-2xl space-y-5">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 border-b border-white/10 pb-4">
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-base sm:text-lg font-extrabold text-white">🌍 Admin Geo-Fencing &amp; IP Fencing (Travel Mode)</h2>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase {{ ($geoFence['enabled'] ?? true) ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40' : 'bg-amber-500/20 text-amber-300 border border-amber-500/40' }}">
                        {{ ($geoFence['enabled'] ?? true) ? 'Locked to: ' . implode(', ', $geoFence['allowed_countries'] ?? ['KE']) : 'Fence Paused' }}
                    </span>
                </div>
                <p class="text-xs text-slate-400 mt-1">
                    Blocks all non-API web &amp; admin traffic from outside your authorized countries (default: <strong class="text-white">Kenya — KE</strong>). Mobile app API stays open globally. Update your location before travelling or whitelist your IP.
                </p>
            </div>
            <form method="POST" action="{{ route('admin.security.trust-my-ip') }}">
                @csrf
                <button type="submit" class="px-3.5 py-2 rounded-xl bg-sky-500/15 hover:bg-sky-500/25 text-sky-300 border border-sky-500/30 text-xs font-bold transition-all whitespace-nowrap">
                    ✅ Trust My Current IP ({{ $adminIp }})
                </button>
            </form>
        </div>

        <form method="POST" action="{{ route('admin.security.geo-fence') }}" class="grid grid-cols-1 lg:grid-cols-12 gap-5">
            @csrf

            <!-- Left 7 cols: Countries & Continent Travel Presets -->
            <div class="lg:col-span-7 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3 p-3.5 rounded-2xl bg-white/[0.03] border border-white/10">
                    <label class="flex items-center gap-2.5 cursor-pointer">
                        <input type="checkbox" name="geo_fence_enabled" value="1" {{ ($geoFence['enabled'] ?? true) ? 'checked' : '' }} class="w-4 h-4 accent-emerald-500 rounded">
                        <span class="text-xs font-bold text-white">Enforce Country Geo-Fence on Admin &amp; Web Portal</span>
                    </label>
                    <select name="continent_preset" class="px-3 py-1.5 rounded-xl bg-slate-900 border border-white/15 text-xs text-slate-200 focus:outline-none focus:border-emerald-500">
                        <option value="">-- Quick Travel Region Preset --</option>
                        @foreach($continentPresets ?? [] as $pKey => $pInfo)
                            <option value="{{ $pKey }}">{{ $pInfo['label'] }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-2">Allowed Admin Countries (Select Multiple When Travelling)</div>
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                        @php $allowedSet = array_flip($geoFence['allowed_countries'] ?? ['KE']); @endphp
                        @foreach($countryCatalog ?? [] as $code => $name)
                            <label class="flex items-center gap-2 px-2.5 py-2 rounded-xl border text-xs cursor-pointer transition-all {{ isset($allowedSet[$code]) ? 'bg-emerald-500/15 border-emerald-500/40 text-white font-bold' : 'bg-white/[0.02] border-white/10 text-slate-300 hover:bg-white/[0.05]' }}">
                                <input type="checkbox" name="allowed_countries[]" value="{{ $code }}" {{ isset($allowedSet[$code]) ? 'checked' : '' }} class="accent-emerald-500 rounded">
                                <img src="https://flagcdn.com/w40/{{ strtolower($code) }}.png" alt="{{ $code }}" class="w-4 h-3 rounded-sm object-cover shrink-0" onerror="this.style.display='none'">
                                <span class="truncate">{{ $name }}</span>
                                <span class="text-[10px] font-mono text-slate-500 ml-auto">{{ $code }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div>
                    <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Additional ISO-2 Country Codes (Optional, comma-separated e.g. JP, SG, BR)</label>
                    <input type="text" name="custom_country_codes" placeholder="e.g. JP, SG, QA" class="w-full px-3 py-2 rounded-xl bg-white/5 border border-white/10 text-white text-xs font-mono uppercase focus:outline-none focus:border-emerald-500">
                </div>
            </div>

            <!-- Right 5 cols: Trusted IP Whitelist & Emergency Travel Link -->
            <div class="lg:col-span-5 space-y-4 flex flex-col justify-between">
                <div>
                    <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Trusted IP / CIDR Whitelist (One per line — Always Bypass Geo-Fence)</label>
                    <textarea name="whitelisted_ips" rows="5" placeholder="e.g.&#10;197.232.10.25&#10;41.90.0.0/16" class="w-full px-3 py-2.5 rounded-xl bg-white/5 border border-white/10 text-emerald-300 text-xs font-mono focus:outline-none focus:border-emerald-500">{{ implode("\n", $geoFence['whitelisted_ips'] ?? []) }}</textarea>
                    <p class="text-[10px] text-slate-500 mt-1">Supports IPv4, IPv6, and CIDR ranges. Whitelisted IPs can never be auto-banned or geo-blocked.</p>
                </div>

                <button type="submit" class="w-full py-2.5 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 text-white text-xs font-extrabold shadow-lg shadow-emerald-600/25 transition-all">
                    💾 Save Geo-Fence &amp; IP Whitelist
                </button>
            </div>
        </form>

        <!-- Emergency Travel Unlock Link -->
        @if(!empty($travelUnlockUrl))
            <div class="p-4 rounded-2xl bg-amber-500/5 border border-amber-500/20 flex flex-col md:flex-row md:items-center justify-between gap-3">
                <div class="min-w-0 space-y-1">
                    <div class="text-xs font-bold text-amber-300 flex items-center gap-1.5">
                        <span>🔑</span>
                        <span>Emergency Travel Unlock Link (Keep Private — Save in Your Password Manager)</span>
                    </div>
                    <p class="text-[11px] text-slate-400">
                        If you travel abroad unexpectedly before adding your new country, open this secret link once to grant your browser a 24-hour bypass cookie so you can log in and update the fence:
                    </p>
                    <div class="font-mono text-[11px] text-amber-200 bg-black/40 px-3 py-1.5 rounded-lg border border-white/10 truncate select-all" title="{{ $travelUnlockUrl }}">
                        {{ $travelUnlockUrl }}
                    </div>
                </div>
                <form method="POST" action="{{ route('admin.security.rotate-bypass') }}" onsubmit="return confirm('Rotate your emergency travel unlock link? Any old saved link will stop working.')">
                    @csrf
                    <button type="submit" class="px-3.5 py-2 rounded-xl bg-amber-500/15 hover:bg-amber-500/25 text-amber-300 border border-amber-500/30 text-xs font-bold whitespace-nowrap transition-all">
                        🔄 Rotate Secret Key
                    </button>
                </form>
            </div>
        @endif
    </div>

    <!-- DETAILED ATTACK ANALYTICS (7-DAY VELOCITY, ORIGINS, VECTORS & TOP PATHS) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- 7-Day Velocity + Severity Breakdown (6 cols) -->
        <div class="lg:col-span-6 p-6 rounded-3xl glass-panel border border-white/10 shadow-2xl space-y-4">
            <div class="flex items-center justify-between border-b border-white/10 pb-3">
                <div>
                    <h2 class="text-base font-bold text-white">📈 7-Day Attack Velocity &amp; Severity</h2>
                    <p class="text-xs text-slate-400">Daily volume of blocked intrusions vs critical/high exploit probes.</p>
                </div>
                <div class="flex items-center gap-2 text-[10px] font-mono">
                    <span class="px-2 py-0.5 rounded bg-rose-500/20 text-rose-300">CRIT: {{ $severityBreakdown['critical'] ?? 0 }}</span>
                    <span class="px-2 py-0.5 rounded bg-amber-500/20 text-amber-300">HIGH: {{ $severityBreakdown['high'] ?? 0 }}</span>
                    <span class="px-2 py-0.5 rounded bg-sky-500/20 text-sky-300">MED: {{ $severityBreakdown['medium'] ?? 0 }}</span>
                </div>
            </div>

            @php
                $maxDayCount = max(1, collect($dailyTrend ?? [])->max('count') ?? 1);
            @endphp
            <div style="display:flex;align-items:flex-end;justify-content:space-between;gap:10px;height:168px;padding:14px 8px 4px 8px;background:rgba(255,255,255,0.02);border:1px solid rgba(255,255,255,0.06);border-radius:16px;">
                @foreach($dailyTrend ?? [] as $day)
                    @php
                        $totalPx = $day['count'] > 0 ? max(12, (int)round(($day['count'] / $maxDayCount) * 104)) : 4;
                        $critPx = $day['critical'] > 0 ? max(6, (int)round(($day['critical'] / $maxDayCount) * 104)) : 0;
                    @endphp
                    <div style="flex:1;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;height:100%;gap:6px;min-width:0;" title="{{ $day['date'] }}: {{ $day['count'] }} total ({{ $day['critical'] }} critical/high)">
                        <span style="font-size:11px;font-family:ui-monospace,monospace;font-weight:700;color:{{ $day['count'] > 0 ? '#FFFFFF' : '#475569' }};">{{ $day['count'] }}</span>
                        <div style="width:100%;max-width:32px;height:104px;background:rgba(255,255,255,0.04);border:1px solid rgba(255,255,255,0.06);border-radius:8px;overflow:hidden;position:relative;display:flex;align-items:flex-end;">
                            <div style="width:100%;height:{{ $totalPx }}px;background:linear-gradient(180deg, rgba(56,189,248,0.85), rgba(14,165,233,0.45));border-radius:6px 6px 0 0;"></div>
                            @if($critPx > 0)
                                <div style="position:absolute;bottom:0;left:0;right:0;height:{{ min($totalPx, $critPx) }}px;background:linear-gradient(180deg, #F43F5E, #BE123C);border-radius:4px 4px 0 0;"></div>
                            @endif
                        </div>
                        <span style="font-size:10px;font-family:ui-monospace,monospace;color:#94A3B8;white-space:nowrap;">{{ $day['label'] }}</span>
                    </div>
                @endforeach
            </div>
            <div style="display:flex;align-items:center;justify-content:flex-end;gap:14px;font-size:10px;color:#94A3B8;font-family:ui-monospace,monospace;">
                <span style="display:inline-flex;align-items:center;gap:5px;"><span style="width:8px;height:8px;border-radius:2px;background:#38BDF8;display:inline-block;"></span> Total Probes</span>
                <span style="display:inline-flex;align-items:center;gap:5px;"><span style="width:8px;height:8px;border-radius:2px;background:#F43F5E;display:inline-block;"></span> Critical / High</span>
            </div>

            <!-- Attack Vectors Breakdown -->
            <div class="pt-3 border-t border-white/10">
                <div class="text-[10px] font-bold uppercase text-slate-400 mb-2">Attack Vectors (Click to Filter Log)</div>
                <div class="flex flex-wrap gap-1.5">
                    @forelse($byAttackType ?? [] as $vec)
                        <a href="{{ route('admin.security.index', ['type' => $vec->attack_type]) }}" class="px-2.5 py-1 rounded-lg text-[10px] font-mono border transition-all {{ request('type') === $vec->attack_type ? 'bg-rose-500/25 text-white border-rose-500' : 'bg-white/[0.03] text-slate-300 border-white/10 hover:border-rose-500/40' }}">
                            {{ $vec->attack_type }} <strong class="text-rose-300">({{ $vec->total_hits }})</strong>
                        </a>
                    @empty
                        <span class="text-xs text-slate-500">No attack vectors logged yet.</span>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- Attack Origins by Country + Top Probed Paths (6 cols) -->
        <div class="lg:col-span-6 p-6 rounded-3xl glass-panel border border-white/10 shadow-2xl space-y-5">
            <div>
                <div class="flex items-center justify-between border-b border-white/10 pb-2.5 mb-3">
                    <h2 class="text-base font-bold text-white">🗺️ Top Attacking Countries</h2>
                    <span class="text-[10px] font-mono text-slate-400">Click country to filter</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    @forelse($byCountry ?? [] as $cRow)
                        <a href="{{ route('admin.security.index', ['country' => $cRow->country_code]) }}" class="p-2.5 rounded-xl bg-white/[0.025] hover:bg-rose-500/10 border border-white/5 hover:border-rose-500/30 flex items-center justify-between gap-2 transition-all">
                            <div class="flex items-center gap-2 min-w-0">
                                @if($cRow->country_code && strlen($cRow->country_code) === 2 && $cRow->country_code !== 'XX')
                                    <img src="https://flagcdn.com/w40/{{ strtolower($cRow->country_code) }}.png" alt="{{ $cRow->country }}" class="w-4 h-3 rounded-sm object-cover shrink-0" onerror="this.style.display='none'">
                                @endif
                                <span class="text-xs font-bold text-white truncate">{{ $cRow->country }}</span>
                            </div>
                            <span class="text-[10px] font-mono text-rose-300 shrink-0">{{ $cRow->total_hits }} hits • {{ $cRow->unique_ips }} IPs</span>
                        </a>
                    @empty
                        <div class="col-span-2 text-xs text-slate-500 py-3">No country origin data yet.</div>
                    @endforelse
                </div>
            </div>

            <div>
                <div class="flex items-center justify-between border-b border-white/10 pb-2.5 mb-2.5">
                    <h3 class="text-sm font-bold text-white">🔍 Most Probed Endpoints</h3>
                    <span class="text-[10px] font-mono text-slate-400">Hits / Unique IPs</span>
                </div>
                <div class="space-y-1.5 pr-1" style="max-height:170px;overflow-y:auto;">
                    @forelse($topPaths ?? [] as $pRow)
                        <div class="flex items-center justify-between gap-2 text-[11px] font-mono px-2.5 py-1.5 rounded-lg bg-white/[0.02] border border-white/5">
                            <div class="truncate">
                                <span class="text-amber-400 font-bold">{{ $pRow->method }}</span>
                                <span class="text-slate-200">{{ $pRow->path }}</span>
                            </div>
                            <span class="text-rose-300 shrink-0">{{ $pRow->total_hits }} / {{ $pRow->unique_ips }} IPs</span>
                        </div>
                    @empty
                        <div class="text-xs text-slate-500 py-2">No endpoints probed yet.</div>
                    @endforelse
                </div>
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
                <select name="type" class="px-3 py-1.5 rounded-xl bg-slate-900 border border-white/10 text-white text-xs">
                    <option value="">All Attack Types</option>
                    <option value="geo_fence_block" {{ request('type') === 'geo_fence_block' ? 'selected' : '' }}>Geo-Fence Block</option>
                    <option value="env_probe" {{ request('type') === 'env_probe' ? 'selected' : '' }}>Secret / .env Probe</option>
                    <option value="actuator_probe" {{ request('type') === 'actuator_probe' ? 'selected' : '' }}>Actuator / DevOps Probe</option>
                    <option value="shell_probe" {{ request('type') === 'shell_probe' ? 'selected' : '' }}>RCE / Webshell</option>
                    <option value="sqli" {{ request('type') === 'sqli' ? 'selected' : '' }}>SQL Injection</option>
                    <option value="xss" {{ request('type') === 'xss' ? 'selected' : '' }}>XSS</option>
                    <option value="brute_force" {{ request('type') === 'brute_force' ? 'selected' : '' }}>Brute-Force</option>
                    <option value="malicious_bot" {{ request('type') === 'malicious_bot' ? 'selected' : '' }}>Malicious Bot</option>
                    <option value="blocked_ip_hit" {{ request('type') === 'blocked_ip_hit' ? 'selected' : '' }}>Banned IP Hit</option>
                </select>
                <button type="submit" class="px-3.5 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold">Filter</button>
                @if(request()->hasAny(['search', 'severity', 'type', 'country']))
                    <a href="{{ route('admin.security.index') }}" class="px-2.5 py-1.5 rounded-xl bg-white/5 hover:bg-white/10 text-slate-300 text-xs font-semibold">Reset</a>
                @endif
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
