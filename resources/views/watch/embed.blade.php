<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>{{ $title }} — MovieCat Player</title>
    <meta name="robots" content="noindex, nofollow">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html, body {
            width: 100%;
            height: 100%;
            background: #06070B;
            color: #FFFFFF;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }
        .topbar {
            background: #0B0D14;
            border-bottom: 1px solid rgba(255,255,255,0.08);
            padding: 10px 14px;
            display: flex;
            flex-direction: column;
            gap: 8px;
            flex-shrink: 0;
        }
        .title-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .brand-wrap {
            display: flex;
            align-items: center;
            gap: 8px;
            min-width: 0;
        }
        .badge {
            background: #E50914;
            color: #FFF;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 0.6px;
            padding: 3px 7px;
            border-radius: 6px;
            flex-shrink: 0;
        }
        .title {
            font-size: 14px;
            font-weight: 800;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .servers {
            display: flex;
            gap: 8px;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: none;
        }
        .servers::-webkit-scrollbar { display: none; }
        .srv-btn {
            background: rgba(255,255,255,0.08);
            color: #CBD5E1;
            border: 1px solid rgba(255,255,255,0.12);
            border-radius: 999px;
            padding: 6px 14px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            white-space: nowrap;
            transition: all 0.15s ease;
        }
        .srv-btn.active {
            background: #E50914;
            color: #FFFFFF;
            border-color: #E50914;
        }
        .stage {
            flex: 1;
            position: relative;
            background: #000000;
            width: 100%;
            height: 100%;
        }
        iframe {
            width: 100%;
            height: 100%;
            border: 0;
            display: block;
            background: #000000;
        }
        @media (orientation: landscape) and (max-height: 520px) {
            .topbar { padding: 6px 12px; flex-direction: row; align-items: center; justify-content: space-between; }
            .title { font-size: 13px; max-width: 40vw; }
            .srv-btn { padding: 4px 10px; font-size: 11px; }
        }
    </style>
</head>
<body>
    <div class="topbar">
        <div class="title-row">
            <div class="brand-wrap">
                <span class="badge">MOVIECAT</span>
                <span class="title">{{ $title }}{{ $epLabel }}</span>
            </div>
        </div>
        <div class="servers" id="server-bar">
            @foreach($servers as $idx => $srv)
                <button
                    type="button"
                    class="srv-btn {{ $idx === 0 ? 'active' : '' }}"
                    data-url="{{ $srv['url'] }}"
                    onclick="switchServer(this)"
                >
                    {{ $srv['label'] }}
                </button>
            @endforeach
        </div>
    </div>

    <div class="stage">
        <iframe
            id="player-frame"
            src="{{ $servers[0]['url'] ?? '' }}"
            allow="autoplay; fullscreen; encrypted-media; picture-in-picture"
            allowfullscreen
            referrerpolicy="origin"
        ></iframe>
    </div>

    <script>
        function switchServer(btn) {
            var url = btn.getAttribute('data-url');
            if (!url) return;
            document.querySelectorAll('.srv-btn').forEach(function(b) { b.classList.remove('active'); });
            btn.classList.add('active');
            var frame = document.getElementById('player-frame');
            if (frame) frame.src = url;
        }
    </script>
</body>
</html>
