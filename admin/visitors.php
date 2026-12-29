<?php
// admin/visitors.php — Accurate Unique Human & Bot Visitor Analytics
require_once 'includes/auth_check.php';
require_once '../connection.php';
require_once 'includes/header.php';

// View mode filter: humans (default), bots, all
$view = $_GET['view'] ?? 'humans';
if (!in_array($view, ['humans', 'bots', 'all'], true)) {
    $view = 'humans';
}

// Localhost exclusion (excluded from 'humans' so dev testing doesn't inflate real traffic)
$excludeLocal = "ip_address NOT IN ('127.0.0.1', '::1', 'localhost')";

if ($view === 'humans') {
    $whereSql = "is_bot = 0 AND $excludeLocal";
    $viewLabel = "Real Human Visitors";
} elseif ($view === 'bots') {
    $whereSql = "is_bot = 1";
    $viewLabel = "Bots & Crawlers";
} else {
    $whereSql = "1=1";
    $viewLabel = "All Traffic (Humans + Bots + Local)";
}

// Unique visitor identifier: first-party cookie visitor_id when present, IP fallback for legacy rows
$uniqExpr = "COALESCE(NULLIF(visitor_id, ''), ip_address)";

// Helper for safe single-value query
function v_scalar($con, $sql) {
    $res = mysqli_query($con, $sql);
    if ($res && $row = mysqli_fetch_row($res)) {
        return (int)($row[0] ?? 0);
    }
    return 0;
}

// Helper to normalize legacy URL variants in display aggregation
function v_norm_url($raw) {
    $parts = parse_url((string)$raw);
    $path = $parts['path'] ?? '/';
    $path = preg_replace('#^/lkvm(?=/|$)#i', '', $path);
    if ($path === '' || $path === false) $path = '/';
    $path = preg_replace('#/+#', '/', $path);
    if ($path !== '/') $path = rtrim($path, '/');
    if (preg_match('#\.php$#i', $path)) $path = preg_replace('#\.php$#i', '', $path);
    if (strtolower($path) === '/index' || $path === '') $path = '/';
    if (!empty($parts['query'])) {
        parse_str($parts['query'], $qs);
        $allowed = ['slug', 'category', 'tag', 'q', 'id', 'p'];
        $f = [];
        foreach ($allowed as $k) {
            if (isset($qs[$k]) && is_scalar($qs[$k]) && trim((string)$qs[$k]) !== '') {
                $f[$k] = trim((string)$qs[$k]);
            }
        }
        if (!empty($f)) {
            $path .= '?' . http_build_query($f);
        }
    }
    return $path;
}

// Simple browser/device label helper
function v_agent_label($ua, $is_bot) {
    $ua = (string)$ua;
    if ($is_bot) {
        if (stripos($ua, 'bingbot') !== false) return 'Bingbot';
        if (stripos($ua, 'googlebot') !== false) return 'Googlebot';
        if (stripos($ua, 'bytespider') !== false) return 'Bytespider';
        if (stripos($ua, 'applebot') !== false) return 'Applebot';
        if (stripos($ua, 'gptbot') !== false || stripos($ua, 'oai-searchbot') !== false) return 'OpenAI Bot';
        if (stripos($ua, 'claudebot') !== false) return 'ClaudeBot';
        if (stripos($ua, 'meta-external') !== false || stripos($ua, 'meta-webindexer') !== false) return 'Meta AI';
        if (stripos($ua, 'facebookexternalhit') !== false) return 'Facebook Bot';
        if (stripos($ua, 'semrush') !== false) return 'SemrushBot';
        if (stripos($ua, 'ahrefs') !== false) return 'AhrefsBot';
        if (trim($ua) === '') return 'Empty UA';
        return 'Bot / Crawler';
    }
    $device = (stripos($ua, 'Mobile') !== false || stripos($ua, 'Android') !== false || stripos($ua, 'iPhone') !== false) ? 'Mobile' : 'Desktop';
    $browser = 'Browser';
    if (stripos($ua, 'Edg/') !== false) $browser = 'Edge';
    elseif (stripos($ua, 'OPR/') !== false || stripos($ua, 'Opera') !== false) $browser = 'Opera';
    elseif (stripos($ua, 'Chrome/') !== false) $browser = 'Chrome';
    elseif (stripos($ua, 'Firefox/') !== false) $browser = 'Firefox';
    elseif (stripos($ua, 'Safari/') !== false) $browser = 'Safari';
    return $device . ' · ' . $browser;
}

