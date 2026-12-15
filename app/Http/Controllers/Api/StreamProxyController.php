<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StreamProxyController extends Controller
{
    /**
     * Strict allowlist of upstream video CDN suffixes permitted through the TLS bridge.
     * Prevents SSRF / open-proxy abuse while fixing expired TLS certs on upstream CDNs.
     */
    private const ALLOWED_HOST_SUFFIXES = [
        '.y9a8ua48mhss5ye.cyou',
        '.cyou',
        '.hakunaymatata.com',
        '.aoneroom.com',
        '.fzmovies.net',
        '.fzmovies.live',
    ];

    private function isAllowedUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }
        $scheme = strtolower($parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        $host = strtolower($parts['host']);
        // Reject raw IPs and localhost
        if (filter_var($host, FILTER_VALIDATE_IP) !== false || $host === 'localhost') {
            return false;
        }

        foreach (self::ALLOWED_HOST_SUFFIXES as $suffix) {
            if (str_ends_with($host, $suffix) || $host === ltrim($suffix, '.')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Stream-proxies whitelisted upstream video CDN URLs over moviecat.djstube.com's valid HTTPS
     * with full HTTP Range (206 Partial Content) support for ExoPlayer & offline downloads.
     */
    public function proxy(Request $request)
    {
        $targetUrl = trim((string)$request->query('url', ''));
        if ($targetUrl === '' || !$this->isAllowedUrl($targetUrl)) {
            return response()->json(['error' => 'Invalid or unsupported stream host.'], 403);
        }

        $rangeHeader = $request->header('Range');
        $isHead = strtoupper($request->method()) === 'HEAD';
        $isDownload = $request->boolean('download', false);
        $rawFilename = trim((string)$request->query('filename', ''));

        // Probe headers first (or perform HEAD) so we can send exact 200/206 + Content-Range/Length headers
        $probeHeaders = [
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
            'Accept: */*',
        ];
        if (str_contains($targetUrl, 'hakunaymatata.com') || str_contains($targetUrl, 'aoneroom.com')) {
            $probeHeaders[] = 'Referer: https://123moviesfree.club/';
            $probeHeaders[] = 'Origin: https://123moviesfree.club';
        }
        if ($rangeHeader) {
            $probeHeaders[] = 'Range: ' . $rangeHeader;
        }

        $upstreamStatus = 200;
        $upstreamHeaders = [];

        $chProbe = curl_init($targetUrl);
        curl_setopt_array($chProbe, [
            CURLOPT_NOBODY => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 12,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_HTTPHEADER => $probeHeaders,
            CURLOPT_HEADERFUNCTION => function ($ch, $headerLine) use (&$upstreamHeaders) {
                $len = strlen($headerLine);
                $parts = explode(':', $headerLine, 2);
                if (count($parts) === 2) {
                    $name = strtolower(trim($parts[0]));
                    $upstreamHeaders[$name] = trim($parts[1]);
                }
                return $len;
            },
        ]);
        curl_exec($chProbe);
        $probeErr = curl_errno($chProbe);
        $upstreamStatus = (int)curl_getinfo($chProbe, CURLINFO_HTTP_CODE) ?: 200;
        $effectiveUrl = curl_getinfo($chProbe, CURLINFO_EFFECTIVE_URL) ?: $targetUrl;
        curl_close($chProbe);

        if ($probeErr !== 0 || $upstreamStatus >= 400) {
            return response()->json([
                'error' => 'Upstream stream unavailable.',
                'status' => $upstreamStatus,
            ], 502);
        }

        $responseHeaders = [
            'Content-Type' => $upstreamHeaders['content-type'] ?? 'video/mp4',
            'Accept-Ranges' => $upstreamHeaders['accept-ranges'] ?? 'bytes',
            'Cache-Control' => 'private, max-age=3600',
        ];
        if (!empty($upstreamHeaders['content-length'])) {
            $responseHeaders['Content-Length'] = $upstreamHeaders['content-length'];
        }
        if (!empty($upstreamHeaders['content-range'])) {
            $responseHeaders['Content-Range'] = $upstreamHeaders['content-range'];
        }
        if ($isDownload || $rawFilename !== '') {
            $safeName = preg_replace('/["\\\\\r\n]/', '', $rawFilename ?: 'MovieCat-Download.mp4');
            $safeName = preg_replace('/moviebox/i', 'MovieCat', $safeName);
            if (!preg_match('/\.(mp4|mkv)$/i', $safeName)) {
                $safeName .= '.mp4';
            }
            $responseHeaders['Content-Disposition'] = 'attachment; filename="' . $safeName . '"; filename*=UTF-8\'\'' . rawurlencode($safeName);
        } elseif (!empty($upstreamHeaders['content-disposition'])) {
            $responseHeaders['Content-Disposition'] = $upstreamHeaders['content-disposition'];
        }

        if ($isHead) {
            return response('', $upstreamStatus, $responseHeaders);
        }

        return new StreamedResponse(function () use ($effectiveUrl, $probeHeaders) {
            if (function_exists('set_time_limit')) {
                @set_time_limit(0);
            }
            while (ob_get_level() > 0) {
                @ob_end_clean();
            }

            $ch = curl_init($effectiveUrl);
            curl_setopt_array($ch, [
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_TIMEOUT => 0,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => 0,
                CURLOPT_HTTPHEADER => $probeHeaders,
                CURLOPT_BUFFERSIZE => 131072,
                CURLOPT_WRITEFUNCTION => function ($ch, $chunk) {
                    if (connection_aborted()) {
                        return 0;
                    }
                    echo $chunk;
                    if (function_exists('flush')) {
                        @flush();
                    }
                    return strlen($chunk);
                },
            ]);
            curl_exec($ch);
            curl_close($ch);
        }, $upstreamStatus, $responseHeaders);
    }
}
