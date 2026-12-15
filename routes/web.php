<?php

use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\SecurityController;
use App\Http\Controllers\Api\SubscriptionController;
use Illuminate\Support\Facades\Route;

// Named login fallback for Laravel's Authenticate middleware
Route::get('/login', fn() => redirect()->route('admin.login'))->name('login');

// Public Root Redirect
Route::get('/', function () {
    return redirect()->route('admin.login');
})->name('home');

// Google AdMob app-ads.txt Verification Endpoint
Route::get('/app-ads.txt', function () {
    return response("google.com, pub-6725687905795161, DIRECT, f08c47fec0942fa0\n", 200, [
        'Content-Type' => 'text/plain; charset=UTF-8',
        'Cache-Control' => 'public, max-age=3600',
    ]);
})->name('admob.app-ads');

// Public Rich Share Preview Page (WhatsApp / Telegram / Social OpenGraph Movie Poster Card + Play Store Redirect)
Route::get('/share/{mediaType}/{id?}', function (\Illuminate\Http\Request $request, string $mediaType, ?string $id = null) {
    $type = $mediaType === 'tv' ? 'tv' : 'movie';
    $title = trim((string)$request->query('t', $request->query('title', 'MovieCat')));
    $year = preg_replace('/[^0-9]/', '', (string)$request->query('y', $request->query('year', '')));
    $season = $request->query('s', $request->query('season'));
    $episode = $request->query('e', $request->query('episode'));
    $rawPoster = trim((string)$request->query('p', $request->query('poster', '')));

    $posterUrl = 'https://moviecat.djstube.com/images/moviecat-og.png';
    if ($rawPoster !== '') {
        if (str_starts_with($rawPoster, 'https://image.tmdb.org/')) {
            $posterUrl = $rawPoster;
        } elseif (preg_match('/^[a-zA-Z0-9_\-\.\/]+\.(jpg|jpeg|png|webp)$/i', $rawPoster)) {
            $posterUrl = 'https://image.tmdb.org/t/p/w500/' . ltrim($rawPoster, '/');
        }
    }

    $epSuffix = ($type === 'tv' && ($season || $episode))
        ? ' (S' . ((int)$season ?: 1) . ' E' . ((int)$episode ?: 1) . ')'
        : '';
    $yearSuffix = $year !== '' ? " ({$year})" : '';
    $ogTitle = "Watch {$title}{$epSuffix}{$yearSuffix} on MovieCat";
    $ogDescription = "Stream {$title} in 1080p HD & download for offline viewing on MovieCat.";

    $deepParams = array_filter([
        'id' => $id,
        'mediaType' => $type,
        'title' => $title,
        'year' => $year ?: null,
        'season' => $season ?: null,
        'episode' => $episode ?: null,
        'poster' => str_starts_with($posterUrl, 'https://image.tmdb.org/') ? $posterUrl : null,
    ], fn ($v) => $v !== null && $v !== '');
    $deepLink = 'moviecat://details?' . http_build_query($deepParams);
    $playStoreUrl = 'https://play.google.com/store/apps/details?id=com.moviecat.app';

    return view('share.media', compact(
        'title', 'year', 'type', 'epSuffix', 'posterUrl', 'ogTitle', 'ogDescription', 'deepLink', 'playStoreUrl'
    ));
})->whereIn('mediaType', ['movie', 'tv'])->name('share.media');

