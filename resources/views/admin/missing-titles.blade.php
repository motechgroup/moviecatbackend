@extends('layouts.app', ['title' => 'Missing Titles & Playback Reports'])

@section('content')
<div class="space-y-6 max-w-7xl mx-auto">

    <!-- HERO HEADER -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 p-6 sm:p-8 rounded-3xl glass-panel relative overflow-hidden border border-amber-500/25 shadow-2xl">
        <div class="absolute -top-24 -right-24 w-96 h-96 bg-gradient-to-br from-amber-500/15 via-rose-500/10 to-transparent rounded-full blur-3xl pointer-events-none"></div>

        <div class="space-y-2 relative z-10">
            <div class="flex items-center gap-2 flex-wrap">
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-amber-500/15 text-amber-300 border border-amber-500/30">
                    <span class="w-2 h-2 rounded-full bg-amber-400 {{ ($stats['unresolvedTitles'] ?? 0) > 0 ? 'animate-pulse' : '' }}"></span>
                    User Reports &amp; Stream Health
                </span>
                <span class="text-xs text-slate-400 font-mono">• {{ number_format($stats['totalReports'] ?? 0) }} matching report events</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-black text-white tracking-tight">
                🚩 Missing Titles &amp; Unplayable Stream Reports
            </h1>
            <p class="text-xs sm:text-sm text-slate-400 max-w-2xl leading-relaxed">
                Every movie or episode users tapped <strong class="text-white">Report Missing Title</strong> on, plus auto-detected missing streams and unplayable titles — with full device, OS, resolution, and error details.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 relative z-10">
            @if(($stats['unresolvedTitles'] ?? 0) > 0)
                <form
                    method="POST"
                    action="{{ route('admin.missing-titles.notifyAll') }}"
                    onsubmit="return confirm('Queue personalized Title Found alerts for EVERY user with an open report? Each user will receive an alert linked to the exact title they reported.');"
                >
                    @csrf
                    @if(!empty($filters['issue']))
                        <input type="hidden" name="issue" value="{{ $filters['issue'] }}">
                    @endif
                    <button
                        type="submit"
                        class="px-3.5 py-2 rounded-xl bg-indigo-500/20 hover:bg-indigo-500/30 text-indigo-200 border border-indigo-400/40 text-xs font-extrabold transition-all flex items-center gap-1.5"
                    >
                        <span>🔔</span>
                        <span>Notify All Users ({{ number_format($stats['unresolvedTitles'] ?? 0) }})</span>
                    </button>
                </form>

                <form
                    method="POST"
                    action="{{ route('admin.missing-titles.resolveAll') }}"
                    onsubmit="return confirm('Mark ALL open missing title reports as resolved?');"
                >
                    @csrf
                    @if(!empty($filters['issue']))
                        <input type="hidden" name="issue" value="{{ $filters['issue'] }}">
                    @endif
                    <button
                        type="submit"
                        class="px-3.5 py-2 rounded-xl bg-amber-500/20 hover:bg-amber-500/30 text-amber-200 border border-amber-400/40 text-xs font-extrabold transition-all flex items-center gap-1.5"
                    >
                        <span>✔</span>
                        <span>Resolve All</span>
                    </button>
                </form>
            @endif
            @if($groupedTitles->count() > 0)
                <button
                    type="button"
                    id="copy-all-missing-btn"
                    onclick="copyAllMissingTitles()"
                    class="px-3.5 py-2 rounded-xl bg-sky-500/15 hover:bg-sky-500/25 text-sky-300 border border-sky-500/30 text-xs font-bold transition-all flex items-center gap-1.5"
                >
                    <span>📋</span>
                    <span>Copy All for Chat</span>
                </button>
            @endif
            <a href="{{ route('admin.missing-titles.export') }}" class="px-3.5 py-2 rounded-xl bg-emerald-500/15 hover:bg-emerald-500/25 text-emerald-300 border border-emerald-500/30 text-xs font-bold transition-all flex items-center gap-1.5">
                <span>📥</span>
                <span>Export CSV</span>
            </a>
            <a href="{{ route('admin.errors.index') }}" class="px-3.5 py-2 rounded-xl bg-rose-500/15 hover:bg-rose-500/25 text-rose-300 border border-rose-500/30 text-xs font-bold transition-all flex items-center gap-1.5">
                <span>⚠️</span>
                <span>App Error Logs &rarr;</span>
            </a>
            <a href="{{ route('admin.dashboard') }}" class="px-3.5 py-2 rounded-xl bg-white/5 hover:bg-white/10 text-slate-300 border border-white/10 text-xs font-bold transition-all">
                &larr; Dashboard
            </a>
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

    <!-- KPI SUMMARY CARDS -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <a href="{{ route('admin.missing-titles.index', ['issue' => 'missing_title', 'status' => 'unresolved']) }}" class="p-5 rounded-3xl glass-panel border border-rose-500/25 hover:border-rose-500/50 transition-all block">
            <div class="text-[10px] font-bold uppercase tracking-wider text-rose-400">🚩 User Reported Missing</div>
            <div class="text-3xl font-black text-rose-300 mt-2 font-mono">{{ number_format($stats['userReported'] ?? 0) }}</div>
            <div class="text-[11px] text-slate-400 mt-1.5">Explicit user button clicks</div>
        </a>

        <a href="{{ route('admin.missing-titles.index', ['issue' => 'missing_stream', 'status' => 'unresolved']) }}" class="p-5 rounded-3xl glass-panel border border-amber-500/25 hover:border-amber-500/50 transition-all block">
            <div class="text-[10px] font-bold uppercase tracking-wider text-amber-400">Auto-Detected No Stream</div>
            <div class="text-3xl font-black text-amber-300 mt-2 font-mono">{{ number_format($stats['missingStream'] ?? 0) }}</div>
            <div class="text-[11px] text-slate-400 mt-1.5">0 qualities returned by resolver</div>
        </a>

        <a href="{{ route('admin.missing-titles.index', ['issue' => 'unplayable_stream', 'status' => 'unresolved']) }}" class="p-5 rounded-3xl glass-panel border border-purple-500/25 hover:border-purple-500/50 transition-all block">
            <div class="text-[10px] font-bold uppercase tracking-wider text-purple-400">Unplayable Streams</div>
            <div class="text-3xl font-black text-purple-300 mt-2 font-mono">{{ number_format($stats['unplayable'] ?? 0) }}</div>
            <div class="text-[11px] text-slate-400 mt-1.5">Failed playback after recovery</div>
        </a>

        <a href="{{ route('admin.missing-titles.index', ['status' => 'resolved']) }}" class="p-5 rounded-3xl glass-panel border border-emerald-500/25 hover:border-emerald-500/50 transition-all block">
            <div class="text-[10px] font-bold uppercase tracking-wider text-emerald-400">Resolved Reports</div>
            <div class="text-3xl font-black text-emerald-300 mt-2 font-mono">{{ number_format($stats['resolvedReports'] ?? 0) }}</div>
            <div class="text-[11px] text-slate-400 mt-1.5">Marked fixed by admin</div>
        </a>
    </div>

    <!-- FILTER & SEARCH BAR -->
    <div class="p-4 rounded-2xl glass-panel border border-white/10">
        <form method="GET" action="{{ route('admin.missing-titles.index') }}" class="flex flex-wrap items-center gap-2.5">
            <input
                type="text"
                name="search"
                value="{{ $filters['search'] ?? '' }}"
                placeholder="Search title, TMDB ID, reason, username..."
                class="flex-1 min-w-[220px] bg-[#12131A] border border-white/10 rounded-xl px-4 py-2 text-xs text-white placeholder-slate-500 focus:outline-none focus:border-amber-400"
            />
            <select name="issue" class="bg-[#12131A] border border-white/10 rounded-xl px-3 py-2 text-xs text-slate-200">
                <option value="">All Issue Types</option>
                <option value="missing_title" {{ ($filters['issue'] ?? '') === 'missing_title' ? 'selected' : '' }}>🚩 User Reported Missing</option>
                <option value="missing_stream" {{ ($filters['issue'] ?? '') === 'missing_stream' ? 'selected' : '' }}>Auto-Detected Missing Stream</option>
                <option value="unplayable_stream" {{ ($filters['issue'] ?? '') === 'unplayable_stream' ? 'selected' : '' }}>Unplayable Stream</option>
            </select>
            <select name="media_type" class="bg-[#12131A] border border-white/10 rounded-xl px-3 py-2 text-xs text-slate-200">
                <option value="">Movies &amp; TV</option>
                <option value="movie" {{ ($filters['media_type'] ?? '') === 'movie' ? 'selected' : '' }}>Movies Only</option>
                <option value="tv" {{ ($filters['media_type'] ?? '') === 'tv' ? 'selected' : '' }}>TV Series Only</option>
            </select>
            <select name="status" class="bg-[#12131A] border border-white/10 rounded-xl px-3 py-2 text-xs text-slate-200">
                <option value="unresolved" {{ ($filters['status'] ?? 'unresolved') === 'unresolved' ? 'selected' : '' }}>Unresolved Only</option>
                <option value="resolved" {{ ($filters['status'] ?? '') === 'resolved' ? 'selected' : '' }}>Resolved Only</option>
                <option value="all" {{ ($filters['status'] ?? '') === 'all' ? 'selected' : '' }}>All Statuses</option>
            </select>
            <button type="submit" class="px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-black text-xs font-extrabold transition-all">
                Filter
            </button>
            @if(request()->hasAny(['search', 'issue', 'media_type', 'status']))
                <a href="{{ route('admin.missing-titles.index') }}" class="px-3 py-2 rounded-xl bg-white/5 hover:bg-white/10 text-slate-300 text-xs font-semibold">
                    Reset
                </a>
            @endif
        </form>
    </div>

    <!-- GROUPED MISSING TITLES LIST WITH EXPANDABLE FORENSIC DETAILS -->
    <div class="space-y-3">
        @forelse($groupedTitles as $idx => $item)
            <div class="rounded-3xl glass-panel border {{ $item->is_user_reported ? 'border-rose-500/30' : 'border-white/10' }} overflow-hidden shadow-xl">
                <div class="p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                    <!-- Left: Title & Metadata -->
                    <div class="space-y-1.5 min-w-0 flex-1">
                        <div class="flex items-center gap-2 flex-wrap">
                            @if($item->is_user_reported)
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-500/20 text-rose-300 border border-rose-500/40">
                                    🚩 User Reported Missing
                                </span>
                            @elseif($item->issue_type === 'missing_stream')
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/15 text-amber-300 border border-amber-500/30">
                                    Missing Stream
                                </span>
                            @else
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-purple-500/20 text-purple-300 border border-purple-500/35">
                                    Unplayable Stream
                                </span>
                            @endif

                            <span class="px-2 py-0.5 rounded text-[10px] font-extrabold uppercase {{ $item->media_type === 'tv' ? 'bg-purple-500/20 text-purple-300' : 'bg-sky-500/20 text-sky-300' }}">
                                {{ $item->media_type === 'tv' ? 'TV Series' : 'Movie' }}
                            </span>

                            @if($item->season && $item->episode)
                                <span class="px-2 py-0.5 rounded bg-amber-500/15 text-amber-300 font-mono text-[10px] font-bold">
                                    S{{ $item->season }}:E{{ $item->episode }}
                                </span>
                            @endif

                            @if($item->resolved)
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/15 text-emerald-400 border border-emerald-500/30">
                                    ✔ Resolved
                                </span>
                            @endif

                            @if(($item->notified_count ?? 0) > 0)
                                @if(($item->pending_user_count ?? 0) > 0)
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-500/20 text-sky-300 border border-sky-400/40">
                                        🔔 Notified • {{ $item->pending_user_count }} Awaiting User
                                    </span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
                                        🔔 {{ $item->notified_count }} Seen by User
                                    </span>
                                @endif
                            @endif
                        </div>

                        <div class="text-base sm:text-lg font-black text-white flex items-baseline gap-2 flex-wrap">
                            <span>{{ $item->title }}</span>
                            @if(!empty($item->year))
                                <span class="text-sm font-semibold text-slate-400">({{ $item->year }})</span>
                            @endif
                            @if(!empty($item->media_id))
                                <span class="text-[11px] font-mono text-slate-500">TMDB/ID: {{ $item->media_id }}</span>
                            @endif
                        </div>

                        <div class="text-xs text-slate-300">
                            <span class="text-slate-500">Latest reason:</span> {{ $item->last_reason }}
                        </div>

                        <div class="flex items-center gap-3 flex-wrap text-[11px] font-mono text-slate-400 pt-1">
                            <span><strong class="text-amber-300">{{ $item->report_count }}</strong> {{ $item->report_count === 1 ? 'report' : 'reports' }}</span>
                            <span>•</span>
                            <span><strong class="text-white">{{ $item->affected_devices }}</strong> {{ $item->affected_devices === 1 ? 'user/device' : 'users/devices' }}</span>
                            @if(!empty($item->resolutions))
                                <span>•</span>
                                <span>Resolutions: <strong class="text-orange-300">{{ implode(', ', $item->resolutions) }}</strong></span>
                            @endif
                            <span>•</span>
                            <span>Last reported: {{ $item->last_reported_at ? $item->last_reported_at->diffForHumans() : 'N/A' }}</span>
                        </div>
                    </div>

                    <!-- Right: Actions -->
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        @php
                            $copyEp = ($item->season && $item->episode) ? " S{$item->season}:E{$item->episode}" : '';
                            $copyYear = !empty($item->year) ? " ({$item->year})" : '';
                            $copyId = !empty($item->media_id) ? " | TMDB: {$item->media_id}" : '';
                            $copyRes = !empty($item->resolutions) ? ' | Res: ' . implode(', ', $item->resolutions) : '';
                            $copySummary = "{$item->title}{$copyYear}{$copyEp} [" . strtoupper($item->media_type) . "{$copyId}] — {$item->issue_type}{$copyRes} — {$item->last_reason}";
                        @endphp
                        <button
                            type="button"
                            data-copy-text="{{ $copySummary }}"
                            onclick="copySingleMissingTitle(this)"
                            class="missing-copy-item px-3 py-2 rounded-xl bg-white/5 hover:bg-white/15 text-slate-200 border border-white/15 text-xs font-bold transition-all"
                            title="Copy title & error details for troubleshooting"
                        >
                            📋 Copy
                        </button>

                        <button
                            type="button"
                            onclick="document.getElementById('missing-detail-{{ $idx }}').classList.toggle('hidden')"
                            class="px-3.5 py-2 rounded-xl bg-white/5 hover:bg-white/10 text-white border border-white/15 text-xs font-bold transition-all"
                        >
                            🔍 Details ({{ count($item->reports) }})
                        </button>

                        <button
                            type="button"
                            onclick="document.getElementById('notify-found-{{ $idx }}').classList.toggle('hidden')"
                            class="px-3.5 py-2 rounded-xl bg-sky-500/20 hover:bg-sky-500/30 text-sky-200 border border-sky-400/40 text-xs font-extrabold transition-all"
                        >
                            🔔 {{ $item->resolved ? 'Notify Users' : 'Found & Notify' }}
                        </button>

                        @if(!$item->resolved)
                            <form method="POST" action="{{ route('admin.missing-titles.resolveGroup') }}">
                                @csrf
                                @foreach($item->ids as $rid)
                                    <input type="hidden" name="ids[]" value="{{ $rid }}">
                                @endforeach
                                <button type="submit" class="px-3.5 py-2 rounded-xl bg-emerald-500/15 hover:bg-emerald-500/25 text-emerald-300 border border-emerald-500/35 text-xs font-bold transition-all">
                                    ✔ Mark Resolved
                                </button>
                            </form>
                        @endif

                        <form method="POST" action="{{ route('admin.missing-titles.deleteGroup') }}" onsubmit="return confirm('Delete all reports for {{ addslashes($item->title) }}?')">
                            @csrf
                            @method('DELETE')
                            @foreach($item->ids as $rid)
                                <input type="hidden" name="ids[]" value="{{ $rid }}">
                            @endforeach
                            <button type="submit" class="px-3 py-2 rounded-xl bg-rose-500/10 hover:bg-rose-500/25 text-rose-300 border border-rose-500/30 text-xs font-bold transition-all">
                                🗑
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Inline "Found & Notify Users" Composer -->
                <div id="notify-found-{{ $idx }}" class="hidden border-t border-sky-500/25 bg-sky-950/20 p-4 sm:p-5">
                    <form method="POST" action="{{ route('admin.missing-titles.notifyFound') }}" class="space-y-3">
                        @csrf
                        @foreach($item->ids as $rid)
                            <input type="hidden" name="ids[]" value="{{ $rid }}">
                        @endforeach
                        <input type="hidden" name="title" value="{{ $item->title }}">
                        <input type="hidden" name="media_type" value="{{ $item->media_type }}">
                        <input type="hidden" name="media_id" value="{{ $item->media_id }}">
                        <input type="hidden" name="year" value="{{ $item->year }}">
                        <input type="hidden" name="season" value="{{ $item->season }}">
                        <input type="hidden" name="episode" value="{{ $item->episode }}">

                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div>
                                <div class="text-xs font-extrabold text-sky-300">
                                    🔔 Push "Title Found" Login Modal to {{ $item->affected_devices }} {{ $item->affected_devices === 1 ? 'User' : 'Users' }}
                                </div>
                                <p class="text-[11px] text-slate-400 mt-0.5">
                                    Users who reported <strong class="text-white">{{ $item->title }}</strong> will see a popup modal every time they open MovieCat until they either check out the title or click <strong class="text-white">Noted</strong> — at which point the report auto-resolves.
                                </p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <div class="md:col-span-2">
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Notification Message</label>
                                <input
                                    type="text"
                                    name="message"
                                    value="Good news! &quot;{{ $item->title }}&quot; is now available to stream and download on MovieCat."
                                    class="w-full bg-[#12131A] border border-white/15 rounded-xl px-3.5 py-2 text-xs text-white focus:outline-none focus:border-sky-400"
                                />
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Poster URL (Optional)</label>
                                <input
                                    type="url"
                                    name="poster_url"
                                    value="{{ $item->poster ?? '' }}"
                                    placeholder="https://image.tmdb.org/..."
                                    class="w-full bg-[#12131A] border border-white/15 rounded-xl px-3.5 py-2 text-xs text-white placeholder-slate-500 focus:outline-none focus:border-sky-400"
                                />
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-2">
                            <button
                                type="button"
                                onclick="document.getElementById('notify-found-{{ $idx }}').classList.add('hidden')"
                                class="px-3.5 py-2 rounded-xl bg-white/5 hover:bg-white/10 text-slate-300 text-xs font-semibold"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                class="px-4 py-2 rounded-xl bg-sky-500 hover:bg-sky-400 text-black text-xs font-extrabold transition-all"
                            >
                                🚀 Send Popup Modal Alert
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Expandable Individual Reports & Device Forensics -->
                <div id="missing-detail-{{ $idx }}" class="hidden border-t border-white/10 bg-black/30 p-4 sm:p-5">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-3">
                        Individual User Reports &amp; Device Diagnostics ({{ count($item->reports) }})
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="text-[10px] uppercase font-mono text-slate-500 border-b border-white/10">
                                <tr>
                                    <th class="py-2 pr-3">When</th>
                                    <th class="py-2 px-3">User / Device</th>
                                    <th class="py-2 px-3">Type &amp; Screen</th>
                                    <th class="py-2 px-3">Resolution</th>
                                    <th class="py-2 px-3">Exact Reason</th>
                                    <th class="py-2 pl-3 text-right">App / OS</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/5 text-slate-300">
                                @foreach($item->reports as $rep)
                                    <tr>
                                        <td class="py-2.5 pr-3 font-mono text-[11px] text-slate-400 whitespace-nowrap">
                                            {{ $rep->created_at ? $rep->created_at->format('d M Y, H:i') : 'N/A' }}
                                            <div class="text-[9px] text-slate-500">{{ $rep->created_at ? $rep->created_at->diffForHumans() : '' }}</div>
                                        </td>
                                        <td class="py-2.5 px-3">
                                            @if($rep->device_id)
                                                <a href="{{ route('admin.devices.show', $rep->device_id) }}" class="font-bold text-sky-300 hover:underline">
                                                    {{ $rep->username }}
                                                </a>
                                            @else
                                                <span class="font-bold text-white">{{ $rep->username }}</span>
                                            @endif
                                            <div class="text-[10px] text-slate-500 font-mono">{{ $rep->device_model }}</div>
                                        </td>
                                        <td class="py-2.5 px-3 font-mono text-[11px]">
                                            <span class="{{ $rep->error_type === 'missing_title' ? 'text-rose-300 font-bold' : 'text-amber-300' }}">{{ $rep->error_type }}</span>
                                            <div class="text-[10px] text-slate-500">{{ $rep->screen }}</div>
                                        </td>
                                        <td class="py-2.5 px-3 font-mono text-[11px] text-orange-300">
                                            {{ $rep->quality ?: 'All / N/A' }}
                                        </td>
                                        <td class="py-2.5 px-3 text-xs text-slate-200 max-w-xs break-words">
                                            {{ $rep->reason }}
                                        </td>
                                        <td class="py-2.5 pl-3 text-right font-mono text-[10px] text-slate-400 whitespace-nowrap">
                                            v{{ $rep->app_version }} • {{ strtoupper($rep->platform) }}
                                            @if($rep->os_version)
                                                <div class="text-[9px] text-slate-500">{{ $rep->os_version }}</div>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @empty
            <div class="p-12 rounded-3xl glass-panel border border-white/10 text-center space-y-2">
                <div class="text-3xl">🎬</div>
                <div class="text-sm font-bold text-white">No Missing Title Reports Matching Your Filter</div>
                <p class="text-xs text-slate-400">
                    When users tap <strong class="text-white">Report Missing Title</strong> on an unavailable movie or episode, full details will appear here immediately.
                </p>
            </div>
        @endforelse
    </div>

