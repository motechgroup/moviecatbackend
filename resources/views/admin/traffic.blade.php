@extends('layouts.app', ['title' => 'Global Users Region & Traffic Telemetry'])

@section('content')
<div class="space-y-6 max-w-7xl mx-auto">

    <!-- HERO HEADER -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 p-6 sm:p-8 rounded-3xl glass-panel relative overflow-hidden border border-white/10 shadow-2xl">
        <div class="absolute -top-24 -right-24 w-96 h-96 bg-gradient-to-br from-teal-500/10 via-cyan-500/10 to-transparent rounded-full blur-3xl pointer-events-none"></div>

        <div class="space-y-2 relative z-10">
            <div class="flex items-center gap-2 flex-wrap">
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-teal-500/15 text-teal-300 border border-teal-500/30">
                    <span class="w-2 h-2 rounded-full bg-teal-400 animate-pulse"></span>
                    Live Geo Routing Active
                </span>
                <span class="text-xs text-slate-400 font-mono">• Edge Telemetry & Distribution</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-black text-white tracking-tight flex items-center gap-3">
                <span>🌍 Users Region & Traffic Module</span>
            </h1>
            <p class="text-xs sm:text-sm text-slate-400 max-w-2xl leading-relaxed">
                Geographic audience density, active regional footprints, city-level streaming velocity, estimated CDN egress traffic, and real-time edge connection telemetry.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 relative z-10">
            <button type="button" onclick="toggleLiveAutoRefresh()" id="btn-live-sync" class="px-3.5 py-2 rounded-xl bg-emerald-500/15 hover:bg-emerald-500/25 text-emerald-300 border border-emerald-500/35 text-xs font-bold transition-all flex items-center gap-2" title="Automatically refreshes live traffic & map pins every 15 seconds while this page is open">
                <span id="live-sync-dot" class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                <span id="live-sync-label">Live Auto-Refresh: ON</span>
                <span id="live-sync-time" class="text-[10px] font-mono text-emerald-200/80 border-l border-emerald-500/30 pl-2">{{ now()->format('H:i:s') }}</span>
            </button>
            <a href="{{ route('admin.devices.index') }}" class="px-3.5 py-2 rounded-xl bg-white/5 hover:bg-white/10 text-slate-300 border border-white/10 text-xs font-bold transition-all flex items-center gap-1.5">
                <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                <span>Fleet Devices</span>
            </a>
            <a href="{{ route('admin.dashboard') }}" class="px-4 py-2 rounded-xl bg-gradient-to-r from-teal-600 to-cyan-600 hover:from-teal-500 hover:to-cyan-500 text-white text-xs font-bold shadow-lg shadow-teal-600/30 transition-all flex items-center gap-1.5">
                <span>Dashboard Overview</span>
                <span class="text-xs">&rarr;</span>
            </a>
        </div>
    </div>

    <!-- PRIMARY 4-CARD REGIONAL KPI ROW -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">

        <!-- 1. Reachable Countries -->
        <div class="p-5 rounded-3xl glass-panel relative overflow-hidden border border-white/10 group hover:border-teal-500/40 transition-all">
            <div class="flex items-center justify-between text-slate-400 text-xs font-bold uppercase tracking-wider">
                <span>Global Reach</span>
                <div class="w-8 h-8 rounded-xl bg-teal-500/10 text-teal-400 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
            </div>
            <div class="text-3xl font-black text-white mt-2 tracking-tight">
                <span id="kpi-total-countries">{{ $stats['totalCountries'] }}</span> <span class="text-xs text-teal-400 font-mono font-normal">Countries</span>
            </div>
            <div class="space-y-1 mt-3 pt-3 border-t border-white/5 text-[11px]">
                <div class="flex items-center justify-between text-slate-300">
                    <span>Kenya (Domestic):</span>
                    <span class="font-bold text-teal-400 font-mono">{{ $stats['domesticPct'] }}% ({{ $stats['domesticDevices'] }})</span>
                </div>
                <div class="flex items-center justify-between text-slate-400 text-[10px]">
                    <span>International:</span>
                    <span class="font-mono text-cyan-300">{{ $stats['internationalPct'] }}% ({{ $stats['internationalDevices'] }})</span>
                </div>
            </div>
        </div>

        <!-- 2. Active Metropolitan Cities -->
        <div class="p-5 rounded-3xl glass-panel relative overflow-hidden border border-white/10 group hover:border-cyan-500/40 transition-all">
            <div class="flex items-center justify-between text-slate-400 text-xs font-bold uppercase tracking-wider">
                <span>Active Cities</span>
                <div class="w-8 h-8 rounded-xl bg-cyan-500/10 text-cyan-400 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                </div>
            </div>
            <div class="text-3xl font-black text-white mt-2 tracking-tight">
                <span id="kpi-total-cities">{{ $stats['totalCities'] }}</span> <span class="text-xs text-cyan-400 font-mono font-normal">Cities</span>
            </div>
            <div class="space-y-1 mt-3 pt-3 border-t border-white/5 text-[11px]">
                <div class="flex items-center justify-between text-slate-300">
                    <span>Active Fleet:</span>
                    <span id="kpi-total-devices" class="font-bold text-white font-mono">{{ number_format($stats['totalDevices']) }} devices</span>
                </div>
                <div class="flex items-center justify-between text-slate-400 text-[10px]">
                    <span>Total Audience Sessions:</span>
                    <span id="kpi-total-sessions" class="font-mono text-slate-300">{{ number_format($stats['totalSessions']) }}</span>
                </div>
            </div>
        </div>

        <!-- 3. Network Egress & Bandwidth -->
        <div class="p-5 rounded-3xl glass-panel relative overflow-hidden border border-white/10 group hover:border-emerald-500/40 transition-all">
            <div class="flex items-center justify-between text-slate-400 text-xs font-bold uppercase tracking-wider">
                <span>Estimated Bandwidth Egress</span>
                <div class="w-8 h-8 rounded-xl bg-emerald-500/10 text-emerald-400 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                </div>
            </div>
            <div id="kpi-total-bandwidth" class="text-3xl font-black text-emerald-400 mt-2 tracking-tight">
                {{ $stats['totalBandwidth'] }}
            </div>
            <div class="space-y-1 mt-3 pt-3 border-t border-white/5 text-[11px]">
                <div class="flex items-center justify-between text-slate-300">
                    <span>Edge Acceleration:</span>
                    <span class="font-bold text-emerald-400 font-mono">Cloudflare CDN</span>
                </div>
                <div class="flex items-center justify-between text-slate-400 text-[10px]">
                    <span>Total Stream Time:</span>
                    <span class="font-mono text-slate-300">{{ $stats['totalWatchTime'] }}</span>
                </div>
            </div>
        </div>

        <!-- 4. Top Country Velocity -->
        <div class="p-5 rounded-3xl glass-panel relative overflow-hidden border border-white/10 group hover:border-purple-500/40 transition-all">
            <div class="flex items-center justify-between text-slate-400 text-xs font-bold uppercase tracking-wider">
                <span>Top Regional Hub</span>
                <div class="w-8 h-8 rounded-xl bg-purple-500/10 text-purple-400 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                </div>
            </div>
            @php
                $topCountry = $countries->first();
            @endphp
            <div class="text-2xl sm:text-3xl font-black text-purple-300 mt-2 tracking-tight truncate flex items-center gap-2.5">
                @if($topCountry && !empty($topCountry->country_code) && strlen($topCountry->country_code) === 2 && strtoupper($topCountry->country_code) !== 'XX')
                    <img src="https://flagcdn.com/w40/{{ strtolower($topCountry->country_code) }}.png" alt="{{ $topCountry->country }}" class="w-7 h-5 rounded object-cover shadow shrink-0" onerror="this.style.display='none'">
                @endif
                <span class="truncate">{{ $topCountry->country ?? 'Global' }}</span>
            </div>
            <div class="space-y-1 mt-3 pt-3 border-t border-white/5 text-[11px]">
                <div class="flex items-center justify-between text-slate-300">
                    <span>Audience Share:</span>
                    <span class="font-bold text-purple-400 font-mono">{{ $topCountry->share_pct ?? 0 }}% of global</span>
                </div>
                <div class="flex items-center justify-between text-slate-400 text-[10px]">
                    <span>Regional Watch Time:</span>
                    <span class="font-mono text-slate-300">{{ $topCountry->formatted_watch_time ?? '0 min' }}</span>
                </div>
            </div>
        </div>

    </div>

    <!-- GOOGLE ANALYTICS-STYLE INTERACTIVE WORLD MAP & REALTIME GEO INTELLIGENCE -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
    <style>
        #ga-world-map {
            background: #080B11;
            z-index: 10;
            width: 100%;
            height: 100%;
        }
        .map-fullscreen-active {
            position: fixed !important;
            inset: 0 !important;
            width: 100vw !important;
            height: 100vh !important;
            z-index: 9999 !important;
            border-radius: 0 !important;
            border: none !important;
            margin: 0 !important;
        }
        .leaflet-container {
            font-family: 'Outfit', sans-serif !important;
            background: #080B11 !important;
        }
        .leaflet-popup-content-wrapper {
            background: rgba(14, 17, 26, 0.96) !important;
            color: #f8fafc !important;
            border: 1px solid rgba(20, 184, 166, 0.45) !important;
            border-radius: 16px !important;
            box-shadow: 0 20px 45px -10px rgba(0, 0, 0, 0.85) !important;
            backdrop-filter: blur(16px);
            padding: 4px !important;
        }
        .leaflet-popup-tip {
            background: rgba(14, 17, 26, 0.96) !important;
        }
        .leaflet-control-attribution {
            display: none !important;
        }
        @keyframes gaPulseRing {
            0% { transform: scale(0.85); opacity: 0.85; }
            70% { transform: scale(2.4); opacity: 0; }
            100% { transform: scale(2.4); opacity: 0; }
        }
        .ga-country-marker {
            position: relative;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }
        .ga-country-pulse {
            position: absolute;
            border-radius: 9999px;
            background: rgba(20, 184, 166, 0.38);
            animation: gaPulseRing 2.2s cubic-bezier(0.24, 0, 0.38, 1) infinite;
            pointer-events: none;
        }
        .ga-country-bubble {
            position: relative;
            z-index: 10;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 9999px;
            background: linear-gradient(135deg, #2dd4bf 0%, #0891b2 100%);
            color: #041318;
            font-weight: 900;
            font-size: 11px;
            border: 2px solid rgba(255, 255, 255, 0.92);
            box-shadow: 0 0 18px rgba(20, 184, 166, 0.75);
        }
        .ga-country-label {
            margin-top: 5px;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 3px 8px;
            border-radius: 8px;
            background: rgba(10, 13, 22, 0.94);
            border: 1px solid rgba(255, 255, 255, 0.22);
            color: #ffffff;
            font-size: 11px;
            font-weight: 800;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.7);
        }
        .ga-pin-wrapper {
            position: relative;
            display: flex;
            align-items: flex-end;
            justify-content: center;
            cursor: pointer;
            transition: transform 0.16s ease;
        }
        .ga-pin-wrapper:hover {
            transform: scale(1.25) translateY(-2px);
            z-index: 999 !important;
        }
        .ga-pin-pulse {
            position: absolute;
            bottom: -3px;
            left: 50%;
            width: 16px;
            height: 16px;
            margin-left: -8px;
            border-radius: 9999px;
            animation: gaPulseRing 1.9s cubic-bezier(0.24, 0, 0.38, 1) infinite;
            pointer-events: none;
        }
        .ga-device-tag {
            position: absolute;
            left: 24px;
            bottom: 4px;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 2px 7px;
            border-radius: 6px;
            background: rgba(11, 14, 23, 0.94);
            border: 1px solid rgba(255, 255, 255, 0.18);
            color: #f8fafc;
            font-size: 10px;
            font-weight: 700;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.65);
        }
        .ga-map-overlay-top {
            position: absolute;
            top: 14px;
            left: 54px;
            z-index: 500;
            padding: 12px 14px;
            border-radius: 16px;
            background: rgba(11, 14, 23, 0.92);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.12);
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.65);
            width: 205px;
            pointer-events: auto;
        }
        .ga-map-overlay-bottom {
            position: absolute;
            bottom: 14px;
            left: 14px;
            z-index: 500;
            padding: 8px 12px;
            border-radius: 12px;
            background: rgba(11, 14, 23, 0.92);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.12);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
            font-size: 11px;
            color: #cbd5e1;
            pointer-events: auto;
        }
    </style>

    <!-- STANDALONE MAP SECTION (Clean Controls Outside Map + Spacious Full-Width Map Canvas) -->
    <div class="space-y-4 pt-2">
        <!-- External Map Header & Filter Toolbar (Outside Map Card) -->
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4 px-1">
            <div class="space-y-1">
                <div class="flex items-center gap-2.5 flex-wrap">
                    <h2 class="text-lg sm:text-xl font-black text-white tracking-tight flex items-center gap-2">
                        <span>🗺️ Interactive Global Audience Map</span>
                    </h2>
                    <span id="map-zoom-mode-badge" class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-teal-500/20 text-teal-300 border border-teal-500/30 font-mono">
                        Global Overview (Zoom 2x)
                    </span>
                </div>
                <p class="text-xs text-slate-400">
                    Each location pin represents an active user device spread across its country &amp; city. Click any pin to inspect the device.
                </p>
            </div>

            <!-- Filter & View Controls (Cleanly Outside the Map) -->
            <div class="flex items-center gap-2 flex-wrap">
                <button type="button" onclick="setMapFilter('all')" id="btn-filter-all" class="px-3 py-1.5 rounded-xl text-xs font-bold bg-teal-500/20 text-teal-300 border border-teal-500/40 transition-all">
                    All ({{ number_format($stats['totalDevices']) }})
                </button>
                <button type="button" onclick="setMapFilter('online')" id="btn-filter-online" class="px-3 py-1.5 rounded-xl text-xs font-bold bg-white/5 text-slate-300 hover:bg-white/10 border border-white/10 transition-all flex items-center gap-1.5">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                    <span>Online ({{ $stats['onlineNowDevices'] ?? 0 }})</span>
                </button>
                <button type="button" onclick="setMapFilter('android')" id="btn-filter-android" class="px-3 py-1.5 rounded-xl text-xs font-bold bg-white/5 text-slate-300 hover:bg-white/10 border border-white/10 transition-all">
                    Android
                </button>
                <button type="button" onclick="setMapFilter('ios')" id="btn-filter-ios" class="px-3 py-1.5 rounded-xl text-xs font-bold bg-white/5 text-slate-300 hover:bg-white/10 border border-white/10 transition-all">
                    iOS
                </button>
                <span class="hidden sm:inline-block w-px h-5 bg-white/10 mx-1"></span>
                <button type="button" onclick="toggleMapTheme()" id="btn-map-theme" class="px-3 py-1.5 rounded-xl text-xs font-bold bg-white/5 text-amber-300 hover:bg-white/10 border border-white/10 transition-all" title="Switch Map Style (Dark / Voyager)">
                    🗺️ Voyager
                </button>
                <button type="button" onclick="resetWorldView()" class="px-3 py-1.5 rounded-xl text-xs font-bold bg-white/5 text-cyan-300 hover:bg-white/10 border border-white/10 transition-all" title="Reset to World View">
                    🌐 World
                </button>
                <button type="button" onclick="toggleMapFullscreen()" id="btn-map-fullscreen" class="px-3 py-1.5 rounded-xl text-xs font-bold bg-teal-500/15 text-teal-300 hover:bg-teal-500/25 border border-teal-500/35 transition-all flex items-center gap-1.5" title="Expand Map to Fullscreen (ESC to exit)">
                    <span>⛶ Fullscreen</span>
                </button>
            </div>
        </div>

        <!-- Dedicated Full-Width Unobstructed Map Canvas -->
        <div id="map-canvas-shell" class="relative rounded-3xl overflow-hidden border border-teal-500/25 shadow-[0_24px_60px_-15px_rgba(0,0,0,0.85)] bg-[#080B11]" style="height: 540px;">
            <div id="ga-world-map"></div>

            <!-- Floating Exit Fullscreen Control (Visible Only in Fullscreen Mode) -->
            <button type="button"
                    id="btn-exit-fullscreen"
                    onclick="exitMapFullscreen()"
                    style="display: none; position: absolute; top: 16px; right: 16px; z-index: 1000;"
                    class="px-4 py-2 rounded-xl bg-slate-950/90 hover:bg-slate-900 text-white border border-teal-500/40 shadow-2xl text-xs font-bold backdrop-blur-md flex items-center gap-2 transition-all">
                <span>✕ Exit Fullscreen</span>
                <kbd class="px-1.5 py-0.5 rounded bg-white/10 text-[10px] font-mono text-teal-300 border border-white/15">ESC</kbd>
            </button>
        </div>

        <!-- External Realtime Status & Map Legend Bar (Below Map, Never Blocking Markers) -->
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 px-4 py-3 rounded-2xl bg-white/[0.025] border border-white/10 text-xs">
            <div class="flex items-center gap-4 flex-wrap">
                <div class="flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                    <span class="text-slate-400 font-semibold">Realtime Online:</span>
                    <span id="realtime-online-count" class="font-black text-white font-mono">{{ number_format($stats['onlineNowDevices'] ?? 0) }}</span>
                </div>
                <span class="text-white/15">|</span>
                <div class="flex items-center gap-2">
                    <span class="text-slate-400 font-semibold">Active (24h):</span>
                    <span id="realtime-active-24h" class="font-bold text-cyan-300 font-mono">{{ number_format($stats['activeTodayDevices'] ?? 0) }} users</span>
                </div>
            </div>

            <div class="flex items-center gap-4 flex-wrap text-[11px] text-slate-300">
                <div class="flex items-center gap-1.5">
                    <svg width="12" height="15" viewBox="0 0 24 30" fill="none"><path d="M12 0C5.37 0 0 5.37 0 12c0 8.25 12 18 12 18s12-9.75 12-18C24 5.37 18.63 0 12 0z" fill="#10b981"/><circle cx="12" cy="11.5" r="4.5" fill="#fff"/></svg>
                    <span>Online Now</span>
                </div>
                <div class="flex items-center gap-1.5">
                    <svg width="12" height="15" viewBox="0 0 24 30" fill="none"><path d="M12 0C5.37 0 0 5.37 0 12c0 8.25 12 18 12 18s12-9.75 12-18C24 5.37 18.63 0 12 0z" fill="#38bdf8"/><circle cx="12" cy="11.5" r="4.5" fill="#fff"/></svg>
                    <span>Active 24h</span>
                </div>
                <div class="flex items-center gap-1.5">
                    <svg width="12" height="15" viewBox="0 0 24 30" fill="none"><path d="M12 0C5.37 0 0 5.37 0 12c0 8.25 12 18 12 18s12-9.75 12-18C24 5.37 18.63 0 12 0z" fill="#f59e0b"/><circle cx="12" cy="11.5" r="4.5" fill="#fff"/></svg>
                    <span>Registered Pin ({{ count($mapDevices ?? []) }})</span>
                </div>
            </div>
        </div>
    </div>

    <!-- GEO DRILL-DOWN INSPECTOR & COUNTRY BREAKDOWN (Separate Spacious Section Below Map) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Left 5 Columns: Selected Country / Device Inspector -->
        <div class="lg:col-span-5 p-6 rounded-3xl glass-panel border border-white/10 shadow-2xl flex flex-col justify-between space-y-5">
            <div class="space-y-4">
                <div class="flex items-center justify-between border-b border-white/10 pb-3">
                    <div>
                        <h3 class="text-sm sm:text-base font-bold text-white flex items-center gap-2">
                            <span>🎯 Geo Drill-Down Inspector</span>
                        </h3>
                        <p class="text-[11px] text-slate-400">Click any map dot or country to zoom & inspect</p>
                    </div>
                    <span class="px-2 py-0.5 rounded text-[10px] font-mono font-bold bg-cyan-500/15 text-cyan-300 border border-cyan-500/30">GA4 View</span>
                </div>

                <!-- Dynamic Selected Country / Device Card -->
                <div id="geo-inspector-card" class="p-4 rounded-2xl bg-gradient-to-br from-teal-500/10 via-cyan-500/5 to-transparent border border-teal-500/30 space-y-3">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <span id="insp-flag" class="inline-flex items-center justify-center shrink-0">
                                @if($topCountry && !empty($topCountry->country_code) && strlen($topCountry->country_code) === 2 && strtoupper($topCountry->country_code) !== 'XX')
                                    <img src="https://flagcdn.com/w40/{{ strtolower($topCountry->country_code) }}.png" alt="{{ $topCountry->country }}" class="w-8 h-6 rounded object-cover shadow" onerror="this.style.display='none'">
                                @else
                                    <span class="text-2xl">🌍</span>
                                @endif
                            </span>
                            <div>
                                <div id="insp-title" class="text-sm font-black text-white">{{ $topCountry->country ?? 'Global Audience' }}</div>
                                <div id="insp-subtitle" class="text-[11px] text-teal-300 font-mono">Primary Regional Hub</div>
                            </div>
                        </div>
                        <span id="insp-badge" class="px-2.5 py-0.5 rounded-lg text-xs font-bold font-mono bg-teal-500/20 text-teal-300 border border-teal-500/30">
                            {{ $topCountry->share_pct ?? 100 }}%
                        </span>
                    </div>

                    <div id="insp-metrics" class="grid grid-cols-3 gap-2 pt-2 border-t border-white/10 text-center">
                        <div class="p-2.5 rounded-xl bg-white/[0.03]">
                            <span class="text-[10px] text-slate-400 block">Devices</span>
                            <span id="insp-devices" class="text-xs font-black text-white font-mono">{{ number_format($topCountry->device_count ?? $stats['totalDevices']) }}</span>
                        </div>
                        <div class="p-2.5 rounded-xl bg-white/[0.03]">
                            <span class="text-[10px] text-slate-400 block">Active 24h</span>
                            <span id="insp-active" class="text-xs font-black text-emerald-400 font-mono">{{ number_format($topCountry->active_today ?? ($stats['activeTodayDevices'] ?? 0)) }}</span>
                        </div>
                        <div class="p-2.5 rounded-xl bg-white/[0.03]">
                            <span class="text-[10px] text-slate-400 block">Watch Time</span>
                            <span id="insp-watch" class="text-xs font-black text-purple-300 font-mono">{{ $topCountry->formatted_watch_time ?? $stats['totalWatchTime'] }}</span>
                        </div>
                    </div>

                    <div id="insp-action-row" class="pt-1 flex items-center justify-between gap-2">
                        @if($topCountry)
                            <button type="button" onclick="focusCountryOnMap('{{ $topCountry->country_code }}'); document.getElementById('ga-world-map').scrollIntoView({ behavior: 'smooth', block: 'center' });" class="w-full py-2 px-3 rounded-xl bg-teal-500/20 hover:bg-teal-500/30 text-teal-200 border border-teal-500/30 text-xs font-bold transition-all flex items-center justify-center gap-1.5">
                                <span>🔍 Zoom into {{ $topCountry->country }} Devices</span>
                            </button>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Platform Ecosystem Mini Bar -->
            <div class="pt-3 border-t border-white/10 space-y-2">
                @php
                    $totPlat = max(1, ($stats['androidTotal'] ?? 0) + ($stats['iosTotal'] ?? 0));
                    $andPct = round((($stats['androidTotal'] ?? 0) / $totPlat) * 100, 1);
                    $iosPct = round((($stats['iosTotal'] ?? 0) / $totPlat) * 100, 1);
                @endphp
                <div class="flex items-center justify-between text-[11px]">
                    <span class="text-emerald-400 font-bold font-mono">🤖 Android: {{ $andPct }}% ({{ $stats['androidTotal'] ?? 0 }})</span>
                    <span class="text-sky-400 font-bold font-mono">🍎 iOS: {{ $iosPct }}% ({{ $stats['iosTotal'] ?? 0 }})</span>
                </div>
                <div class="w-full h-2 rounded-full bg-white/5 overflow-hidden flex">
                    <div class="bg-emerald-500 h-full" style="width: {{ $andPct }}%"></div>
                    <div class="bg-sky-400 h-full" style="width: {{ $iosPct }}%"></div>
                </div>
            </div>
        </div>

        <!-- Right 7 Columns: Interactive Country List -->
        <div class="lg:col-span-7 p-6 rounded-3xl glass-panel border border-white/10 shadow-2xl space-y-4">
            <div class="flex items-center justify-between border-b border-white/10 pb-3">
                <div>
                    <h3 class="text-sm sm:text-base font-bold text-white">🌍 Audience by Country</h3>
                    <p class="text-[11px] text-slate-400">Select any territory to fly directly to its cluster on the map</p>
                </div>
                <span class="text-[11px] font-mono text-teal-300 font-bold">{{ $countries->count() }} Territories</span>
            </div>

            <div class="space-y-2 max-h-[280px] overflow-y-auto pr-1">
                @forelse($countries as $c)
                    <button type="button"
                            onclick="focusCountryOnMap('{{ $c->country_code }}'); document.getElementById('ga-world-map').scrollIntoView({ behavior: 'smooth', block: 'center' });"
                            class="w-full text-left p-3 rounded-2xl bg-white/[0.025] hover:bg-teal-500/10 border border-white/5 hover:border-teal-500/30 transition-all group">
                        <div class="flex items-center justify-between text-xs">
                            <div class="flex items-center gap-2.5 min-w-0">
                                @if(!empty($c->country_code) && strlen($c->country_code) === 2 && strtoupper($c->country_code) !== 'XX')
                                    <img src="https://flagcdn.com/w40/{{ strtolower($c->country_code) }}.png" alt="{{ $c->country }}" class="w-5 h-3.5 rounded-sm object-cover shadow shrink-0" onerror="this.style.display='none'">
                                @endif
                                <span class="font-bold text-white group-hover:text-teal-300 truncate">{{ $c->country }}</span>
                            </div>
                            <div class="flex items-center gap-3 shrink-0 font-mono">
                                <span class="font-bold text-white">{{ number_format($c->device_count) }} devices</span>
                                <span class="text-[11px] text-teal-400 w-12 text-right font-bold">{{ $c->share_pct }}%</span>
                            </div>
                        </div>
                        <div class="w-full bg-white/5 rounded-full h-1.5 mt-2 overflow-hidden">
                            <div class="bg-gradient-to-r from-teal-500 to-cyan-400 h-full rounded-full" style="width: {{ max(3, $c->share_pct) }}%"></div>
                        </div>
                    </button>
                @empty
                    <div class="py-8 text-center text-xs text-slate-500">No country data available yet.</div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- GOOGLE ANALYTICS 7-DAY ACTIVE USERS & ACQUISITION VELOCITY CHARTS -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="lg:col-span-8 p-6 rounded-3xl glass-panel border border-white/10 shadow-2xl space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-base font-bold text-white flex items-center gap-2">
                        <span>📈 7-Day Active Users & New Device Acquisition</span>
                    </h3>
                    <p class="text-xs text-slate-400">Daily active audience vs newly onboarded devices across all territories.</p>
                </div>
                <span class="text-[10px] font-mono text-teal-300 bg-teal-500/10 px-2.5 py-1 rounded-lg border border-teal-500/20">GA4 Engagement</span>
            </div>
            <div class="h-56">
                <canvas id="gaTrafficTrendChart"></canvas>
            </div>
        </div>

        <div class="lg:col-span-4 p-6 rounded-3xl glass-panel border border-white/10 shadow-2xl space-y-4 flex flex-col justify-between">
            <div>
                <h3 class="text-base font-bold text-white flex items-center gap-2">
                    <span>🧭 Top Regional Share Breakdown</span>
                </h3>
                <p class="text-xs text-slate-400">Proportional audience distribution by country.</p>
            </div>
            <div class="h-48 flex items-center justify-center">
                <canvas id="gaCountryShareChart"></canvas>
            </div>
            <div class="text-[11px] text-slate-400 text-center font-mono">
                {{ $stats['totalCountries'] }} Active Countries • {{ number_format($stats['totalSessions']) }} Total Sessions
            </div>
        </div>
    </div>

    <!-- GEOGRAPHIC REACH & COUNTRY PERFORMANCE LEADERBOARD -->
    <div class="p-6 sm:p-7 rounded-3xl glass-panel space-y-5 border border-white/10 shadow-2xl">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h3 class="text-base sm:text-lg font-bold text-white flex items-center gap-2">
                    <span>🌐 Country Traffic Leaderboard</span>
                    <span class="text-[10px] px-2 py-0.5 rounded font-extrabold bg-teal-500/20 text-teal-300 border border-teal-500/30">{{ $countries->count() }} Active Regions</span>
                </h3>
                <p class="text-xs text-slate-400 mt-0.5">Click any country card to zoom the world map directly into its devices.</p>
            </div>
            <span class="text-xs text-slate-400 font-mono">Sorted by Active Fleet Size</span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
            @forelse($countries as $c)
                <div onclick="focusCountryOnMap('{{ $c->country_code }}'); document.getElementById('ga-world-map').scrollIntoView({ behavior: 'smooth', block: 'center' });"
                     class="cursor-pointer p-4 rounded-2xl bg-white/[0.02] border border-white/5 hover:border-teal-500/40 hover:bg-white/[0.05] transition-all space-y-3 group">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            @if(!empty($c->country_code) && strlen($c->country_code) === 2 && strtoupper($c->country_code) !== 'XX')
                                <img src="https://flagcdn.com/w40/{{ strtolower($c->country_code) }}.png" alt="{{ $c->country }}" class="w-7 h-5 rounded object-cover shadow group-hover:scale-110 transition-transform shrink-0" onerror="this.style.display='none'">
                            @endif
                            <div>
                                <div class="text-sm font-bold text-white group-hover:text-teal-300 transition-colors">{{ $c->country }}</div>
                            </div>
                        </div>
                        <span class="px-2 py-1 rounded-lg text-xs font-bold font-mono bg-teal-500/15 text-teal-300 border border-teal-500/30">
                            {{ $c->share_pct }}%
                        </span>
                    </div>

                    <div class="space-y-1">
                        <div class="flex items-center justify-between text-xs">
                            <span class="text-slate-400">Registered Devices:</span>
                            <span class="font-bold text-white font-mono">{{ number_format($c->device_count) }}</span>
                        </div>
                        <div class="w-full bg-white/5 rounded-full h-1.5 overflow-hidden">
                            <div class="bg-gradient-to-r from-teal-500 to-cyan-400 h-full rounded-full" style="width: {{ $c->share_pct }}%"></div>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2 pt-2 border-t border-white/5 text-[10px] font-mono text-slate-400">
                        <div>
                            <span class="text-slate-500 block">Watch Time:</span>
                            <span class="text-purple-300 font-bold">{{ $c->formatted_watch_time }}</span>
                        </div>
                        <div>
                            <span class="text-slate-500 block">Active Today:</span>
                            <span class="text-emerald-400 font-bold">{{ $c->active_today }} devices</span>
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-1 text-[10px] font-mono text-slate-500">
                        <span>Android: {{ $c->android_count }}</span>
                        <span>iOS: {{ $c->ios_count }}</span>
                    </div>
                </div>
            @empty
                <div class="col-span-full py-12 text-center text-xs text-slate-400">
                    No country traffic telemetry captured yet. Incoming connections will automatically populate here.
                </div>
            @endforelse
        </div>
    </div>

    <!-- 2-COLUMN ANALYTICS: TOP CITIES & REGIONAL PLATFORM SHARE -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

        <!-- Column 1: Top Streaming Cities -->
        <div class="p-6 sm:p-7 rounded-3xl glass-panel space-y-4 border border-white/10 shadow-2xl">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-base sm:text-lg font-bold text-white flex items-center gap-2">
                        <span>🏙️ Top Streaming Cities</span>
                    </h3>
                    <p class="text-xs text-slate-400 mt-0.5">Metropolitan regions with highest audience engagement.</p>
                </div>
                <span class="text-[10px] font-mono text-cyan-400 font-bold bg-cyan-500/10 px-2 py-0.5 rounded border border-cyan-500/20">Urban Density</span>
            </div>

            <div class="space-y-2.5">
                @forelse($topCities as $idx => $city)
                    <div class="flex items-center justify-between p-3.5 rounded-2xl bg-white/[0.02] border border-white/5 hover:bg-white/[0.04] transition-all">
                        <div class="flex items-center gap-3">
                            <span class="w-6 h-6 rounded-lg font-bold text-xs flex items-center justify-center {{ $idx === 0 ? 'bg-amber-400/20 text-amber-300' : 'bg-white/5 text-slate-400' }}">
                                #{{ $idx + 1 }}
                            </span>
                            @if(!empty($city->country_code) && strlen($city->country_code) === 2 && strtoupper($city->country_code) !== 'XX')
                                <img src="https://flagcdn.com/w40/{{ strtolower($city->country_code) }}.png" alt="{{ $city->country }}" class="w-5 h-3.5 rounded-sm object-cover shadow shrink-0" onerror="this.style.display='none'">
                            @endif
                            <div>
                                <div class="text-xs font-bold text-white">{{ $city->city }}</div>
                                <div class="text-[10px] text-slate-400 font-mono">{{ $city->country }}</div>
                            </div>
                        </div>
                        <div class="text-right">
                            <div class="text-xs font-bold text-cyan-300 font-mono">{{ number_format($city->device_count) }} devices</div>
                            <div class="text-[10px] text-slate-400 font-mono">{{ $city->formatted_watch_time }}</div>
                        </div>
                    </div>
                @empty
                    <div class="py-8 text-center text-xs text-slate-400">
                        No city geolocation data captured yet. Ensure mobile devices have location/IP headers enabled.
                    </div>
                @endforelse
            </div>
        </div>

        <!-- Column 2: Domestic vs International Audience Distribution -->
        <div class="p-6 sm:p-7 rounded-3xl glass-panel space-y-4 border border-white/10 shadow-2xl flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-base sm:text-lg font-bold text-white flex items-center gap-2">
                            <span>📊 Geographic Distribution Ratio</span>
                        </h3>
                        <p class="text-xs text-slate-400 mt-0.5">Domestic core market vs. international audience footprint.</p>
                    </div>
                    <span class="text-[10px] font-mono text-teal-400 font-bold bg-teal-500/10 px-2 py-0.5 rounded border border-teal-500/20">Market Spread</span>
                </div>

                <div class="mt-6 space-y-4">
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-bold text-teal-300 flex items-center gap-2">
                                <span>🇰🇪 Domestic Audience (Kenya)</span>
                            </span>
                            <span class="font-mono text-white font-bold">{{ $stats['domesticPct'] }}% ({{ number_format($stats['domesticDevices']) }} devices)</span>
                        </div>
                        <div class="w-full bg-white/5 rounded-full h-3 overflow-hidden">
                            <div class="bg-gradient-to-r from-teal-500 to-emerald-400 h-full rounded-full transition-all duration-500" style="width: {{ $stats['domesticPct'] }}%"></div>
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-bold text-cyan-300 flex items-center gap-2">
                                <span>🌐 International Diaspora & Global</span>
                            </span>
                            <span class="font-mono text-white font-bold">{{ $stats['internationalPct'] }}% ({{ number_format($stats['internationalDevices']) }} devices)</span>
                        </div>
                        <div class="w-full bg-white/5 rounded-full h-3 overflow-hidden">
                            <div class="bg-gradient-to-r from-cyan-500 to-sky-400 h-full rounded-full transition-all duration-500" style="width: {{ $stats['internationalPct'] }}%"></div>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3 mt-6 pt-6 border-t border-white/5 text-xs">
                    <div class="p-3.5 rounded-2xl bg-white/[0.02] border border-white/5">
                        <span class="text-[10px] text-slate-400 uppercase font-semibold block">Total Fleet Reach</span>
                        <span class="text-lg font-black text-white mt-0.5 block font-mono">{{ number_format($stats['totalDevices']) }}</span>
                        <span class="text-[10px] text-slate-500">Global active units</span>
                    </div>
                    <div class="p-3.5 rounded-2xl bg-white/[0.02] border border-white/5">
                        <span class="text-[10px] text-slate-400 uppercase font-semibold block">Avg Sessions / Unit</span>
                        @php
                            $avgSessions = $stats['totalDevices'] > 0 ? round($stats['totalSessions'] / $stats['totalDevices'], 1) : 0;
                        @endphp
                        <span class="text-lg font-black text-teal-400 mt-0.5 block font-mono">{{ $avgSessions }}</span>
                        <span class="text-[10px] text-slate-500">Lifetime frequency</span>
                    </div>
                </div>
            </div>

            <div class="p-3.5 rounded-2xl bg-teal-500/5 border border-teal-500/20 flex items-center justify-between text-xs mt-4">
                <span class="text-slate-300">Edge Gateway: Cloudflare Anycast CDN Routing</span>
                <span class="text-teal-400 font-bold font-mono">100% Operational</span>
            </div>
        </div>

    </div>

    <!-- LIVE REGIONAL TRAFFIC & CONNECTION FEED TABLE -->
    <div class="p-6 sm:p-7 rounded-3xl glass-panel space-y-5 border border-white/10 shadow-2xl">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
                <h3 class="text-base sm:text-lg font-bold text-white flex items-center gap-2">
                    <span>⚡ Real-Time Regional Connections Telemetry</span>
                </h3>
                <p class="text-xs text-slate-400 mt-0.5">Live device heartbeat pings, IP routing, client OS, and regional session activity.</p>
            </div>

            <!-- Multi-Filter Bar -->
            <form method="GET" action="{{ route('admin.traffic.index') }}" class="flex flex-wrap items-center gap-2.5">
                <!-- Search input -->
                <div class="relative">
                    <input type="text" 
                           name="search" 
                           value="{{ request('search') }}" 
                           placeholder="Search city, IP, device..." 
                           class="w-48 sm:w-56 px-3.5 py-2 pl-9 rounded-xl bg-white/5 border border-white/10 text-xs text-white placeholder-slate-500 focus:outline-none focus:border-teal-500" />
                    <svg class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>

                <!-- Country selector -->
                <select name="country" onchange="this.form.submit()" class="px-3 py-2 rounded-xl bg-white/5 border border-white/10 text-xs text-slate-300 focus:outline-none focus:border-teal-500">
                    <option value="">All Countries</option>
                    @foreach($countries as $c)
                        <option value="{{ $c->country_code }}" {{ request('country') === $c->country_code ? 'selected' : '' }}>
                            {{ $c->flag }} {{ $c->country }}
                        </option>
                    @endforeach
                </select>

                <!-- Platform selector -->
                <select name="platform" onchange="this.form.submit()" class="px-3 py-2 rounded-xl bg-white/5 border border-white/10 text-xs text-slate-300 focus:outline-none focus:border-teal-500">
                    <option value="">All Platforms</option>
                    <option value="android" {{ request('platform') === 'android' ? 'selected' : '' }}>Android</option>
                    <option value="ios" {{ request('platform') === 'ios' ? 'selected' : '' }}>iOS</option>
                </select>

                <button type="submit" class="px-3 py-2 rounded-xl bg-teal-600 hover:bg-teal-500 text-white text-xs font-bold transition-all">Filter</button>
                @if(request()->hasAny(['search', 'country', 'platform']))
                    <a href="{{ route('admin.traffic.index') }}" class="px-3 py-2 rounded-xl bg-white/5 hover:bg-white/10 text-slate-400 text-xs transition-all">Reset</a>
                @endif
            </form>
        </div>

        <!-- Connection Table -->
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-white/5 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                        <th class="py-3 px-3">Region & City</th>
                        <th class="py-3 px-3">Device & User</th>
                        <th class="py-3 px-3">IP Address</th>
                        <th class="py-3 px-3">Platform & App</th>
                        <th class="py-3 px-3">Watch Duration</th>
                        <th class="py-3 px-3">Sessions</th>
                        <th class="py-3 px-3 text-right">Last Active</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-white/5 text-xs">
                    @forelse($trafficDevices as $dev)
                        <tr class="hover:bg-white/[0.02] transition-colors">
                            <td class="py-3 px-3">
                                <div class="flex items-center gap-2">
                                    <span class="text-xl">{{ $dev->country_flag ?: '🌐' }}</span>
                                    <div>
                                        <div class="font-bold text-white">{{ $dev->country ?: 'Global' }}</div>
                                        <div class="text-[10px] text-slate-400 font-mono">{{ $dev->city ?: 'Unknown City' }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="py-3 px-3">
                                <a href="{{ route('admin.devices.show', $dev->device_id) }}" class="font-bold text-white hover:text-teal-400 transition-colors block">
                                    {{ $dev->display_name }}
                                </a>
                                <span class="text-[10px] text-slate-400 font-mono">{{ $dev->device_name ?: 'Mobile Device' }}</span>
                            </td>
                            <td class="py-3 px-3">
                                @php
                                    $ip = $dev->ip_address ?: '127.0.0.1';
                                    $parts = explode('.', $ip);
                                    $maskedIp = count($parts) === 4 ? "{$parts[0]}.{$parts[1]}.xxx.{$parts[3]}" : $ip;
                                @endphp
                                <span class="font-mono text-slate-300 text-[11px] bg-white/5 px-2 py-0.5 rounded border border-white/5">
                                    {{ $maskedIp }}
                                </span>
                            </td>
                            <td class="py-3 px-3">
                                <div class="flex items-center gap-1.5">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase {{ $dev->platform === 'ios' ? 'bg-sky-500/15 text-sky-400' : 'bg-emerald-500/15 text-emerald-400' }}">
                                        {{ $dev->platform }}
                                    </span>
                                    <span class="text-[10px] text-slate-400 font-mono">v{{ $dev->app_version ?: '1.0' }}</span>
                                </div>
                            </td>
                            <td class="py-3 px-3 font-mono text-purple-300 font-bold">
                                {{ $dev->formatted_watch_time }}
                            </td>
                            <td class="py-3 px-3 font-mono text-slate-300">
                                {{ $dev->sessions_count }}
                            </td>
                            <td class="py-3 px-3 text-right">
                                <div class="flex items-center justify-end gap-1.5">
                                    @if($dev->isOnline())
                                        <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                                        <span class="text-emerald-400 font-bold text-[11px]">Online</span>
                                    @else
                                        <span class="text-slate-400 text-[11px] font-mono">{{ $dev->last_active_at ? $dev->last_active_at->diffForHumans() : 'Never' }}</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-12 text-center text-xs text-slate-400">
                                No regional device connections match your active filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        @if($trafficDevices->hasPages())
            <div class="pt-4 border-t border-white/5">
                {{ $trafficDevices->links() }}
            </div>
        @endif
    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    let mapCountries = @json($countries);
    let mapDevices = @json($mapDevices ?? []);
    const dailyTrend = @json($dailyTrafficTrend ?? []);
    const liveTrafficUrl = @json(route('admin.traffic.index') . '?live=1');
    let liveAutoRefreshEnabled = true;

    window.toggleLiveAutoRefresh = function () {
        liveAutoRefreshEnabled = !liveAutoRefreshEnabled;
        const btn = document.getElementById('btn-live-sync');
        const dot = document.getElementById('live-sync-dot');
        const label = document.getElementById('live-sync-label');
        if (liveAutoRefreshEnabled) {
            if (btn) btn.className = 'px-3.5 py-2 rounded-xl bg-emerald-500/15 hover:bg-emerald-500/25 text-emerald-300 border border-emerald-500/35 text-xs font-bold transition-all flex items-center gap-2';
            if (dot) dot.className = 'w-2 h-2 rounded-full bg-emerald-400 animate-pulse';
            if (label) label.textContent = 'Live Auto-Refresh: ON';
            fetchLiveTraffic();
        } else {
            if (btn) btn.className = 'px-3.5 py-2 rounded-xl bg-white/5 hover:bg-white/10 text-slate-400 border border-white/10 text-xs font-bold transition-all flex items-center gap-2';
            if (dot) dot.className = 'w-2 h-2 rounded-full bg-slate-500';
            if (label) label.textContent = 'Live Auto-Refresh: PAUSED';
        }
    };

    async function fetchLiveTraffic() {
        if (!liveAutoRefreshEnabled || document.visibilityState !== 'visible') return;
        try {
            const res = await fetch(liveTrafficUrl, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                cache: 'no-store',
            });
            if (!res.ok) return;
            const data = await res.json();
            if (Array.isArray(data.countries)) mapCountries = data.countries;
            if (Array.isArray(data.mapDevices)) mapDevices = data.mapDevices;
            if (data.stats) {
                const s = data.stats;
                const setText = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
                setText('kpi-total-countries', Number(s.totalCountries || 0).toLocaleString());
                setText('kpi-total-cities', Number(s.totalCities || 0).toLocaleString());
                setText('kpi-total-devices', `${Number(s.totalDevices || 0).toLocaleString()} devices`);
                setText('kpi-total-sessions', Number(s.totalSessions || 0).toLocaleString());
                setText('kpi-total-bandwidth', s.totalBandwidth || '0 B');
                setText('realtime-online-count', Number(s.onlineNowDevices || 0).toLocaleString());
                setText('realtime-active-24h', `${Number(s.activeTodayDevices || 0).toLocaleString()} users`);

                const allBtn = document.getElementById('btn-filter-all');
                if (allBtn) allBtn.textContent = `All (${Number(s.totalDevices || 0).toLocaleString()})`;
                const onlineBtn = document.getElementById('btn-filter-online');
                if (onlineBtn) {
                    const span = onlineBtn.querySelector('span:last-child');
                    if (span) span.textContent = `Online (${Number(s.onlineNowDevices || 0).toLocaleString()})`;
                }
            }
            if (data.updatedAt) {
                const tEl = document.getElementById('live-sync-time');
                if (tEl) tEl.textContent = data.updatedAt;
            }
            renderMapLayers();
        } catch (e) {
            // Silently ignore transient network hiccups
        }
    }

    // Automatically refresh live traffic & map pins every 15 seconds while tab is open
    setInterval(fetchLiveTraffic, 15000);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible' && liveAutoRefreshEnabled) {
            fetchLiveTraffic();
        }
    });

    let activeFilter = 'all';
    let forceShowDevices = false;

    // Initialize Leaflet Map
    const map = L.map('ga-world-map', {
        center: [4.0, 28.0],
        zoom: 2,
        minZoom: 2,
        maxZoom: 15,
        zoomControl: true,
        worldCopyJump: true,
    });

    const cartoApiKey = @json(env('CARTO_API_KEY', 'cb1_5a9n_1_d600d1fd00891c80743ab24d'));
    const darkTileUrl = `https://basemaps.cartocdn.com/rastertiles/dark_all/{z}/{x}/{y}.png?key=${encodeURIComponent(cartoApiKey)}`;
    const voyagerTileUrl = `https://basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}.png?key=${encodeURIComponent(cartoApiKey)}`;
    let currentMapTheme = 'dark';

    // Authenticated Carto Basemap (5,000,000 requests/month)
    let baseTileLayer = L.tileLayer(darkTileUrl, {
        maxZoom: 19,
    }).addTo(map);

    window.toggleMapTheme = function () {
        const btn = document.getElementById('btn-map-theme');
        if (currentMapTheme === 'dark') {
            currentMapTheme = 'voyager';
            baseTileLayer.setUrl(voyagerTileUrl);
            if (btn) btn.textContent = '🌙 Dark Map';
        } else {
            currentMapTheme = 'dark';
            baseTileLayer.setUrl(darkTileUrl);
            if (btn) btn.textContent = '🗺️ Voyager';
        }
    };

    let isMapFullscreen = false;

    window.exitMapFullscreen = function () {
        if (!isMapFullscreen) return;
        isMapFullscreen = false;
        const shell = document.getElementById('map-canvas-shell');
        const exitBtn = document.getElementById('btn-exit-fullscreen');
        if (shell) shell.classList.remove('map-fullscreen-active');
        if (exitBtn) exitBtn.style.display = 'none';
        document.body.style.overflow = '';
        setTimeout(() => map.invalidateSize(), 120);
    };

    window.toggleMapFullscreen = function () {
        if (isMapFullscreen) {
            window.exitMapFullscreen();
            return;
        }
        isMapFullscreen = true;
        const shell = document.getElementById('map-canvas-shell');
        const exitBtn = document.getElementById('btn-exit-fullscreen');
        if (shell) shell.classList.add('map-fullscreen-active');
        if (exitBtn) exitBtn.style.display = 'inline-flex';
        document.body.style.overflow = 'hidden';
        setTimeout(() => map.invalidateSize(), 120);
    };

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && isMapFullscreen) {
            window.exitMapFullscreen();
        }
    });

    const countryLayerGroup = L.layerGroup().addTo(map);
    const deviceLayerGroup = L.layerGroup().addTo(map);

    function renderFlagImg(code, w = 18, h = 13) {
        const clean = String(code || '').trim().toLowerCase();
        if (clean.length === 2 && clean !== 'xx') {
            return `<img src="https://flagcdn.com/w40/${clean}.png" alt="${clean.toUpperCase()}" style="width:${w}px;height:${h}px;border-radius:3px;object-fit:cover;display:inline-block;vertical-align:middle;" onerror="this.style.display='none'">`;
        }
        return '';
    }

    function updateInspectorWithCountry(c) {
        if (!c) return;
        document.getElementById('insp-flag').innerHTML = renderFlagImg(c.country_code, 30, 22) || '<span class="text-2xl">🌍</span>';
        document.getElementById('insp-title').textContent = c.country || 'Unknown';
        document.getElementById('insp-subtitle').textContent = `Country Hub • ${c.online_now || 0} Online Now`;
        document.getElementById('insp-badge').textContent = `${c.share_pct}%`;
        document.getElementById('insp-devices').textContent = Number(c.device_count || 0).toLocaleString();
        document.getElementById('insp-active').textContent = Number(c.active_today || 0).toLocaleString();
        document.getElementById('insp-watch').textContent = c.formatted_watch_time || '0 min';
        document.getElementById('insp-action-row').innerHTML = `
            <button type="button" onclick="focusCountryOnMap('${c.country_code}'); document.getElementById('ga-world-map').scrollIntoView({ behavior: 'smooth', block: 'center' });" class="flex-1 py-2 px-3 rounded-xl bg-teal-500/20 hover:bg-teal-500/30 text-teal-200 border border-teal-500/30 text-xs font-bold transition-all">
                🔍 Zoom to ${c.country}
            </button>
            <a href="?country=${encodeURIComponent(c.country_code)}" class="py-2 px-3 rounded-xl bg-white/5 hover:bg-white/10 text-slate-200 border border-white/10 text-xs font-bold transition-all">
                Filter Table
            </a>
        `;
    }

    function updateInspectorWithDevice(d) {
        if (!d) return;
        document.getElementById('insp-flag').innerHTML = renderFlagImg(d.country_code, 30, 22) || '<span class="text-2xl">📱</span>';
        document.getElementById('insp-title').textContent = d.username || 'User Device';
        document.getElementById('insp-subtitle').textContent = `${d.city}, ${d.country} • ${d.device_name}`;
        document.getElementById('insp-badge').textContent = d.is_online ? 'ONLINE' : d.platform;
        document.getElementById('insp-devices').textContent = d.platform + ' v' + d.app_version;
        document.getElementById('insp-active').textContent = d.last_active;
        document.getElementById('insp-watch').textContent = d.watch_time || '0 min';
        document.getElementById('insp-action-row').innerHTML = `
            <a href="${d.url}" class="w-full py-2 px-3 rounded-xl bg-gradient-to-r from-teal-600 to-cyan-600 hover:from-teal-500 hover:to-cyan-500 text-white text-xs font-bold text-center transition-all block">
                📱 Open Full Device Profile (${d.username}) &rarr;
            </a>
        `;
    }

    function renderMapLayers() {
        const zoom = map.getZoom();

        countryLayerGroup.clearLayers();
        deviceLayerGroup.clearLayers();

        // Filter individual user device location pins
        const filteredDevices = mapDevices.filter((d) => {
            if (activeFilter === 'online') return d.is_online;
            if (activeFilter === 'android') return d.platform === 'ANDROID';
            if (activeFilter === 'ios') return d.platform === 'IOS';
            return true;
        });

        const badgeEl = document.getElementById('map-zoom-mode-badge');
        if (badgeEl) {
            badgeEl.className = 'px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30 font-mono';
            badgeEl.textContent = `📍 Live Pin Distribution (Zoom ${zoom}x • ${filteredDevices.length} Pins across ${mapCountries.length} Countries)`;
        }

        const pinW = zoom >= 5 ? 24 : 20;
        const pinH = zoom >= 5 ? 30 : 25;

        filteredDevices.forEach((d) => {
            if (typeof d.lat !== 'number' || typeof d.lng !== 'number') return;

            const pinColor = d.is_online
                ? '#10b981'
                : (d.active_today ? '#38bdf8' : '#f59e0b');
            const strokeColor = '#080B11';

            const pulseHtml = d.is_online
                ? `<span class="ga-pin-pulse" style="background:rgba(16,185,129,0.55);"></span>`
                : '';

            const labelHtml = zoom >= 6
                ? `<span class="ga-device-tag">${renderFlagImg(d.country_code, 14, 10)} ${d.username} <span style="color:#2dd4bf;">• ${d.city}</span></span>`
                : '';

            const pinSvg = `
                <svg width="${pinW}" height="${pinH}" viewBox="0 0 24 30" fill="none" style="filter:drop-shadow(0 3px 6px rgba(0,0,0,0.75));display:block;">
                    <path d="M12 1C5.92 1 1 5.92 1 12c0 7.75 11 17 11 17s11-9.25 11-17C23 5.92 18.08 1 12 1z" fill="${pinColor}" stroke="${strokeColor}" stroke-width="1.6"/>
                    <circle cx="12" cy="11.5" r="4.2" fill="#ffffff"/>
                </svg>
            `;

            const deviceIconHtml = `
                <div class="ga-pin-wrapper" style="width:${pinW}px;height:${pinH}px;">
                    ${pulseHtml}
                    ${pinSvg}
                    ${labelHtml}
                </div>
            `;

            const dMarker = L.marker([d.lat, d.lng], {
                icon: L.divIcon({
                    className: '',
                    html: deviceIconHtml,
                    iconSize: [pinW, pinH],
                    iconAnchor: [pinW / 2, pinH],
                }),
                zIndexOffset: d.is_online ? 600 : (d.active_today ? 300 : 100),
            });

            const dPopupHtml = `
                <div style="padding:10px;min-width:225px;font-family:'Outfit',sans-serif;">
                    <div style="display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid rgba(255,255,255,0.1);padding-bottom:8px;margin-bottom:8px;">
                        <div style="display:flex;align-items:center;gap:8px;">
                            ${renderFlagImg(d.country_code, 22, 16)}
                            <div>
                                <div style="font-size:13px;font-weight:800;color:#ffffff;">${d.username}</div>
                                <div style="font-size:11px;color:#2dd4bf;font-family:monospace;">${d.city}, ${d.country}</div>
                            </div>
                        </div>
                        <span style="padding:2px 6px;border-radius:6px;font-size:10px;font-weight:800;background:${d.is_online ? 'rgba(16,185,129,0.2)' : 'rgba(255,255,255,0.1)'};color:${d.is_online ? '#34d399' : '#cbd5e1'};">
                            ${d.is_online ? '● ONLINE' : d.last_active}
                        </span>
                    </div>
                    <div style="display:grid;gap:4px;font-size:11px;font-family:monospace;color:#94a3b8;margin-bottom:10px;">
                        <div style="display:flex;justify-content:space-between;"><span>Country:</span> <strong style="color:#ffffff;">${d.country}</strong></div>
                        <div style="display:flex;justify-content:space-between;"><span>Device:</span> <strong style="color:#ffffff;">${d.device_name}</strong></div>
                        <div style="display:flex;justify-content:space-between;"><span>OS / App:</span> <strong style="color:#34d399;">${d.os_version} • v${d.app_version}</strong></div>
                        <div style="display:flex;justify-content:space-between;"><span>Watch Time:</span> <strong style="color:#c084fc;">${d.watch_time}</strong></div>
                        <div style="display:flex;justify-content:space-between;"><span>Sessions:</span> <strong style="color:#ffffff;">${d.sessions}</strong></div>
                    </div>
                    <a href="${d.url}" style="display:block;width:100%;padding:7px 10px;border-radius:8px;background:linear-gradient(90deg,#0d9488,#0891b2);color:#ffffff;text-align:center;font-size:11px;font-weight:800;text-decoration:none;">
                        Inspect Device Profile &rarr;
                    </a>
                </div>
            `;

            dMarker.bindPopup(dPopupHtml);
            dMarker.on('click', () => {
                updateInspectorWithDevice(d);
            });

            deviceLayerGroup.addLayer(dMarker);
        });
    }

    map.on('zoomend', renderMapLayers);
    renderMapLayers();

    // Global helper functions for buttons
    window.focusCountryOnMap = function (countryCode) {
        const target = mapCountries.find((c) => c.country_code === countryCode);
        if (target && typeof target.lat === 'number' && typeof target.lng === 'number') {
            updateInspectorWithCountry(target);
            map.flyTo([target.lat, target.lng], 6, { duration: 1.1 });
        }
    };

    window.resetWorldView = function () {
        forceShowDevices = false;
        const btn = document.getElementById('btn-toggle-devices');
        if (btn) btn.textContent = 'Show All Dots';
        map.flyTo([4.0, 28.0], 2, { duration: 1.0 });
    };

    window.toggleAlwaysShowDevices = function () {
        forceShowDevices = !forceShowDevices;
        const btn = document.getElementById('btn-toggle-devices');
        if (btn) {
            btn.textContent = forceShowDevices ? 'Hide Device Dots' : 'Show All Dots';
            btn.className = forceShowDevices
                ? 'ml-1 px-2 py-0.5 rounded bg-teal-500 text-slate-950 font-bold transition-all'
                : 'ml-1 px-2 py-0.5 rounded bg-white/10 hover:bg-white/20 text-white font-semibold transition-all';
        }
        renderMapLayers();
    };

    window.setMapFilter = function (filter) {
        activeFilter = filter;
        ['all', 'online', 'android', 'ios'].forEach((key) => {
            const el = document.getElementById('btn-filter-' + key);
            if (!el) return;
            if (key === filter) {
                el.className = 'px-2.5 py-1.5 rounded-xl text-[11px] font-bold bg-teal-500/20 text-teal-300 border border-teal-500/40 transition-all flex items-center gap-1';
            } else {
                el.className = 'px-2.5 py-1.5 rounded-xl text-[11px] font-bold bg-white/5 text-slate-300 hover:bg-white/10 border border-white/10 transition-all flex items-center gap-1';
            }
        });
        if (filter !== 'all' && map.getZoom() < 5) {
            forceShowDevices = true;
            const btn = document.getElementById('btn-toggle-devices');
            if (btn) btn.textContent = 'Hide Device Dots';
        }
        renderMapLayers();
    };

    // Initialize Google Analytics 7-Day Active Users vs New Users Chart
    if (typeof Chart !== 'undefined') {
        const trendCtx = document.getElementById('gaTrafficTrendChart');
        if (trendCtx && dailyTrend.length > 0) {
            new Chart(trendCtx, {
                type: 'line',
                data: {
                    labels: dailyTrend.map((d) => d.label),
                    datasets: [
                        {
                            label: 'Active Users',
                            data: dailyTrend.map((d) => d.active),
                            borderColor: '#14b8a6',
                            backgroundColor: 'rgba(20, 184, 166, 0.16)',
                            borderWidth: 2.5,
                            fill: true,
                            tension: 0.38,
                            pointRadius: 4,
                            pointBackgroundColor: '#14b8a6',
                        },
                        {
                            label: 'New Devices',
                            data: dailyTrend.map((d) => d.new_users),
                            borderColor: '#38bdf8',
                            backgroundColor: 'rgba(56, 189, 248, 0.08)',
                            borderWidth: 2,
                            borderDash: [4, 4],
                            fill: true,
                            tension: 0.38,
                            pointRadius: 3,
                            pointBackgroundColor: '#38bdf8',
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            labels: { color: '#cbd5e1', font: { size: 11 } },
                        },
                    },
                    scales: {
                        x: {
                            grid: { color: 'rgba(255,255,255,0.04)' },
                            ticks: { color: '#94a3b8', font: { size: 10 } },
                        },
                        y: {
                            beginAtZero: true,
                            grid: { color: 'rgba(255,255,255,0.05)' },
                            ticks: { color: '#94a3b8', font: { size: 10 }, precision: 0 },
                        },
                    },
                },
            });
        }

        const shareCtx = document.getElementById('gaCountryShareChart');
        if (shareCtx && mapCountries.length > 0) {
            const topSlice = mapCountries.slice(0, 6);
            new Chart(shareCtx, {
                type: 'doughnut',
                data: {
                    labels: topSlice.map((c) => `${c.country} (${c.country_code})`),
                    datasets: [
                        {
                            data: topSlice.map((c) => c.device_count),
                            backgroundColor: ['#14b8a6', '#06b6d4', '#8b5cf6', '#f59e0b', '#ec4899', '#3b82f6'],
                            borderColor: '#0A0B10',
                            borderWidth: 2,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '66%',
                    plugins: {
                        legend: {
                            position: 'right',
                            labels: { color: '#cbd5e1', font: { size: 10 }, boxWidth: 10 },
                        },
                    },
                },
            });
        }
    }
});
</script>
@endsection
