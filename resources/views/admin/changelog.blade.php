@extends('layouts.app', ['title' => 'Changelog & Updates'])

@section('content')
<style>
    .changelog-wrap {
        max-width: 1200px;
        margin: 0 auto;
    }
    .glass-card {
        background: rgba(18, 20, 30, 0.88);
        border: 1px solid rgba(255, 255, 255, 0.08);
        border-radius: 20px;
        box-shadow: 0 18px 40px -15px rgba(0, 0, 0, 0.7);
        backdrop-filter: blur(18px);
    }
    .badge-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 10px;
        border-radius: 9999px;
        font-size: 11px;
        font-weight: 700;
        letter-spacing: 0.02em;
    }
    .filter-btn {
        transition: all 0.18s ease;
    }
    .filter-btn.active {
        background: rgba(6, 182, 212, 0.18) !important;
        border-color: rgba(6, 182, 212, 0.5) !important;
        color: #22d3ee !important;
        box-shadow: 0 0 20px -5px rgba(6, 182, 212, 0.4);
    }
    .tag-btn.active {
        background: rgba(255, 255, 255, 0.12) !important;
        border-color: rgba(255, 255, 255, 0.3) !important;
        color: #fff !important;
    }
    .release-card {
        transition: transform 0.2s ease, border-color 0.2s ease;
    }
    .release-card:hover {
        border-color: rgba(255, 255, 255, 0.16);
    }
</style>

