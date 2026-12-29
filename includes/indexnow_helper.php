<?php
/**
 * includes/indexnow_helper.php — Instant indexing notification for Bing, DuckDuckGo, Yandex (IndexNow).
 * Silently skips on localhost so local publishing is never slowed down.
 */
if (!function_exists('ping_indexnow')) {
    function ping_indexnow($urls, $site_url = 'https://lkvmbihar.in') {
        $host = parse_url($site_url, PHP_URL_HOST) ?: '';
        if ($host === '' || in_array($host, ['localhost', '127.0.0.1'], true) || strpos($host, '10.') === 0 || strpos($host, '192.168.') === 0) {
            return false; // Do not ping Bing with localhost URLs
        }

        $key = 'lkvm9e4b7c2d1f8a6e3b5c9d0a2f4e6b8c1d';
        $url_list = is_array($urls) ? array_values(array_filter($urls)) : [$urls];
        if (empty($url_list)) {
            return false;
        }

        $payload = json_encode([
            'host'        => $host,
            'key'         => $key,
            'keyLocation' => rtrim($site_url, '/') . '/' . $key . '.txt',
            'urlList'     => $url_list,
        ]);

        if (!function_exists('curl_init')) {
            return false;
        }

        $ch = curl_init('https://api.indexnow.org/indexnow');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json; charset=utf-8'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 3,
            CURLOPT_CONNECTTIMEOUT => 2,
        ]);
        @curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        @curl_close($ch);

        return ($code >= 200 && $code < 300);
    }
}
?>