// White-labeled MovieCat Multi-Server Fallback Player (hides third-party domains on OTA installs)
Route::get('/watch/{mediaType}/{id}', function (\Illuminate\Http\Request $request, string $mediaType, string $id) {
    $type = $mediaType === 'tv' ? 'tv' : 'movie';
    $cleanId = preg_replace('/[^0-9]/', '', $id);
    if ($cleanId === '') {
        abort(404);
    }

    $title = trim((string)$request->query('t', 'MovieCat Stream')) ?: 'MovieCat Stream';
    $season = max(1, (int)$request->query('s', 1));
    $episode = max(1, (int)$request->query('e', 1));
    $epLabel = $type === 'tv' ? " • S{$season} E{$episode}" : '';
    $vidlinkQuery = 'primaryColor=E50914&secondaryColor=1A1C24&iconColor=FFFFFF&autoplay=true&title=false';

    $servers = [
        [
            'label' => 'Server 1',
            'url' => $type === 'tv'
                ? "https://vidlink.pro/tv/{$cleanId}/{$season}/{$episode}?{$vidlinkQuery}&nextbutton=true"
                : "https://vidlink.pro/movie/{$cleanId}?{$vidlinkQuery}",
        ],
        [
            'label' => 'Server 2',
            'url' => $type === 'tv'
                ? "https://embedmaster.link/tv/{$cleanId}/{$season}/{$episode}"
                : "https://embedmaster.link/movie/{$cleanId}",
        ],
        [
            'label' => 'Server 3',
            'url' => $type === 'tv'
                ? "https://vidsrc.me/embed/tv?tmdb={$cleanId}&season={$season}&episode={$episode}"
                : "https://vidsrc.me/embed/movie?tmdb={$cleanId}",
        ],
        [
            'label' => 'Server 4',
            'url' => $type === 'tv'
                ? "https://autoembed.co/tv/tmdb/{$cleanId}-{$season}-{$episode}"
                : "https://autoembed.co/movie/tmdb/{$cleanId}",
        ],
    ];

    return view('watch.embed', compact('title', 'epLabel', 'servers'));
})->whereIn('mediaType', ['movie', 'tv'])->name('watch.embed');

// Public Flutterwave v4 Checkout Routes (Mobile Money & AES-256-GCM Card Processing)
Route::get('/checkout/flutterwave/{reference}', [SubscriptionController::class, 'showFlutterwaveV4Checkout'])
    ->name('flutterwave.checkout.show');
