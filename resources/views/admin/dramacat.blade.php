@extends('layouts.app', ['title' => 'DramaCat Shorts Module'])

@section('content')
<div class="space-y-6 max-w-7xl mx-auto">

    <!-- HERO HEADER -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 p-6 sm:p-8 rounded-3xl glass-panel relative overflow-hidden border border-rose-500/20 shadow-2xl">
        <div class="absolute -top-24 -right-24 w-96 h-96 bg-gradient-to-br from-rose-500/15 via-fuchsia-500/10 to-transparent rounded-full blur-3xl pointer-events-none"></div>

        <div class="space-y-2 relative z-10">
            <div class="flex items-center gap-2 flex-wrap">
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-rose-500/15 text-rose-300 border border-rose-500/30">
                    <span class="w-2 h-2 rounded-full bg-rose-400 animate-pulse"></span>
                    DramaCat Standalone Shorts App
                </span>
                <span class="text-xs text-slate-400 font-mono">• {{ $stats['onlineNow'] }} online now</span>
                <span class="text-[11px] font-mono px-2 py-0.5 rounded-md bg-white/5 text-slate-300 border border-white/10">X-App-Id: dramacat</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-black text-white tracking-tight">
                DramaCat Revenue, Users &amp; Telemetry
            </h1>
            <p class="text-xs sm:text-sm text-slate-400 max-w-2xl leading-relaxed">
                Dedicated analytics for your vertical Short Dramas app — revenue across M-Pesa, PayHero &amp; Flutterwave, active users, watch velocity, Vault downloads, and OTA rollout.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 relative z-10">
            <div class="flex items-center gap-2 px-3 py-1.5 rounded-xl bg-white/5 border border-white/10 text-xs text-slate-300">
                <span class="w-2 h-2 rounded-full {{ $vaultSubEnabled ? 'bg-amber-400' : 'bg-slate-500' }}"></span>
                <span>VIP Billing: <strong>{{ $vaultSubEnabled ? 'Active' : 'Free' }}</strong></span>
            </div>
            <div class="flex items-center gap-2 px-3 py-1.5 rounded-xl bg-white/5 border border-white/10 text-xs text-slate-300">
                <span class="w-2 h-2 rounded-full {{ $admobConfigured ? 'bg-emerald-400' : 'bg-amber-400' }}"></span>
                <span>AdMob IDs: <strong>{{ $admobConfigured ? 'Dedicated' : 'Shared' }}</strong></span>
            </div>
            <a href="{{ route('admin.settings.index') }}#dramacat-settings" class="px-4 py-2.5 rounded-xl bg-gradient-to-r from-rose-600 to-pink-600 hover:from-rose-500 hover:to-pink-500 text-white text-xs font-bold shadow-lg shadow-rose-600/30 transition-all">
                DramaCat Settings &rarr;
            </a>
        </div>
    </div>

    <!-- PRIMARY 4-CARD KPI GRID -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">

        <!-- 1. DramaCat Revenue -->
        <div class="p-5 rounded-3xl glass-panel border border-amber-500/20">
            <div class="flex items-center justify-between text-slate-400 text-xs font-bold uppercase tracking-wider">
                <span>DramaCat Revenue</span>
                <span class="px-2 py-0.5 rounded-lg bg-amber-500/15 text-amber-300 font-mono text-[10px]">VIP</span>
            </div>
            <div class="text-2xl sm:text-3xl font-black text-amber-300 mt-2 tracking-tight">
                {{ $stats['currency'] }} {{ number_format($stats['totalRevenue']) }}
            </div>
            <div class="space-y-1.5 mt-3 pt-3 border-t border-white/5 text-[11px]">
                <div class="flex items-center justify-between">
                    <span class="text-emerald-400 font-bold">{{ number_format($stats['activeSubscribers']) }} active VIP</span>
                    <span class="text-slate-400 font-mono">Month: {{ number_format($stats['monthRevenue']) }}</span>
                </div>
                <div class="flex items-center justify-between text-[10px] text-slate-500 font-mono">
                    <span>Today: {{ $stats['currency'] }} {{ number_format($stats['todayRevenue']) }}</span>
                    <span>ARPU: {{ $stats['currency'] }} {{ $stats['arpu'] }}</span>
                </div>
            </div>
        </div>

        <!-- 2. DramaCat Users Fleet -->
        <div class="p-5 rounded-3xl glass-panel border border-rose-500/20">
            <div class="flex items-center justify-between text-slate-400 text-xs font-bold uppercase tracking-wider">
                <span>DramaCat Users</span>
                <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
            </div>
            <div class="text-3xl font-black text-white mt-2 tracking-tight">
                {{ number_format($stats['totalDevices']) }}
            </div>
            <div class="space-y-1.5 mt-3 pt-3 border-t border-white/5 text-[11px]">
                <div class="flex items-center justify-between">
                    <span class="text-emerald-400 font-bold">{{ $stats['onlineNow'] }} online now</span>
                    <span class="text-slate-400 font-mono">{{ $stats['activeToday'] }} DAU</span>
                </div>
                <div class="flex items-center justify-between text-[10px] text-slate-500 font-mono">
                    <span>Android {{ $stats['androidPct'] }}% · iOS {{ $stats['iosPct'] }}%</span>
                    <span>Returning: {{ $stats['returningPct'] }}%</span>
                </div>
            </div>
        </div>

        <!-- 3. Watch Velocity -->
        <div class="p-5 rounded-3xl glass-panel border border-purple-500/20">
            <div class="flex items-center justify-between text-slate-400 text-xs font-bold uppercase tracking-wider">
                <span>Shorts Watch Time</span>
                <span class="text-purple-400 font-mono text-[10px]">{{ $stats['completionRate'] }}% done</span>
            </div>
            <div class="text-3xl font-black text-purple-400 mt-2 tracking-tight">
                {{ $stats['totalWatchTime'] }}
            </div>
            <div class="space-y-1.5 mt-3 pt-3 border-t border-white/5 text-[11px]">
                <div class="flex items-center justify-between">
                    <span class="text-slate-300 font-semibold">{{ number_format($stats['totalCheckpoints']) }} episode plays</span>
                    <span class="text-purple-300 font-mono">{{ $stats['active7d'] }} WAU</span>
                </div>
                <div class="w-full bg-white/5 rounded-full h-1.5 overflow-hidden">
                    <div class="bg-gradient-to-r from-purple-500 to-fuchsia-500 h-full rounded-full" style="width: {{ min(100, $stats['completionRate']) }}%"></div>
                </div>
            </div>
        </div>

        <!-- 4. Vault Downloads -->
        <div class="p-5 rounded-3xl glass-panel border border-orange-500/20">
            <div class="flex items-center justify-between text-slate-400 text-xs font-bold uppercase tracking-wider">
                <span>Vault Downloads</span>
                <span class="text-orange-400 font-mono text-[10px]">OFFLINE</span>
            </div>
            <div class="text-3xl font-black text-orange-400 mt-2 tracking-tight">
                {{ number_format($stats['totalDownloads']) }}
            </div>
            <div class="space-y-1.5 mt-3 pt-3 border-t border-white/5 text-[11px]">
                <div class="flex items-center justify-between">
                    <span class="text-slate-300 font-semibold">{{ $stats['totalDataStored'] }} stored</span>
                    <span class="text-slate-400 font-mono">{{ $stats['paidOrdersCount'] }} paid orders</span>
                </div>
                <div class="text-[10px] text-slate-500 font-mono">Offline vertical episode saves</div>
            </div>
        </div>

    </div>

    <!-- OTA ROLLOUT + PAYMENT GATEWAY BREAKDOWN -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- DramaCat OTA Rollout -->
        <div class="p-5 sm:p-6 rounded-3xl glass-panel border border-emerald-500/20 space-y-4">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm sm:text-base font-extrabold text-white flex items-center gap-2">
                        <span>DramaCat OTA Rollout</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-mono bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">v{{ $ota['target_version'] }}</span>
                    </h2>
                    <p class="text-xs text-slate-400 mt-0.5">Devices running latest DramaCat code.</p>
                </div>
                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold {{ $ota['force_update'] ? 'bg-rose-500/15 text-rose-300 border border-rose-500/30' : 'bg-white/5 text-slate-400 border border-white/10' }}">
                    {{ $ota['force_update'] ? 'Force OTA: ON' : 'Force OTA: OFF' }}
                </span>
            </div>
            <div>
                <div class="flex items-baseline justify-between text-xs mb-2">
                    <span class="text-slate-400">{{ number_format($ota['updated_devices']) }} updated · {{ number_format($ota['outdated_devices']) }} outdated</span>
                    <span class="text-2xl font-black text-emerald-400 font-mono">{{ $ota['rollout_pct'] }}%</span>
                </div>
                <div class="w-full bg-white/5 rounded-full h-2 overflow-hidden">
                    <div class="bg-gradient-to-r from-emerald-500 to-teal-400 h-full rounded-full" style="width: {{ min(100, $ota['rollout_pct']) }}%"></div>
                </div>
            </div>
            @if(!empty($ota['version_breakdown']))
                <div class="flex flex-wrap gap-1.5 pt-1">
                    @foreach($ota['version_breakdown'] as $vb)
                        <span class="px-2.5 py-1 rounded-lg text-[11px] font-mono border {{ $vb['is_latest'] ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30' : 'bg-white/5 text-slate-300 border-white/10' }}">
                            {{ $vb['version'] === 'Unknown' ? 'Unknown' : 'v' . $vb['version'] }}: {{ $vb['count'] }} ({{ $vb['pct'] }}%)
                        </span>
                    @endforeach
                </div>
            @endif
        </div>

        <!-- Payment Gateway Breakdown -->
        <div class="p-5 sm:p-6 rounded-3xl glass-panel border border-white/10 space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-sm sm:text-base font-extrabold text-white">Revenue by Payment Gateway</h2>
                    <p class="text-xs text-slate-400 mt-0.5">Shared M-Pesa, PayHero &amp; Flutterwave billing filtered for DramaCat.</p>
                </div>
                <a href="{{ route('admin.revenue.index') }}" class="text-xs font-bold text-amber-400 hover:underline">All Revenue &rarr;</a>
            </div>
            <div class="space-y-3">
                @foreach($gatewayBreakdown as $gw)
                    <div class="space-y-1">
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-bold text-white">{{ $gw['label'] }} <span class="text-slate-500 font-normal">({{ $gw['count'] }} tx)</span></span>
                            <span class="font-mono text-amber-300 font-bold">{{ $stats['currency'] }} {{ number_format($gw['amount']) }} ({{ $gw['pct'] }}%)</span>
                        </div>
                        <div class="w-full bg-white/5 rounded-full h-1.5 overflow-hidden">
                            <div class="bg-gradient-to-r from-amber-500 to-rose-500 h-full rounded-full" style="width: {{ min(100, $gw['pct']) }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <!-- RECENT TRANSACTIONS + TOP COUNTRIES -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Recent DramaCat Transactions -->
        <div class="lg:col-span-2 p-5 sm:p-6 rounded-3xl glass-panel border border-white/10 space-y-4">
            <h2 class="text-sm sm:text-base font-extrabold text-white">Recent DramaCat VIP Payments</h2>
            @if($recentTransactions->count() > 0)
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="text-[10px] uppercase text-slate-400 border-b border-white/10">
                            <tr>
                                <th class="py-2 pr-3">User</th>
                                <th class="py-2 pr-3">Gateway</th>
                                <th class="py-2 pr-3">Amount</th>
                                <th class="py-2 pr-3">Status</th>
                                <th class="py-2">Date</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/5">
                            @foreach($recentTransactions as $tx)
                                <tr>
                                    <td class="py-2.5 pr-3 font-semibold text-white">{{ $tx->username ?: $tx->device_id }}</td>
                                    <td class="py-2.5 pr-3 uppercase font-mono text-slate-300">{{ $tx->gateway }}</td>
                                    <td class="py-2.5 pr-3 font-mono font-bold text-amber-300">{{ $tx->currency }} {{ number_format((float)$tx->amount) }}</td>
                                    <td class="py-2.5 pr-3">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $tx->status === 'active' ? 'bg-emerald-500/20 text-emerald-300' : ($tx->status === 'pending' ? 'bg-amber-500/20 text-amber-300' : 'bg-white/10 text-slate-400') }}">
                                            {{ strtoupper($tx->status) }}
                                        </span>
                                    </td>
                                    <td class="py-2.5 text-slate-400 font-mono">{{ $tx->created_at?->diffForHumans() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="text-xs text-slate-500 py-4">No DramaCat VIP payments recorded yet. Once DramaCat users subscribe via M-Pesa, PayHero, or Flutterwave, their transactions will appear here automatically.</p>
            @endif
        </div>

        <!-- Top DramaCat Countries -->
        <div class="p-5 sm:p-6 rounded-3xl glass-panel border border-white/10 space-y-4">
            <h2 class="text-sm sm:text-base font-extrabold text-white">Top Countries</h2>
            @if($topCountries->count() > 0)
                <div class="space-y-3">
                    @foreach($topCountries as $c)
                        <div class="space-y-1">
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-semibold text-white">{{ $c->country ?: 'Unknown' }}</span>
                                <span class="font-mono text-slate-300">{{ $c->count }} ({{ $c->percentage }}%)</span>
                            </div>
                            <div class="w-full bg-white/5 rounded-full h-1.5 overflow-hidden">
                                <div class="bg-gradient-to-r from-rose-500 to-pink-500 h-full rounded-full" style="width: {{ min(100, $c->percentage) }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <p class="text-xs text-slate-500 py-4">No country telemetry for DramaCat yet.</p>
            @endif
        </div>
    </div>

    <!-- RECENT DRAMACAT DEVICES -->
    <div class="p-5 sm:p-6 rounded-3xl glass-panel border border-white/10 space-y-4">
        <div class="flex items-center justify-between">
            <h2 class="text-sm sm:text-base font-extrabold text-white">Recent DramaCat Users &amp; Devices</h2>
            <span class="text-xs text-slate-400 font-mono">{{ number_format($stats['totalDevices']) }} total</span>
        </div>
        @if($recentDevices->count() > 0)
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="text-[10px] uppercase text-slate-400 border-b border-white/10">
                        <tr>
                            <th class="py-2 pr-3">User / Handle</th>
                            <th class="py-2 pr-3">Device</th>
                            <th class="py-2 pr-3">Version</th>
                            <th class="py-2 pr-3">Country</th>
                            <th class="py-2 pr-3">Sessions</th>
                            <th class="py-2">Last Active</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @foreach($recentDevices as $dev)
                            <tr>
                                <td class="py-2.5 pr-3">
                                    <a href="{{ route('admin.devices.show', $dev->device_id) }}" class="font-bold text-white hover:text-rose-400">
                                        {{ $dev->display_name }}
                                    </a>
                                </td>
                                <td class="py-2.5 pr-3 text-slate-300">{{ $dev->device_name }} <span class="text-slate-500 uppercase text-[10px]">({{ $dev->platform }})</span></td>
                                <td class="py-2.5 pr-3 font-mono text-emerald-300">v{{ $dev->app_version }}</td>
                                <td class="py-2.5 pr-3 text-slate-300">{{ $dev->country_display }}</td>
                                <td class="py-2.5 pr-3 font-mono text-slate-300">{{ $dev->sessions_count }}</td>
                                <td class="py-2.5 text-slate-400 font-mono">{{ $dev->last_active_at?->diffForHumans() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="text-xs text-slate-500 py-4">No DramaCat devices connected yet. As soon as you launch DramaCat, devices sending <code class="text-teal-300">X-App-Id: dramacat</code> will populate here automatically.</p>
        @endif
    </div>

</div>
@endsection
