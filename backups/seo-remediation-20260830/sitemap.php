<?php
require_once __DIR__ . '/backend/config.php';

const EE_SITEMAP_ROOT = 'https://everythingeasy.in';
const EE_SITEMAP_MAX_URLS = 50000;

header('Content-Type: application/xml; charset=utf-8');

$staticPages = [
    [
        'loc' => EE_SITEMAP_ROOT . '/',
        'lastmod' => '2025-12-22T19:02:28+00:00',
        'changefreq' => 'daily',
        'priority' => '1.0',
    ],
    [
        'loc' => EE_SITEMAP_ROOT . '/about',
        'lastmod' => '2025-12-22T19:02:28+00:00',
        'changefreq' => 'monthly',
        'priority' => '0.8',
    ],
    [
        'loc' => EE_SITEMAP_ROOT . '/services',
        'lastmod' => '2025-12-22T19:02:28+00:00',
        'changefreq' => 'monthly',
        'priority' => '0.8',
    ],
    [
        'loc' => EE_SITEMAP_ROOT . '/portfolio',
        'lastmod' => '2025-12-22T19:02:28+00:00',
        'changefreq' => 'monthly',
        'priority' => '0.8',
    ],
    [
        'loc' => EE_SITEMAP_ROOT . '/blog',
        'lastmod' => '2025-12-22T19:02:28+00:00',
        'changefreq' => 'weekly',
        'priority' => '0.8',
    ],
    [
        'loc' => EE_SITEMAP_ROOT . '/contact',
        'lastmod' => '2025-12-22T19:02:28+00:00',
        'changefreq' => 'monthly',
        'priority' => '0.8',
    ],
    [
        'loc' => EE_SITEMAP_ROOT . '/career',
        'lastmod' => '2025-12-22T19:02:28+00:00',
        'changefreq' => 'monthly',
        'priority' => '0.8',
    ],
    [
        'loc' => EE_SITEMAP_ROOT . '/services-locations',
        'lastmod' => '2025-12-22T19:02:28+00:00',
        'changefreq' => 'monthly',
        'priority' => '0.8',
    ],
    [
        'loc' => EE_SITEMAP_ROOT . '/country',
        'lastmod' => date('c'),
        'changefreq' => 'weekly',
        'priority' => '0.8',
    ],
];

$dynamicSitemaps = [
    'locations' => [
        'table' => 'locations',
        'where' => '',
        'base_url' => EE_SITEMAP_ROOT . '/it-services/',
        'changefreq' => 'weekly',
        'priority' => '0.6',
    ],
    'other-country' => [
        'table' => 'other_country_locations',
        'where' => 'WHERE status = 1',
        'base_url' => EE_SITEMAP_ROOT . '/country/',
        'changefreq' => 'weekly',
        'priority' => '0.6',
    ],
];

$type = isset($_GET['type']) ? trim((string) $_GET['type']) : 'index';
$page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;

if ($type === 'static') {
    eeOutputStaticSitemap($staticPages);
    exit();
}

if ($type !== 'index' && !isset($dynamicSitemaps[$type])) {
    http_response_code(404);
    eeOutputEmptySitemap();
    exit();
}

$conn = getDBConnection();

if ($type === 'index') {
    eeOutputSitemapIndex($conn, $staticPages, $dynamicSitemaps);
    closeDBConnection($conn);
    exit();
}

eeOutputDynamicSitemap($conn, $dynamicSitemaps[$type], $page);
closeDBConnection($conn);

function eeOutputSitemapIndex($conn, array $staticPages, array $dynamicSitemaps)
{
    $generatedAt = date('c');

    eeXmlDeclaration();
    echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

    echo "  <sitemap>\n";
    echo '    <loc>' . eeXmlEscape(EE_SITEMAP_ROOT . '/sitemap-static.xml') . "</loc>\n";
    echo '    <lastmod>' . eeXmlEscape(eeLatestLastmod($staticPages, $generatedAt)) . "</lastmod>\n";
    echo "  </sitemap>\n";

    foreach ($dynamicSitemaps as $sitemapKey => $config) {
        $totalUrls = eeFetchSitemapCount($conn, $config);
        if ($totalUrls <= 0) {
            continue;
        }

        $pageCount = (int) ceil($totalUrls / EE_SITEMAP_MAX_URLS);
        for ($page = 1; $page <= $pageCount; $page++) {
            echo "  <sitemap>\n";
            echo '    <loc>' . eeXmlEscape(EE_SITEMAP_ROOT . '/sitemap-' . $sitemapKey . '-' . $page . '.xml') . "</loc>\n";
            echo '    <lastmod>' . eeXmlEscape($generatedAt) . "</lastmod>\n";
            echo "  </sitemap>\n";
        }
    }

    echo '</sitemapindex>';
}

