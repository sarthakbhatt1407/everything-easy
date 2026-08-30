<?php
require_once __DIR__ . '/backend/config.php';
require_once __DIR__ . '/includes/site-seo.php';
require_once __DIR__ . '/includes/location-canonical.php';

const EE_SITEMAP_ROOT = 'https://everythingeasy.in';
const EE_SITEMAP_MAX_URLS = 50000;

header('Content-Type: application/xml; charset=utf-8');

$staticPages = [
    eeBuildStaticSitemapPage('/', '/index.php', 'daily', '1.0'),
    eeBuildStaticSitemapPage('/about', '/about.php', 'monthly', '0.8'),
    eeBuildStaticSitemapPage('/services', '/services.php', 'monthly', '0.8'),
    eeBuildStaticSitemapPage('/portfolio', '/portfolio.php', 'monthly', '0.8'),
    eeBuildStaticSitemapPage('/blog', '/blog.php', 'weekly', '0.8'),
    eeBuildStaticSitemapPage('/contact', '/contact.php', 'monthly', '0.8'),
    eeBuildStaticSitemapPage('/career', '/career.php', 'monthly', '0.8'),
    eeBuildStaticSitemapPage('/services-locations', '/services-locations.php', 'weekly', '0.7'),
    eeBuildStaticSitemapPage('/it-applications-location', '/it-applications-location.php', 'weekly', '0.7'),
    eeBuildStaticSitemapPage('/country', '/country/index.php', 'weekly', '0.8'),
];

$dynamicSitemaps = [
    'locations' => [
        'table' => 'locations',
        'canonical_only' => true,
        'base_url' => EE_SITEMAP_ROOT . '/it-services/',
        'changefreq' => 'weekly',
        'priority' => '0.6',
    ],
    'other-country' => [
        'table' => 'other_country_locations',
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
    $rows = eeFetchSitemapRows($conn, $config);
    $totalUrls = count($rows);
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

    $limit = EE_SITEMAP_MAX_URLS;
    $offset = ($page - 1) * EE_SITEMAP_MAX_URLS;
    $pageRows = array_slice($rows, $offset, $limit);

    eeXmlDeclaration();
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

    foreach ($pageRows as $row) {
        $slug = strtolower(preg_replace('/-+/', '-', trim((string) $row['slug'])));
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
}

function eeFetchSitemapCount($conn, array $config)
{
    return count(eeFetchSitemapRows($conn, $config));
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

function eeBuildStaticSitemapPage($path, $filePath, $changefreq, $priority)
{
    $absoluteFilePath = __DIR__ . $filePath;
    $lastmod = file_exists($absoluteFilePath) ? date('c', filemtime($absoluteFilePath)) : date('c');

    return [
        'loc' => eeSiteAbsoluteUrl($path),
        'lastmod' => $lastmod,
        'changefreq' => $changefreq,
        'priority' => $priority,
    ];
}

function eeFetchSitemapRows($conn, array $config)
{
    $tableName = trim((string) $config['table']);
    $canonicalOnly = !empty($config['canonical_only']);

    if ($canonicalOnly && $tableName === 'locations') {
        $rows = eeFetchCanonicalLocationRows($conn, $tableName);
        usort($rows, function ($left, $right) {
            return strcmp(
                eeLocationNormalizeValue($left['slug'] ?? ''),
                eeLocationNormalizeValue($right['slug'] ?? '')
            );
        });

        return array_values(array_filter($rows, function ($row) {
            $robots = strtolower(trim((string) ($row['robots'] ?? 'index, follow')));
            return strpos($robots, 'noindex') === false;
        }));
    }

    $tableSql = eeQuoteSitemapTable($tableName);
    $stmt = $conn->prepare(
        'SELECT slug, updated_at, robots
         FROM ' . $tableSql . '
         WHERE status = 1
         ORDER BY id ASC'
    );

    if ($stmt === false) {
        logError('Sitemap prepare error: ' . $conn->error);
        return [];
    }

    if (!$stmt->execute()) {
        logError('Sitemap execute error: ' . $stmt->error);
        $stmt->close();
        return [];
    }

    $result = $stmt->get_result();
    $rows = [];

    while ($row = $result->fetch_assoc()) {
        $robots = strtolower(trim((string) ($row['robots'] ?? 'index, follow')));
        if (strpos($robots, 'noindex') !== false) {
            continue;
        }

        $rows[] = $row;
    }

    $stmt->close();

    return $rows;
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
