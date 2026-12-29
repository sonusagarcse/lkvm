<?php
/**
 * visitor_tracker.php — Tracks real unique human visitors, page views, and separates bot traffic.
 */
require_once __DIR__ . '/../connection.php';

if (!function_exists('visitor_get_client_ip')) {
    function visitor_get_client_ip() {
        if (function_exists('firewall_get_client_ip')) {
            return firewall_get_client_ip();
        }
        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $cf_ip = trim($_SERVER['HTTP_CF_CONNECTING_IP']);
            if (filter_var($cf_ip, FILTER_VALIDATE_IP)) {
                return $cf_ip;
            }
        }
        $remote = trim($_SERVER['REMOTE_ADDR'] ?? '');
        return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '0.0.0.0';
    }
}

if (!function_exists('visitor_is_bot')) {
    function visitor_is_bot($user_agent) {
        $ua = trim((string)$user_agent);
        if ($ua === '' || strlen($ua) < 12) {
            return 1;
        }
        $pattern = '/bot|crawl|spider|slurp|mediapartners|adsbot|facebookexternalhit|whatsapp|telegram|twitterbot|linkedinbot|preview|curl|wget|python|java|go-http|axios|node|php|uptime|pingdom|monitor|headless|phantom|selenium|playwright|puppeteer|lighthouse|gtmetrix|bing|applebot|semrush|ahrefs|mj12|dotbot|yandex|baidu|duckduck|bytespider|petalbot|gptbot|claudebot|anthropic|chatgpt|ccbot|screaming|scanner|nikto|sqlmap|nmap|censys|shodan|zgrab|expanse|netcraft|checker|validator|fetch|scrape|archiver|ia_archiver|sogou|exabot|seznambot|rogerbot|dataforseo|barkrowler|amazonbot|oai-searchbot|meta-externalagent|meta-webindexer/i';
        return preg_match($pattern, $ua) ? 1 : 0;
    }
}

if (!function_exists('visitor_normalize_url')) {
    function visitor_normalize_url($raw_uri) {
        $raw_uri = (string)$raw_uri;
        $parts = parse_url($raw_uri);
        $path = $parts['path'] ?? '/';

        // Strip local subfolder prefix like /lkvm if present
        $path = preg_replace('#^/lkvm(?=/|$)#i', '', $path);
        if ($path === '' || $path === false) {
            $path = '/';
        }

        // Collapse duplicate slashes
        $path = preg_replace('#/+#', '/', $path);

        // Normalize trailing slash (except root)
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        // Strip .php extension for canonical route consistency
        if (preg_match('#\.php$#i', $path)) {
            $path = preg_replace('#\.php$#i', '', $path);
        }

        // Collapse /index to /
        if (strtolower($path) === '/index' || $path === '') {
            $path = '/';
        }

        // Keep only meaningful query parameters to avoid cache-busting / spam splitting
        $clean_query = '';
        if (!empty($parts['query'])) {
            parse_str($parts['query'], $qs);
            $allowed_keys = ['slug', 'category', 'tag', 'q', 'id', 'p'];
            $filtered = [];
            foreach ($allowed_keys as $k) {
                if (isset($qs[$k]) && is_scalar($qs[$k]) && trim((string)$qs[$k]) !== '') {
                    $filtered[$k] = trim((string)$qs[$k]);
                }
            }
            if (!empty($filtered)) {
                $clean_query = '?' . http_build_query($filtered);
            }
        }

        $normalized = $path . $clean_query;
        return substr($normalized, 0, 500);
    }
}