</div>

<script>
function copyToClipboardText(text, onDone) {
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(onDone).catch(function() {
            fallbackCopyText(text, onDone);
        });
    } else {
        fallbackCopyText(text, onDone);
    }
}

function fallbackCopyText(text, onDone) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); } catch (e) {}
    document.body.removeChild(ta);
    if (onDone) onDone();
}

function copySingleMissingTitle(btn) {
    var text = btn.getAttribute('data-copy-text') || '';
    if (!text) return;
    var original = btn.innerHTML;
    copyToClipboardText(text, function() {
        btn.innerHTML = '✔ Copied!';
        setTimeout(function() { btn.innerHTML = original; }, 1600);
    });
}

function copyAllMissingTitles() {
    var buttons = document.querySelectorAll('.missing-copy-item');
    var lines = [];
    buttons.forEach(function(b, idx) {
        var t = b.getAttribute('data-copy-text');
        if (t) lines.push((idx + 1) + '. ' + t);
    });
    if (lines.length === 0) return;
    var btn = document.getElementById('copy-all-missing-btn');
    var original = btn ? btn.innerHTML : '';
    copyToClipboardText(lines.join('\n'), function() {
        if (btn) {
            btn.innerHTML = '<span>✔</span><span>Copied ' + lines.length + ' Titles!</span>';
            setTimeout(function() { btn.innerHTML = original; }, 1800);
        }
    });
}
</script>
@endsection