Route::post('/checkout/flutterwave/{reference}/process', [SubscriptionController::class, 'processFlutterwaveV4Checkout'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->name('flutterwave.checkout.process');
Route::get('/checkout/flutterwave/{reference}/callback', [SubscriptionController::class, 'handleFlutterwaveV4Callback'])
    ->name('flutterwave.checkout.callback');

// Admin Portal Routes
Route::prefix('admin')->group(function () {
    // Unauthenticated Admin Auth Routes (with strict brute-force rate limiting)
    Route::get('/login', [AdminAuthController::class, 'showLogin'])->name('admin.login');
    Route::post('/login', [AdminAuthController::class, 'login'])
        ->middleware('throttle:5,1')
        ->name('admin.login.submit');
    Route::post('/logout', [AdminAuthController::class, 'logout'])->name('admin.logout');

    // Protected Admin Endpoints (Requires valid session AND admin role)
    Route::middleware(['auth', 'admin'])->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('admin.dashboard');
        
        // Admin Profile Management
        Route::get('/profile', [DashboardController::class, 'profile'])->name('admin.profile');
        Route::post('/profile', [DashboardController::class, 'updateProfile'])->name('admin.profile.update');
        Route::post('/profile/password', [DashboardController::class, 'updatePassword'])->name('admin.profile.password');

        // Active Devices Fleet
        Route::get('/devices', [DashboardController::class, 'devices'])->name('admin.devices.index');
        Route::get('/traffic', [DashboardController::class, 'traffic'])->name('admin.traffic.index');
        Route::get('/devices/{deviceId}', [DashboardController::class, 'showDevice'])->name('admin.devices.show');
        Route::post('/devices/{deviceId}/rename', [DashboardController::class, 'renameDevice'])->name('admin.devices.rename');

        // AdMob Monetization
        Route::get('/admob', [DashboardController::class, 'admob'])->name('admin.admob.index');
        Route::post('/admob/toggle', [DashboardController::class, 'toggleAdMob'])->name('admin.admob.toggle');
        Route::post('/admob/toggle-moviecat-ads', [DashboardController::class, 'toggleMovieCatAds'])->name('admin.admob.toggle-moviecat-ads');
        Route::post('/admob/moviecat-ads/create', [DashboardController::class, 'createMovieCatAd'])->name('admin.admob.moviecat-ads.create');
        Route::delete('/admob/moviecat-ads/{id}', [DashboardController::class, 'deleteMovieCatAd'])->name('admin.admob.moviecat-ads.delete');
        Route::post('/admob/settings', [DashboardController::class, 'updateAdmobSettings'])->name('admin.admob.settings');

        // Watch Progress & Sync Telemetry
        Route::get('/watch-history', [DashboardController::class, 'watchHistory'])->name('admin.sync.index');

        // Downloads & Offline Telemetry
        Route::get('/downloads', [DashboardController::class, 'downloads'])->name('admin.downloads.index');
        Route::post('/downloads/toggle', [DashboardController::class, 'toggleDownloads'])->name('admin.downloads.toggle');
        Route::post('/wipe-mock-data', [DashboardController::class, 'wipeMockData'])->name('admin.wipe-mock');

        // Security Shield & Intrusion Prevention (WAF + Geo/IP Fencing + Forensic Exports)
        Route::get('/security', [SecurityController::class, 'index'])->name('admin.security.index');
        Route::get('/security/export', [SecurityController::class, 'exportReport'])->name('admin.security.export');
        Route::post('/security/geo-fence', [SecurityController::class, 'updateGeoFence'])->name('admin.security.geo-fence');
        Route::post('/security/geo-fence/trust-my-ip', [SecurityController::class, 'trustCurrentIp'])->name('admin.security.trust-my-ip');
        Route::post('/security/geo-fence/rotate-bypass', [SecurityController::class, 'rotateTravelBypass'])->name('admin.security.rotate-bypass');
        Route::post('/security/block', [SecurityController::class, 'blockIp'])->name('admin.security.block');
        Route::delete('/security/unblock/{id}', [SecurityController::class, 'unblockIp'])->name('admin.security.unblock');
        Route::delete('/security/clear-logs', [SecurityController::class, 'clearLogs'])->name('admin.security.clear-logs');

        // Client App Error Telemetry Logs
        Route::get('/errors', [DashboardController::class, 'errors'])->name('admin.errors.index');
        Route::get('/errors/export', [DashboardController::class, 'exportErrors'])->name('admin.errors.export');
        Route::post('/errors/resolve-all', [DashboardController::class, 'resolveAllErrors'])->name('admin.errors.resolveAll');
        Route::post('/errors/resolve-module/{module}', [DashboardController::class, 'resolveModuleErrors'])->name('admin.errors.resolveModule');
        Route::post('/errors/{id}/resolve', [DashboardController::class, 'resolveError'])->name('admin.errors.resolve');
        Route::delete('/errors/{id}', [DashboardController::class, 'deleteError'])->name('admin.errors.delete');
        Route::post('/errors/clear-resolved', [DashboardController::class, 'clearResolvedErrors'])->name('admin.errors.clear');

        // Dedicated Missing Titles & Unplayable Stream Reports Page
        Route::get('/missing-titles', [DashboardController::class, 'missingTitles'])->name('admin.missing-titles.index');
        Route::get('/missing-titles/export', [DashboardController::class, 'exportMissingTitles'])->name('admin.missing-titles.export');
        Route::post('/missing-titles/notify-found', [DashboardController::class, 'notifyFoundTitleGroup'])->name('admin.missing-titles.notifyFound');
        Route::post('/missing-titles/notify-all', [DashboardController::class, 'notifyAllMissingTitles'])->name('admin.missing-titles.notifyAll');
        Route::post('/missing-titles/resolve-all', [DashboardController::class, 'resolveAllMissingTitles'])->name('admin.missing-titles.resolveAll');
        Route::post('/missing-titles/resolve-group', [DashboardController::class, 'resolveMissingTitleGroup'])->name('admin.missing-titles.resolveGroup');
        Route::delete('/missing-titles/delete-group', [DashboardController::class, 'deleteMissingTitleGroup'])->name('admin.missing-titles.deleteGroup');

        // Revenue & Subscriptions Management
        Route::get('/dramacat', [\App\Http\Controllers\Admin\DramaCatController::class, 'index'])->name('admin.dramacat.index');
        Route::post('/dramacat/settings', [\App\Http\Controllers\Admin\DramaCatController::class, 'updateSettings'])->name('admin.dramacat.settings.update');
        Route::get('/revenue', [\App\Http\Controllers\Admin\RevenueController::class, 'index'])->name('admin.revenue.index');
        Route::get('/searches', [DashboardController::class, 'searches'])->name('admin.searches.index');
        Route::post('/revenue/{id}/activate', [\App\Http\Controllers\Admin\RevenueController::class, 'activate'])->name('admin.revenue.activate');
                Route::post('/revenue/{id}/cancel', [\App\Http\Controllers\Admin\RevenueController::class, 'cancel'])->name('admin.revenue.cancel');

        // Remote App Settings
        Route::get('/settings', [DashboardController::class, 'settings'])->name('admin.settings.index');
        Route::post('/settings', [DashboardController::class, 'updateSettings'])->name('admin.settings.update');

        // App & Backend Changelog Tracking
        Route::get('/changelog', [DashboardController::class, 'changelog'])->name('admin.changelog.index');
    });
});