function eeOutputStaticSitemap(array $staticPages)
{
    eeXmlDeclaration();
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

    foreach ($staticPages as $page) {
        eeOutputUrlEntry(
            $page['loc'],
            $page['lastmod'],
            $page['changefreq'],
            $page['priority']
        );
    }

    echo '</urlset>';
}

function eeOutputDynamicSitemap($conn, array $config, $page)
{
    $totalUrls = eeFetchSitemapCount($conn, $config);
    if ($totalUrls === 0) {
        eeOutputEmptySitemap();
        return;
    }

    $totalPages = (int) ceil($totalUrls / EE_SITEMAP_MAX_URLS);
    if ($page > $totalPages) {
        http_response_code(404);
        eeOutputEmptySitemap();
        return;
    }

    $tableSql = eeQuoteSitemapTable($config['table']);
    $whereSql = trim((string) $config['where']);
    $sql = 'SELECT slug, updated_at FROM ' . $tableSql
        . ($whereSql !== '' ? ' ' . $whereSql : '')
        . ' ORDER BY id ASC LIMIT ? OFFSET ?';

    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        logError('Sitemap prepare error: ' . $conn->error);
        http_response_code(500);
        eeOutputEmptySitemap();
        return;
    }

    $limit = EE_SITEMAP_MAX_URLS;
    $offset = ($page - 1) * EE_SITEMAP_MAX_URLS;
    $stmt->bind_param('ii', $limit, $offset);

    if (!$stmt->execute()) {
        logError('Sitemap execute error: ' . $stmt->error);
        $stmt->close();
        http_response_code(500);
        eeOutputEmptySitemap();
        return;
    }

    $result = $stmt->get_result();

    eeXmlDeclaration();
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

    while ($row = $result->fetch_assoc()) {
        $slug = preg_replace('/-+/', '-', trim((string) $row['slug']));
        if ($slug === '') {
            continue;
        }

        eeOutputUrlEntry(
            $config['base_url'] . rawurlencode($slug),
            eeFormatLastmod(isset($row['updated_at']) ? $row['updated_at'] : null),
            $config['changefreq'],
            $config['priority']
        );
    }

    echo '</urlset>';
    $stmt->close();
}

function eeFetchSitemapCount($conn, array $config)
{
    $tableSql = eeQuoteSitemapTable($config['table']);
    $whereSql = trim((string) $config['where']);
    $sql = 'SELECT COUNT(*) AS total FROM ' . $tableSql . ($whereSql !== '' ? ' ' . $whereSql : '');
    $result = $conn->query($sql);

    if ($result === false) {
        logError('Sitemap count query error: ' . $conn->error);
        return 0;
    }

    $row = $result->fetch_assoc();
    return isset($row['total']) ? (int) $row['total'] : 0;
}

function eeOutputEmptySitemap()
{
    eeXmlDeclaration();
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></urlset>';
}

function eeOutputUrlEntry($loc, $lastmod, $changefreq, $priority)
{
    echo "  <url>\n";
    echo '    <loc>' . eeXmlEscape($loc) . "</loc>\n";
    echo '    <lastmod>' . eeXmlEscape($lastmod) . "</lastmod>\n";
    echo '    <changefreq>' . eeXmlEscape($changefreq) . "</changefreq>\n";
    echo '    <priority>' . eeXmlEscape($priority) . "</priority>\n";
    echo "  </url>\n";
}

function eeQuoteSitemapTable($tableName)
{
    $tableName = trim((string) $tableName);
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tableName)) {
        throw new InvalidArgumentException('Invalid sitemap table name.');
    }

    return '`' . $tableName . '`';
}

function eeFormatLastmod($value)
{
    if (empty($value)) {
        return date('c');
    }

    $timestamp = strtotime((string) $value);
    return $timestamp !== false ? date('c', $timestamp) : date('c');
}

function eeLatestLastmod(array $staticPages, $fallback)
{
    $latest = 0;

    foreach ($staticPages as $page) {
        $timestamp = isset($page['lastmod']) ? strtotime((string) $page['lastmod']) : false;
        if ($timestamp !== false && $timestamp > $latest) {
            $latest = $timestamp;
        }
    }

    return $latest > 0 ? date('c', $latest) : $fallback;
}

function eeXmlDeclaration()
{
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
}

function eeXmlEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