<div class="changelog-wrap px-4 py-6 space-y-6">
    <!-- Top Header & Live KPI Dashboard -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-2 border-b border-white/5">
        <div>
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-cyan-500/20 to-blue-500/10 border border-cyan-500/30 flex items-center justify-center text-cyan-400">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
                    </svg>
                </div>
                <div>
                    <h1 class="text-xl md:text-2xl font-black text-white tracking-tight flex items-center gap-2">
                        System Changelog & Release Tracking
                    </h1>
                    <p class="text-xs text-slate-400">
                        Historical release tracking, feature implementations, bug fixes, and security patches for Mobile App and Backend.
                    </p>
                </div>
            </div>
        </div>

        <!-- Deployment Reference Pill -->
        <div class="flex items-center gap-2">
            <button onclick="toggleDeployHelp()" class="px-3 py-1.5 rounded-xl text-xs font-semibold bg-white/5 hover:bg-white/10 text-slate-300 border border-white/10 transition-all flex items-center gap-2">
                <svg class="w-3.5 h-3.5 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span>Deploy Cheatsheet</span>
            </button>
        </div>
    </div>

    <!-- Quick Stats Metric Cards -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
        <!-- Current Mobile -->
        <div class="glass-card p-4">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Mobile Version</div>
            <div class="mt-1 flex items-baseline gap-2">
                <span class="text-lg font-black text-cyan-400 font-mono">{{ $stats['mobile_version'] }}</span>
                <span class="text-[9px] font-bold text-emerald-400 bg-emerald-500/10 px-1.5 py-0.5 rounded border border-emerald-500/20">LIVE</span>
            </div>
            <div class="text-[11px] text-slate-400 mt-1">iOS & Android (Expo 54)</div>
        </div>

        <!-- Current Backend -->
        <div class="glass-card p-4">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Backend Version</div>
            <div class="mt-1 flex items-baseline gap-2">
                <span class="text-lg font-black text-indigo-400 font-mono">{{ $stats['backend_version'] }}</span>
                <span class="text-[9px] font-bold text-emerald-400 bg-emerald-500/10 px-1.5 py-0.5 rounded border border-emerald-500/20">LIVE</span>
            </div>
            <div class="text-[11px] text-slate-400 mt-1">Laravel API & WAF</div>
        </div>

        <!-- Total Releases -->
        <div class="glass-card p-4">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Total Releases</div>
            <div class="mt-1 text-lg font-black text-white font-mono">{{ $stats['total_releases'] }}</div>
            <div class="text-[11px] text-slate-400 mt-1">Tracked milestones</div>
        </div>

        <!-- Features -->
        <div class="glass-card p-4">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Features</div>
            <div class="mt-1 text-lg font-black text-emerald-400 font-mono">{{ $stats['feature_count'] }}</div>
            <div class="text-[11px] text-slate-400 mt-1">Shipped & active</div>
        </div>

        <!-- Bug Fixes -->
        <div class="glass-card p-4">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Bug Fixes</div>
            <div class="mt-1 text-lg font-black text-amber-400 font-mono">{{ $stats['fix_count'] }}</div>
            <div class="text-[11px] text-slate-400 mt-1">Resolved issues</div>
        </div>

        <!-- Security Patches -->
        <div class="glass-card p-4">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Security</div>
            <div class="mt-1 text-lg font-black text-rose-400 font-mono">{{ $stats['security_count'] }}</div>
            <div class="text-[11px] text-slate-400 mt-1">WAF & licenses</div>
        </div>
    </div>

    <!-- Collapsible Deploy Cheat Sheet -->
    <div id="deploy-help-panel" class="hidden glass-card p-5 border-cyan-500/30 bg-cyan-950/20 space-y-4">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-2">
                <span class="w-2 h-2 rounded-full bg-cyan-400 animate-ping"></span>
                <span class="text-xs font-bold uppercase tracking-wider text-cyan-300">Fast Deployment Reference</span>
            </div>
            <button onclick="toggleDeployHelp()" class="text-slate-400 hover:text-white text-xs">✕ Close</button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs font-mono">
            <div class="bg-black/60 p-3 rounded-xl border border-white/5 space-y-2">
                <div class="text-slate-400 font-sans font-bold flex items-center justify-between">
                    <span>1. Production Backend (cPanel Terminal)</span>
                    <button onclick="copyToClipboard('cd /home/vrmthdfl/moviecat.djstube.com && git pull origin main && php artisan optimize:clear')" class="text-cyan-400 hover:underline text-[10px]">Copy</button>
                </div>
                <code class="text-slate-200 block text-[11px] break-all">cd /home/vrmthdfl/moviecat.djstube.com && git pull origin main && php artisan optimize:clear</code>
            </div>
            <div class="bg-black/60 p-3 rounded-xl border border-white/5 space-y-2">
                <div class="text-slate-400 font-sans font-bold flex items-center justify-between">
                    <span>2. Mobile OTA Push (Terminal)</span>
                    <button onclick="copyToClipboard('cd /Users/macbook/Documents/Development/moviecat && npx eas-cli@latest update --channel production --message \'App updates\'')" class="text-cyan-400 hover:underline text-[10px]">Copy</button>
                </div>
                <code class="text-slate-200 block text-[11px] break-all">cd /Users/macbook/Documents/Development/moviecat && npx eas-cli@latest update --channel production --message "Release updates"</code>
            </div>
        </div>
    </div>

    <!-- Filter & Search Toolbar -->
    <div class="glass-card p-4 space-y-3">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <!-- Platform Pills -->
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" onclick="setPlatformFilter('all')" class="filter-btn active px-3 py-1.5 rounded-xl text-xs font-semibold bg-white/5 text-slate-300 border border-white/10" data-platform="all">
                    All Platforms
                </button>
                <button type="button" onclick="setPlatformFilter('mobile')" class="filter-btn px-3 py-1.5 rounded-xl text-xs font-semibold bg-white/5 text-slate-300 border border-white/10 flex items-center gap-1.5" data-platform="mobile">
                    <svg class="w-3.5 h-3.5 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                    </svg>
                    <span>Mobile App (iOS/Android)</span>
                </button>
                <button type="button" onclick="setPlatformFilter('backend')" class="filter-btn px-3 py-1.5 rounded-xl text-xs font-semibold bg-white/5 text-slate-300 border border-white/10 flex items-center gap-1.5" data-platform="backend">
                    <svg class="w-3.5 h-3.5 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01" />
                    </svg>
                    <span>Admin Backend & API</span>
                </button>
            </div>

            <!-- Instant Search Input -->
            <div class="relative w-full lg:w-72">
                <input
                    type="text"
                    id="changelog-search"
                    placeholder="Search features, fixes, commits..."
                    class="w-full px-3.5 py-2 pl-9 bg-black/40 border border-white/10 rounded-xl text-xs text-white placeholder-slate-400 focus:outline-none focus:border-cyan-500 transition-all"
                    oninput="filterChangelog()"
                />
                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
            </div>
        </div>

        <!-- Tag Filters -->
        <div class="flex flex-wrap items-center gap-1.5 pt-2 border-t border-white/5 text-xs">
            <span class="text-slate-400 text-[11px] font-bold uppercase tracking-wider mr-1">Category:</span>
            <button type="button" onclick="setCategoryFilter('all')" class="tag-btn active px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-white/5 text-slate-300 border border-white/5" data-category="all">All</button>
            <button type="button" onclick="setCategoryFilter('security')" class="tag-btn px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-white/5 text-slate-300 border border-white/5 flex items-center gap-1" data-category="security">
                <span class="w-1.5 h-1.5 rounded-full bg-rose-400"></span> Security
            </button>
            <button type="button" onclick="setCategoryFilter('feature')" class="tag-btn px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-white/5 text-slate-300 border border-white/5 flex items-center gap-1" data-category="feature">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span> Features
            </button>
            <button type="button" onclick="setCategoryFilter('fix')" class="tag-btn px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-white/5 text-slate-300 border border-white/5 flex items-center gap-1" data-category="fix">
                <span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span> Bug Fixes
            </button>
            <button type="button" onclick="setCategoryFilter('payment')" class="tag-btn px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-white/5 text-slate-300 border border-white/5 flex items-center gap-1" data-category="payment">
                <span class="w-1.5 h-1.5 rounded-full bg-teal-400"></span> Payments
            </button>
            <button type="button" onclick="setCategoryFilter('ui')" class="tag-btn px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-white/5 text-slate-300 border border-white/5 flex items-center gap-1" data-category="ui">
                <span class="w-1.5 h-1.5 rounded-full bg-purple-400"></span> UI & Theming
            </button>
            <button type="button" onclick="setCategoryFilter('player')" class="tag-btn px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-white/5 text-slate-300 border border-white/5 flex items-center gap-1" data-category="player">
                <span class="w-1.5 h-1.5 rounded-full bg-cyan-400"></span> Video Player
            </button>
        </div>
    </div>

    <!-- Timeline Releases Container -->
    <div id="releases-container" class="space-y-6">
        @foreach($releases as $rel)
            <div
                class="release-card glass-card p-6 relative overflow-hidden"
                data-platform="{{ $rel['platform'] }}"
                data-categories="{{ implode(',', $rel['categories']) }}"
                data-version="{{ $rel['version'] }}"
                data-search="{{ strtolower($rel['version'] . ' ' . $rel['platform_label'] . ' ' . $rel['summary'] . ' ' . collect($rel['items'])->pluck('title')->implode(' ') . ' ' . collect($rel['items'])->pluck('desc')->implode(' ')) }}"
            >
                <!-- Top Accent Line -->
                @if($rel['status'] === 'current')
                    <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-cyan-500 via-indigo-500 to-emerald-500"></div>
                @else
                    <div class="absolute top-0 left-0 right-0 h-0.5 bg-white/10"></div>
                @endif

                <!-- Release Header -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-white/5">
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="text-xl font-black text-white font-mono tracking-tight">{{ $rel['version'] }}</span>

                        <!-- Platform Badge -->
                        @if($rel['platform'] === 'mobile')
                            <span class="badge-pill bg-cyan-500/15 text-cyan-300 border border-cyan-500/30">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                                </svg>
                                <span>{{ $rel['platform_label'] }}</span>
                            </span>
                        @else
                            <span class="badge-pill bg-indigo-500/15 text-indigo-300 border border-indigo-500/30">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01" />
                                </svg>
                                <span>{{ $rel['platform_label'] }}</span>
                            </span>
                        @endif

                        <!-- Status Badge -->
                        @if($rel['status'] === 'current')
                            <span class="badge-pill bg-emerald-500/15 text-emerald-400 border border-emerald-500/30">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                <span>{{ $rel['status_label'] }}</span>
                            </span>
                        @elseif($rel['status'] === 'stable')
                            <span class="badge-pill bg-blue-500/15 text-blue-300 border border-blue-500/30">
                                <span>{{ $rel['status_label'] }}</span>
                            </span>
                        @else
                            <span class="badge-pill bg-slate-500/15 text-slate-400 border border-slate-500/30">
                                <span>{{ $rel['status_label'] }}</span>
                            </span>
                        @endif
                    </div>

                    <div class="flex items-center gap-3 text-xs text-slate-400">
                        <span class="flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                            <span>{{ $rel['date'] }}</span>
                        </span>
                        <span class="px-2 py-0.5 rounded bg-black/40 border border-white/5 font-mono text-[11px] text-slate-400">{{ $rel['tag'] }}</span>
                    </div>
                </div>

                <!-- Release Summary Highlight -->
                <div class="mt-3 p-3 rounded-xl bg-white/[0.02] border border-white/5 text-xs text-slate-300 leading-relaxed">
                    {{ $rel['summary'] }}
                </div>

                <!-- Changes Items Grid -->
                <div class="mt-4 space-y-2.5">
                    @foreach($rel['items'] as $item)
                        <div class="release-item p-3 rounded-xl bg-black/20 border border-white/5 hover:border-white/10 transition-all flex items-start gap-3" data-item-type="{{ $item['type'] }}">
                            <!-- Type Icon -->
                            <div class="mt-0.5 flex-shrink-0">
                                @if($item['type'] === 'security')
                                    <span class="w-6 h-6 rounded-lg bg-rose-500/15 border border-rose-500/30 text-rose-400 flex items-center justify-center text-[10px]" title="Security Patch">
                                        🛡️
                                    </span>
                                @elseif($item['type'] === 'feature')
                                    <span class="w-6 h-6 rounded-lg bg-emerald-500/15 border border-emerald-500/30 text-emerald-400 flex items-center justify-center text-[10px]" title="New Feature">
                                        ✨
                                    </span>
                                @elseif($item['type'] === 'fix')
                                    <span class="w-6 h-6 rounded-lg bg-amber-500/15 border border-amber-500/30 text-amber-400 flex items-center justify-center text-[10px]" title="Bug Fix">
                                        🐛
                                    </span>
                                @elseif($item['type'] === 'payment')
                                    <span class="w-6 h-6 rounded-lg bg-teal-500/15 border border-teal-500/30 text-teal-400 flex items-center justify-center text-[10px]" title="Payment System">
                                        💳
                                    </span>
                                @elseif($item['type'] === 'ui')
                                    <span class="w-6 h-6 rounded-lg bg-purple-500/15 border border-purple-500/30 text-purple-400 flex items-center justify-center text-[10px]" title="UI & Theming">
                                        🎨
                                    </span>
                                @elseif($item['type'] === 'player')
                                    <span class="w-6 h-6 rounded-lg bg-cyan-500/15 border border-cyan-500/30 text-cyan-400 flex items-center justify-center text-[10px]" title="Video Player">
                                        🎬
                                    </span>
                                @elseif($item['type'] === 'geo')
                                    <span class="w-6 h-6 rounded-lg bg-teal-500/15 border border-teal-500/30 text-teal-400 flex items-center justify-center text-[10px]" title="Audience & Geo">
                                        🌍
                                    </span>
                                @else
                                    <span class="w-6 h-6 rounded-lg bg-blue-500/15 border border-blue-500/30 text-blue-400 flex items-center justify-center text-[10px]" title="Improvement">
                                        ⚙️
                                    </span>
                                @endif
                            </div>

                            <!-- Content -->
                            <div class="flex-1 min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h4 class="text-xs font-bold text-white tracking-tight">{{ $item['title'] }}</h4>
                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase tracking-wider
                                        @if($item['type'] === 'security') bg-rose-500/15 text-rose-300 border border-rose-500/30
                                        @elseif($item['type'] === 'feature') bg-emerald-500/15 text-emerald-300 border border-emerald-500/30
                                        @elseif($item['type'] === 'fix') bg-amber-500/15 text-amber-300 border border-amber-500/30
                                        @elseif($item['type'] === 'payment') bg-teal-500/15 text-teal-300 border border-teal-500/30
                                        @elseif($item['type'] === 'ui') bg-purple-500/15 text-purple-300 border border-purple-500/30
                                        @elseif($item['type'] === 'player') bg-cyan-500/15 text-cyan-300 border border-cyan-500/30
                                        @else bg-slate-500/15 text-slate-300 border border-slate-500/30
                                        @endif
                                    ">
                                        {{ $item['type'] }}
                                    </span>
                                </div>
                                <p class="text-xs text-slate-400 mt-1 leading-relaxed">{{ $item['desc'] }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach

        <!-- Empty State -->
        <div id="no-results-state" class="hidden glass-card p-12 text-center space-y-3">
            <div class="w-12 h-12 rounded-2xl bg-white/5 border border-white/10 flex items-center justify-center mx-auto text-slate-400">
                🔍
            </div>
            <h3 class="text-sm font-bold text-white">No changelog entries found</h3>
            <p class="text-xs text-slate-400 max-w-sm mx-auto">Try clearing your search query or switching to All Platforms / All Categories.</p>
            <button onclick="resetFilters()" class="px-3.5 py-1.5 rounded-xl text-xs font-semibold bg-cyan-500/20 text-cyan-300 border border-cyan-500/30 hover:bg-cyan-500/30 transition-all">
                Reset Filters
            </button>
        </div>
    </div>
</div>

<script>
    let currentPlatform = 'all';
    let currentCategory = 'all';

    function setPlatformFilter(platform) {
        currentPlatform = platform;
        document.querySelectorAll('.filter-btn').forEach(btn => {
            if (btn.getAttribute('data-platform') === platform) {
                btn.classList.add('active');
            } else {
                btn.classList.remove('active');
            }
        });
        filterChangelog();
    }

    function setCategoryFilter(category) {
        currentCategory = category;
        document.querySelectorAll('.tag-btn').forEach(btn => {
            if (btn.getAttribute('data-category') === category) {
                btn.classList.add('active');
            } else {
                btn.classList.remove('active');
            }
        });
        filterChangelog();
    }

    function filterChangelog() {
        const query = (document.getElementById('changelog-search').value || '').trim().toLowerCase();
        const cards = document.querySelectorAll('.release-card');
        let visibleCount = 0;

        cards.forEach(card => {
            const cardPlatform = card.getAttribute('data-platform');
            const cardCategories = (card.getAttribute('data-categories') || '').split(',');
            const cardSearch = card.getAttribute('data-search') || '';

            // 1. Platform Match
            const matchesPlatform = (currentPlatform === 'all' || cardPlatform === currentPlatform);

            // 2. Category Match
            const matchesCategory = (currentCategory === 'all' || cardCategories.includes(currentCategory));

            // 3. Search Query Match
            const matchesQuery = !query || cardSearch.includes(query);

            if (matchesPlatform && matchesCategory && matchesQuery) {
                card.style.display = '';
                visibleCount++;

                // Also optionally highlight matching items inside card
                const items = card.querySelectorAll('.release-item');
                items.forEach(item => {
                    const itemType = item.getAttribute('data-item-type');
                    if (currentCategory === 'all' || itemType === currentCategory) {
                        item.style.display = '';
                    } else {
                        item.style.display = 'none';
                    }
                });
            } else {
                card.style.display = 'none';
            }
        });

        const emptyState = document.getElementById('no-results-state');
        if (visibleCount === 0) {
            emptyState.classList.remove('hidden');
        } else {
            emptyState.classList.add('hidden');
        }
    }

    function resetFilters() {
        document.getElementById('changelog-search').value = '';
        setPlatformFilter('all');
        setCategoryFilter('all');
    }

    function toggleDeployHelp() {
        const panel = document.getElementById('deploy-help-panel');
        if (panel) {
            panel.classList.toggle('hidden');
        }
    }

    function copyToClipboard(text) {
        navigator.clipboard.writeText(text).then(() => {
            alert('Copied to clipboard: \n' + text);
        }).catch(() => {});
    }
</script>
@endsection