if (!function_exists('visitor_is_skippable_request')) {
    function visitor_is_skippable_request($uri, $ip) {
        // Skip CLI / non-GET requests
        if (PHP_SAPI === 'cli' || (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET')) {
            return true;
        }
        // Skip explicit 404 or opted-out pages
        if (!empty($GLOBALS['skip_visitor_tracking']) || http_response_code() === 404) {
            return true;
        }
        // Skip localhost / dev traffic
        if (in_array($ip, ['127.0.0.1', '::1', 'localhost'], true)) {
            return true;
        }
        // Skip admin panel, coordinator, static assets, and common scanner probes
        $skip_pattern = '#^/(?:lkvm/)?(?:admin|coordinator|code|includes|security|cache)(?:/|$)|(?:wp-login|wp-admin|wp-content|xmlrpc|\.env|\.git|favicon\.ico|robots\.txt|sitemap\.xml|ads\.txt|manifest\.json)|\.(?:css|js|map|png|jpe?g|webp|gif|svg|ico|woff2?|ttf|eot|pdf|zip)$#i';
        if (preg_match($skip_pattern, $uri)) {
            return true;
        }
        return false;
    }
}

if (!function_exists('track_visitor')) {
    function track_visitor($con) {
        static $already_tracked = false;
        if ($already_tracked || !$con) {
            return;
        }
        $already_tracked = true;

        try {
            $ip = visitor_get_client_ip();
            $raw_uri = $_SERVER['REQUEST_URI'] ?? '/';

            if (visitor_is_skippable_request($raw_uri, $ip)) {
                return;
            }

            $agent = substr(trim((string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 500);
            $is_bot = visitor_is_bot($agent);
            $page = visitor_normalize_url($raw_uri);
            $date = date('Y-m-d');
            $time = date('H:i:s');

            // First-party visitor ID cookie for real unique human counting (handles CGNAT & IP changes)
            $visitor_id = '';
            $need_js_cookie = false;
            if (!$is_bot) {
                $cookie_vid = $_COOKIE['lkvm_vid'] ?? '';
                if (is_string($cookie_vid) && preg_match('/^[a-f0-9]{32}$/', $cookie_vid)) {
                    $visitor_id = $cookie_vid;
                } elseif (!headers_sent()) {
                    $visitor_id = bin2hex(random_bytes(16));
                    $_COOKIE['lkvm_vid'] = $visitor_id;
                    $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on')
                        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
                    setcookie('lkvm_vid', $visitor_id, [
                        'expires'  => time() + 31536000, // 1 year
                        'path'     => '/',
                        'secure'   => $is_https,
                        'httponly' => true,
                        'samesite' => 'Lax'
                    ]);
                } else {
                    // Headers already sent (e.g., page without output buffering): deterministic fallback + JS cookie
                    $visitor_id = substr(hash('sha256', $ip . '|' . $agent), 0, 32);
                    $need_js_cookie = true;
                }
            } else {
                // Bots rarely persist cookies; group by IP + UA hash
                $visitor_id = 'bot_' . substr(hash('sha256', $ip . '|' . $agent), 0, 28);
            }

            // Check if this unique visitor visited this normalized page today
            $stmt = $con->prepare("SELECT id FROM visitor_logs WHERE visitor_id = ? AND page_url = ? AND visit_date = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("sss", $visitor_id, $page, $date);
                $stmt->execute();
                $result = $stmt->get_result();

                if ($result && $result->num_rows > 0) {
                    $row = $result->fetch_assoc();
                    $id = (int)$row['id'];
                    $stmt->close();

                    $upd = $con->prepare("UPDATE visitor_logs SET hits = hits + 1, ip_address = ?, last_activity = CURRENT_TIMESTAMP WHERE id = ?");
                    if ($upd) {
                        $upd->bind_param("si", $ip, $id);
                        $upd->execute();
                        $upd->close();
                    }
                } else {
                    $stmt->close();
                    $ins = $con->prepare("INSERT INTO visitor_logs (ip_address, visitor_id, page_url, user_agent, is_bot, hits, visit_date, visit_time) VALUES (?, ?, ?, ?, ?, 1, ?, ?)");
                    if ($ins) {
                        $ins->bind_param("ssssiss", $ip, $visitor_id, $page, $agent, $is_bot, $date, $time);
                        $ins->execute();
                        $ins->close();
                    }
                }
            }

            // Persist cookie on first load when headers were already sent
            if ($need_js_cookie && !$is_bot && preg_match('/^[a-f0-9]{32}$/', $visitor_id)) {
                $secure_flag = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? ';Secure' : '';
                echo "<script>if(document.cookie.indexOf('lkvm_vid=')===-1){document.cookie='lkvm_vid={$visitor_id};path=/;max-age=31536000;SameSite=Lax{$secure_flag}';}</script>";
            }
        } catch (\Throwable $e) {
            // Never disrupt user-facing pages due to analytics errors
        }
    }
}

if (isset($con)) {
    track_visitor($con);
}
?>