// --- Core Analytics Calculations (Filtered View) ---
$activeNow         = v_scalar($con, "SELECT COUNT(DISTINCT $uniqExpr) FROM visitor_logs WHERE $whereSql AND last_activity > NOW() - INTERVAL 5 MINUTE");
$todayVisitors     = v_scalar($con, "SELECT COUNT(DISTINCT $uniqExpr) FROM visitor_logs WHERE $whereSql AND visit_date = CURDATE()");
$yesterdayVisitors = v_scalar($con, "SELECT COUNT(DISTINCT $uniqExpr) FROM visitor_logs WHERE $whereSql AND visit_date = SUBDATE(CURDATE(), 1)");
$monthVisitors     = v_scalar($con, "SELECT COUNT(DISTINCT $uniqExpr) FROM visitor_logs WHERE $whereSql AND MONTH(visit_date) = MONTH(CURDATE()) AND YEAR(visit_date) = YEAR(CURDATE())");
$totalVisitors     = v_scalar($con, "SELECT COUNT(DISTINCT $uniqExpr) FROM visitor_logs WHERE $whereSql");
$totalHits         = v_scalar($con, "SELECT COALESCE(SUM(hits), 0) FROM visitor_logs WHERE $whereSql");

// --- Filtered-Out Bot & Localhost Stats (Transparency) ---
$botUniqueCount = v_scalar($con, "SELECT COUNT(DISTINCT $uniqExpr) FROM visitor_logs WHERE is_bot = 1");
$botHitsCount   = v_scalar($con, "SELECT COALESCE(SUM(hits), 0) FROM visitor_logs WHERE is_bot = 1");
$localHitsCount = v_scalar($con, "SELECT COALESCE(SUM(hits), 0) FROM visitor_logs WHERE ip_address IN ('127.0.0.1', '::1', 'localhost')");
?>

<div class="row mb-4 align-items-center">
    <div class="col-md-7">
        <h2 class="h3 mb-1 fw-bold text-dark"><i class="fas fa-chart-line text-primary me-2"></i>Visitor Analytics</h2>
        <p class="text-muted small mb-0">
            Showing: <strong><?php echo htmlspecialchars($viewLabel); ?></strong>
            &bull; First-party cookie tracking active (solves CGNAT &amp; IP switch issues)
        </p>
    </div>
    <div class="col-md-5 text-md-end mt-3 mt-md-0">
        <div class="btn-group shadow-sm" role="group" aria-label="Traffic Filter">
            <a href="visitors?view=humans" class="btn btn-sm <?php echo $view === 'humans' ? 'btn-primary fw-bold' : 'btn-outline-primary'; ?>">
                <i class="fas fa-user-check me-1"></i> Humans Only
            </a>
            <a href="visitors?view=bots" class="btn btn-sm <?php echo $view === 'bots' ? 'btn-dark fw-bold' : 'btn-outline-dark'; ?>">
                <i class="fas fa-robot me-1"></i> Bots (<?php echo number_format($botUniqueCount); ?>)
            </a>
            <a href="visitors?view=all" class="btn btn-sm <?php echo $view === 'all' ? 'btn-secondary fw-bold' : 'btn-outline-secondary'; ?>">
                All Traffic
            </a>
        </div>
    </div>
</div>

