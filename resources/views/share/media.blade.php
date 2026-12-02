<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $ogTitle }}</title>
    <meta name="description" content="{{ $ogDescription }}">

    <!-- OpenGraph / WhatsApp / Facebook Rich Poster Preview -->
    <meta property="og:site_name" content="MovieCat">
    <meta property="og:type" content="{{ $type === 'tv' ? 'video.tv_show' : 'video.movie' }}">
    <meta property="og:title" content="{{ $ogTitle }}">
    <meta property="og:description" content="{{ $ogDescription }}">
    <meta property="og:image" content="{{ $posterUrl }}">
    <meta property="og:image:secure_url" content="{{ $posterUrl }}">
    <meta property="og:image:type" content="image/jpeg">
    <meta property="og:image:width" content="500">
    <meta property="og:image:height" content="750">
    <meta property="og:url" content="{{ url()->full() }}">

    <!-- Twitter / X Large Poster Card -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $ogTitle }}">
    <meta name="twitter:description" content="{{ $ogDescription }}">
    <meta name="twitter:image" content="{{ $posterUrl }}">

    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background: #0B080E;
            color: #FFFFFF;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .card {
            width: 100%;
            max-width: 380px;
            background: #151119;
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 24px;
            overflow: hidden;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.65);
            text-align: center;
        }
        .poster-wrap {
            width: 100%;
            aspect-ratio: 2 / 3;
            max-height: 360px;
            background: #09060C;
            overflow: hidden;
            position: relative;
        }
        .poster-wrap img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        .body {
            padding: 22px 20px 24px;
        }
        .badge {
            display: inline-block;
            background: #E50914;
            color: #FFFFFF;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 0.8px;
            padding: 4px 10px;
            border-radius: 6px;
            text-transform: uppercase;
            margin-bottom: 10px;
        }
        h1 {
            font-size: 22px;
            font-weight: 900;
            line-height: 1.25;
            margin-bottom: 8px;
        }
        p {
            color: #A09CA8;
            font-size: 13px;
            line-height: 1.5;
            margin-bottom: 18px;
        }
        .btn-primary {
            display: block;
            width: 100%;
            padding: 14px 18px;
            border-radius: 12px;
            background: #E50914;
            color: #FFFFFF;
            font-size: 14px;
            font-weight: 800;
            text-decoration: none;
            margin-bottom: 10px;
        }
        .btn-secondary {
            display: block;
            width: 100%;
            padding: 13px 18px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.14);
            color: #FFFFFF;
            font-size: 13.5px;
            font-weight: 700;
            text-decoration: none;
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="poster-wrap">
            <img src="{{ $posterUrl }}" alt="{{ $title }}">
        </div>
        <div class="body">
            <div class="badge">{{ $type === 'tv' ? 'TV Series' : 'Movie' }}@if($year) &bull; {{ $year }}@endif</div>
            <h1>{{ $title }}{{ $epSuffix }}</h1>
            <p>Stream in 1080p HD &amp; download for offline viewing on MovieCat.</p>
            <a href="{{ $deepLink }}" class="btn-primary">▶ Open in MovieCat App</a>
            <a href="{{ $playStoreUrl }}" class="btn-secondary">📲 Get MovieCat on Google Play</a>
        </div>
    </div>
    <script>
        (function () {
            var ua = navigator.userAgent || '';
            var isBot = /WhatsApp|facebookexternalhit|TelegramBot|Twitterbot|Discordbot|Slackbot/i.test(ua);
            if (!isBot) {
                var hidden = false;
                document.addEventListener('visibilitychange', function () {
                    if (document.hidden) hidden = true;
                });
                window.location.href = @json($deepLink);
                setTimeout(function () {
                    if (!hidden) {
                        window.location.replace(@json($playStoreUrl));
                    }
                }, 700);
            }
        })();
    </script>
</body>
</html>