<!-- Stats Cards -->
<div class="row">
    <!-- Active Now -->
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card card-stat h-100 py-2" style="border-left: 4px solid #e74a3b !important;">
            <div class="card-body">
                <div class="text-box">
                    <h5 class="text-danger">Live Active (5m)</h5>
                    <h3><?php echo number_format($activeNow); ?></h3>
                </div>
                <div class="icon-box danger" style="background: rgba(231, 74, 59, 0.1); color: #e74a3b;">
                    <i class="fas fa-signal"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Today -->
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card card-stat h-100 py-2" style="border-left: 4px solid #4e73df !important;">
            <div class="card-body">
                <div class="text-box">
                    <h5 class="text-primary">Today Unique</h5>
                    <h3><?php echo number_format($todayVisitors); ?></h3>
                </div>
                <div class="icon-box primary">
                    <i class="fas fa-calendar-day"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Yesterday -->
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card card-stat h-100 py-2" style="border-left: 4px solid #36b9cc !important;">
            <div class="card-body">
                <div class="text-box">
                    <h5 class="text-info">Yesterday Unique</h5>
                    <h3><?php echo number_format($yesterdayVisitors); ?></h3>
                </div>
                <div class="icon-box info">
                    <i class="fas fa-history"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Total Page Views -->
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card card-stat h-100 py-2" style="border-left: 4px solid #f6c23e !important;">
            <div class="card-body">
                <div class="text-box">
                    <h5 class="text-warning">Total Page Views</h5>
                    <h3><?php echo number_format($totalHits); ?></h3>
                </div>
                <div class="icon-box warning" style="background: rgba(246, 194, 62, 0.1); color: #f6c23e;">
                    <i class="fas fa-eye"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- This Month -->
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card card-stat h-100 py-2" style="border-left: 4px solid #1cc88a !important;">
            <div class="card-body">
                <div class="text-box">
                    <h5 class="text-success">This Month Unique</h5>
                    <h3><?php echo number_format($monthVisitors); ?></h3>
                </div>
                <div class="icon-box success">
                    <i class="fas fa-calendar-alt"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Lifetime Unique -->
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card card-stat h-100 py-2" style="border-left: 4px solid #002147 !important;">
            <div class="card-body">
                <div class="text-box">
                    <h5 style="color:#002147;">Lifetime Unique</h5>
                    <h3><?php echo number_format($totalVisitors); ?></h3>
                </div>
                <div class="icon-box" style="background: rgba(0, 33, 71, 0.1); color: #002147;">
                    <i class="fas fa-users"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Bots Filtered -->
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card card-stat h-100 py-2" style="border-left: 4px solid #6c757d !important;">
            <div class="card-body">
                <div class="text-box">
                    <h5 class="text-secondary">Bots Filtered Out</h5>
                    <h3><?php echo number_format($botHitsCount); ?></h3>
                </div>
                <div class="icon-box" style="background: rgba(108, 117, 125, 0.12); color: #6c757d;">
                    <i class="fas fa-robot"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Localhost Hits Excluded -->
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card card-stat h-100 py-2" style="border-left: 4px solid #6f42c1 !important;">
            <div class="card-body">
                <div class="text-box">
                    <h5 style="color:#6f42c1;">Local/Dev Ignored</h5>
                    <h3><?php echo number_format($localHitsCount); ?></h3>
                </div>
                <div class="icon-box" style="background: rgba(111, 66, 193, 0.1); color: #6f42c1;">
                    <i class="fas fa-laptop-code"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- Recent Visitors Table -->
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="m-0 fw-bold text-primary">Recent Unique Visitors (<?php echo htmlspecialchars($viewLabel); ?>)</h6>
                <span class="badge bg-light text-dark">Latest 20 Unique</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Visitor / IP</th>
                                <th>Device / Agent</th>
                                <th>Last Page</th>
                                <th class="text-center">Views</th>
                                <th class="pe-3">Last Activity</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            // Deduplicated strictly by MAX(id) per unique visitor key (no same-second duplicates!)
                            $logQuery = "
                                SELECT t1.*, agg.total_views
                                FROM visitor_logs t1
                                INNER JOIN (
                                    SELECT $uniqExpr AS vkey, MAX(id) AS max_id, SUM(hits) AS total_views
                                    FROM visitor_logs
                                    WHERE $whereSql
                                    GROUP BY vkey
                                ) agg ON t1.id = agg.max_id
                                ORDER BY t1.last_activity DESC
                                LIMIT 20
                            ";
                            $logResult = mysqli_query($con, $logQuery);

                            if ($logResult && mysqli_num_rows($logResult) > 0) {
                                while ($row = mysqli_fetch_assoc($logResult)) {
                                    $timeDiff = time() - strtotime($row['last_activity']);
                                    $isOnline = ($timeDiff < 300)
                                        ? '<span class="badge bg-success ms-1">Online</span>'
                                        : '<span class="badge bg-secondary ms-1">Offline</span>';
                                    $hasCookie = !empty($row['visitor_id']) && strpos($row['visitor_id'], 'bot_') !== 0;
                                    $cookieBadge = $hasCookie
                                        ? '<i class="fas fa-fingerprint text-success ms-1" title="Cookie-verified unique visitor"></i>'
                                        : '';
                                    $ipSafe = htmlspecialchars($row['ip_address'] ?? '', ENT_QUOTES, 'UTF-8');
                                    $pageNorm = v_norm_url($row['page_url'] ?? '/');
                                    $pageSafe = htmlspecialchars($pageNorm, ENT_QUOTES, 'UTF-8');
                                    $agentLabel = htmlspecialchars(v_agent_label($row['user_agent'] ?? '', (int)$row['is_bot']), ENT_QUOTES, 'UTF-8');
                                    $agentBadgeClass = ((int)$row['is_bot'] === 1) ? 'bg-dark text-white' : 'bg-light text-dark border';
                                    $views = (int)($row['total_views'] ?? $row['hits'] ?? 1);
                                    $lastTime = date('d M, H:i:s', strtotime($row['last_activity']));

                                    echo "<tr>
                                            <td class='ps-3 text-nowrap'><code>{$ipSafe}</code>{$cookieBadge}{$isOnline}</td>
                                            <td><span class='badge {$agentBadgeClass}'>{$agentLabel}</span></td>
                                            <td style='max-width: 220px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;' title='{$pageSafe}'>{$pageSafe}</td>
                                            <td class='text-center'><span class='badge bg-primary bg-opacity-10 text-primary rounded-pill'>{$views}</span></td>
                                            <td class='pe-3 small text-muted text-nowrap'>{$lastTime}</td>
                                          </tr>";
                                }
                            } else {
                                echo "<tr><td colspan='5' class='text-center py-4 text-muted'>No visitor logs found for this filter.</td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Sidebar: Top Normalized Pages + Bot Breakdown -->
    <div class="col-lg-4">
        <!-- Top Visited Pages (Normalized & XSS-Safe) -->
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-header bg-white py-3">
                <h6 class="m-0 fw-bold text-primary"><i class="fas fa-fire text-warning me-2"></i>Top Visited Pages</h6>
            </div>
            <div class="card-body">
                <div class="list-group list-group-flush">
                    <?php
                    $topRaw = mysqli_query($con, "SELECT page_url, SUM(hits) AS total_hits FROM visitor_logs WHERE $whereSql GROUP BY page_url");
                    $mergedPages = [];
                    if ($topRaw) {
                        while ($pr = mysqli_fetch_assoc($topRaw)) {
                            $np = v_norm_url($pr['page_url']);
                            $mergedPages[$np] = ($mergedPages[$np] ?? 0) + (int)$pr['total_hits'];
                        }
                    }
                    arsort($mergedPages);
                    $topTen = array_slice($mergedPages, 0, 10, true);
                    if (!empty($topTen)) {
                        foreach ($topTen as $pUrl => $pHits) {
                            $safeUrl = htmlspecialchars($pUrl, ENT_QUOTES, 'UTF-8');
                            echo "<div class='list-group-item d-flex justify-content-between align-items-center px-0'>
                                    <span class='text-truncate' style='max-width: 78%;' title='{$safeUrl}'>{$safeUrl}</span>
                                    <span class='badge bg-primary rounded-pill'>" . number_format($pHits) . "</span>
                                  </div>";
                        }
                    } else {
                        echo "<div class='text-muted small py-2'>No page data available yet.</div>";
                    }
                    ?>
                </div>
            </div>
        </div>

        <!-- Bot Breakdown Card -->
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="m-0 fw-bold text-dark"><i class="fas fa-robot text-secondary me-2"></i>Filtered Bot Breakdown</h6>
                <span class="badge bg-secondary rounded-pill"><?php echo number_format($botHitsCount); ?></span>
            </div>
            <div class="card-body">
                <div class="list-group list-group-flush">
                    <?php
                    $botSql = "
                        SELECT
                          CASE
                            WHEN user_agent LIKE '%bingbot%' THEN 'Bingbot'
                            WHEN user_agent LIKE '%Bytespider%' THEN 'Bytespider (ByteDance)'
                            WHEN user_agent LIKE '%Googlebot%' THEN 'Googlebot'
                            WHEN user_agent LIKE '%Applebot%' THEN 'Applebot'
                            WHEN user_agent LIKE '%facebookexternalhit%' THEN 'Facebook Crawler'
                            WHEN user_agent LIKE '%SemrushBot%' THEN 'SemrushBot'
                            WHEN user_agent LIKE '%AhrefsBot%' THEN 'AhrefsBot'
                            WHEN user_agent LIKE '%GPTBot%' OR user_agent LIKE '%OAI-SearchBot%' THEN 'OpenAI Bot'
                            WHEN user_agent LIKE '%ClaudeBot%' THEN 'ClaudeBot'
                            WHEN user_agent LIKE '%Meta-External%' OR user_agent LIKE '%meta-webindexer%' THEN 'Meta AI Bot'
                            WHEN user_agent LIKE '%PetalBot%' THEN 'PetalBot'
                            WHEN user_agent LIKE '%python%' OR user_agent LIKE '%curl%' OR user_agent LIKE '%Go-http%' THEN 'Scripts (curl/python/go)'
                            WHEN user_agent IS NULL OR TRIM(user_agent) = '' THEN 'Empty User-Agent'
                            ELSE 'Other Crawlers'
                          END AS bot_name,
                          SUM(hits) AS total_hits
                        FROM visitor_logs
                        WHERE is_bot = 1
                        GROUP BY bot_name
                        ORDER BY total_hits DESC
                        LIMIT 8
                    ";
                    $botRes = mysqli_query($con, $botSql);
                    if ($botRes && mysqli_num_rows($botRes) > 0) {
                        while ($br = mysqli_fetch_assoc($botRes)) {
                            $bn = htmlspecialchars($br['bot_name'], ENT_QUOTES, 'UTF-8');
                            echo "<div class='list-group-item d-flex justify-content-between align-items-center px-0 py-2'>
                                    <span class='small text-dark'>{$bn}</span>
                                    <span class='badge bg-light text-dark border rounded-pill'>" . number_format((int)$br['total_hits']) . "</span>
                                  </div>";
                        }
                    } else {
                        echo "<div class='text-muted small'>No bots recorded.</div>";
                    }
                    ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
