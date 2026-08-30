<?php
$slug = isset($_GET['slug']) ? trim((string) $_GET['slug']) : '';

if ($slug !== '') {
  header('Location: /country/' . rawurlencode($slug));
  exit();
}

require_once dirname(__DIR__) . '/backend/config.php';

if (!function_exists('eeCountryEscape')) {
  function eeCountryEscape($value)
  {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
  }
}

if (!function_exists('eeCountryBuildPageUrl')) {
  function eeCountryBuildPageUrl($page, $searchTerm = '')
  {
    $params = [];

    if ($searchTerm !== '') {
      $params['q'] = $searchTerm;
    }

    if ((int) $page > 1) {
      $params['page'] = (int) $page;
    }

    return '/country' . (empty($params) ? '' : '?' . http_build_query($params));
  }
}

$currentNavSection = 'services';
$conn = getDBConnection();
$searchTerm = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
$searchTerm = substr($searchTerm, 0, 120);
$currentPage = isset($_GET['page']) ? (int) $_GET['page'] : 1;
$currentPage = max(1, $currentPage);
$perPage = 36;
$locationsByRegion = [];
$pageLocationCount = 0;
$totalLocations = 0;
$totalRegions = 0;
$totalPages = 1;
$isSearchActive = $searchTerm !== '';
$filterSql = 'WHERE status = 1';
$filterTypes = '';
$filterParams = [];

if ($isSearchActive) {
  $searchLike = '%' . $searchTerm . '%';
  $filterSql .= " AND (
    location_name LIKE ?
    OR city_name LIKE ?
    OR state LIKE ?
    OR country LIKE ?
    OR meta_title LIKE ?
    OR slug LIKE ?
  )";
  $filterTypes = 'ssssss';
  $filterParams = [$searchLike, $searchLike, $searchLike, $searchLike, $searchLike, $searchLike];
}

$countSql = "SELECT COUNT(*) AS total FROM other_country_locations {$filterSql}";
$countStmt = $conn->prepare($countSql);

if ($countStmt === false) {
  logError('Country listing count prepare error: ' . $conn->error);
} else {
  if ($filterTypes !== '') {
    $countStmt->bind_param($filterTypes, ...$filterParams);
  }

  if (!$countStmt->execute()) {
    logError('Country listing count execute error: ' . $countStmt->error);
  } else {
    $countRow = $countStmt->get_result()->fetch_assoc();
    $totalLocations = isset($countRow['total']) ? (int) $countRow['total'] : 0;
  }

  $countStmt->close();
}

if ($totalLocations > 0) {
  $totalPages = (int) ceil($totalLocations / $perPage);
  $currentPage = min($currentPage, $totalPages);

  $regionSql = "SELECT COUNT(DISTINCT COALESCE(NULLIF(country, ''), NULLIF(state, ''), 'Other Locations')) AS total
    FROM other_country_locations
    {$filterSql}";
  $regionStmt = $conn->prepare($regionSql);

  if ($regionStmt === false) {
    logError('Country listing region count prepare error: ' . $conn->error);
  } else {
    if ($filterTypes !== '') {
      $regionStmt->bind_param($filterTypes, ...$filterParams);
    }

    if (!$regionStmt->execute()) {
      logError('Country listing region count execute error: ' . $regionStmt->error);
    } else {
      $regionRow = $regionStmt->get_result()->fetch_assoc();
      $totalRegions = isset($regionRow['total']) ? (int) $regionRow['total'] : 0;
    }

    $regionStmt->close();
  }

  $offset = ($currentPage - 1) * $perPage;
  $listSql = "SELECT location_name, city_name, state, country, slug, meta_title
    FROM other_country_locations
    {$filterSql}
    ORDER BY COALESCE(NULLIF(country, ''), state) ASC, city_name ASC, location_name ASC
    LIMIT ? OFFSET ?";
  $listStmt = $conn->prepare($listSql);

  if ($listStmt === false) {
    logError('Country listing prepare error: ' . $conn->error);
  } else {
    $listTypes = $filterTypes . 'ii';
    $listParams = array_merge($filterParams, [$perPage, $offset]);
    $listStmt->bind_param($listTypes, ...$listParams);

    if (!$listStmt->execute()) {
      logError('Country listing execute error: ' . $listStmt->error);
    } else {
      $result = $listStmt->get_result();
      while ($row = $result->fetch_assoc()) {
        $regionLabel = trim((string) $row['country']) !== '' ? trim((string) $row['country']) : trim((string) $row['state']);
        if ($regionLabel === '') {
          $regionLabel = 'Other Locations';
        }

        if (!isset($locationsByRegion[$regionLabel])) {
          $locationsByRegion[$regionLabel] = [];
        }

        $locationsByRegion[$regionLabel][] = $row;
        $pageLocationCount++;
      }
    }

    $listStmt->close();
  }
} else {
  $currentPage = 1;
}

$showingStart = $pageLocationCount > 0 ? (($currentPage - 1) * $perPage) + 1 : 0;
$showingEnd = $pageLocationCount > 0 ? ($showingStart + $pageLocationCount - 1) : 0;
$canonicalUrl = 'https://everythingeasy.in' . eeCountryBuildPageUrl($currentPage, $searchTerm);
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, user-scalable=yes" />
  <meta name="mobile-web-app-capable" content="yes" />
  <meta name="apple-mobile-web-app-capable" content="yes" />
  <meta name="apple-mobile-web-app-status-bar-style" content="default" />
  <meta name="theme-color" content="#0066cc" />
  <title>Other Countries Service Locations - EverythingEasy</title>
  <meta name="description"
    content="Browse website development service locations outside India. Explore other-country pages by city and open full detail pages with the same EverythingEasy service UI and quote form." />
  <meta name="keywords"
    content="other countries web development, website development locations, global service locations, EverythingEasy locations" />
  <link rel="canonical" href="<?php echo eeCountryEscape($canonicalUrl); ?>" />
  <meta property="og:title" content="Other Countries Service Locations - EverythingEasy" />
  <meta property="og:description"
    content="Explore website development locations outside India and open detailed service pages for each location." />
  <meta property="og:image" content="https://everythingeasy.in/images/website_development.jpg" />
  <meta property="og:url" content="<?php echo eeCountryEscape($canonicalUrl); ?>" />
  <meta property="og:type" content="website" />
  <meta name="twitter:card" content="summary_large_image" />
  <meta name="twitter:title" content="Other Countries Service Locations - EverythingEasy" />
  <meta name="twitter:description"
    content="Explore website development locations outside India and open detailed service pages for each location." />
  <meta name="twitter:image" content="https://everythingeasy.in/images/website_development.webp" />
  <?php if ($currentPage > 1) { ?>
    <link rel="prev" href="<?php echo eeCountryEscape('https://everythingeasy.in' . eeCountryBuildPageUrl($currentPage - 1, $searchTerm)); ?>" />
  <?php } ?>
  <?php if ($currentPage < $totalPages) { ?>
    <link rel="next" href="<?php echo eeCountryEscape('https://everythingeasy.in' . eeCountryBuildPageUrl($currentPage + 1, $searchTerm)); ?>" />
  <?php } ?>
  <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/css/bootstrap.min.css" rel="stylesheet" />
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" />
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap" rel="stylesheet" />
  <link href="/css/style.css" rel="stylesheet" />
  <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
  <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
  <link rel="manifest" href="/site.webmanifest">
  <style>
    .country-search-wrap {
      position: sticky;
      top: 88px;
      z-index: 10;
      background: rgba(255, 255, 255, 0.95);
      backdrop-filter: blur(10px);
    }

    .country-stat-card {
      border: 1px solid rgba(13, 110, 253, 0.1);
      border-radius: 18px;
      background: #fff;
      box-shadow: 0 18px 45px rgba(15, 23, 42, 0.08);
    }

    .country-region-header {
      border-bottom: 1px solid rgba(15, 23, 42, 0.08);
      margin-bottom: 1.5rem;
      padding-bottom: 0.75rem;
    }

    .country-meta {
      font-size: 0.92rem;
      color: #64748b;
    }

    .country-region-chip {
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      border-radius: 999px;
      background: rgba(13, 110, 253, 0.08);
      color: #0d6efd;
      font-weight: 600;
      padding: 0.5rem 0.85rem;
      font-size: 0.9rem;
    }
  </style>
</head>

<body>
  <?php require_once dirname(__DIR__) . '/navbar.php'; ?>

  <section class="py-5 bg-gradient-primary text-white" style="padding-top: 120px !important">
    <div class="container">
      <div class="row">
        <div class="col-12 text-center">
          <h1 class="display-4 fw-bold mb-3">Other Countries Service Locations</h1>
          <p class="lead mb-4">
            Browse all international web development location pages in one place
          </p>
          <nav aria-label="breadcrumb">
            <ol class="breadcrumb justify-content-center bg-transparent">
              <li class="breadcrumb-item">
                <a href="/" class="text-warning">Home</a>
              </li>
              <li class="breadcrumb-item active text-white" aria-current="page">
                Other Countries
              </li>
            </ol>
          </nav>
        </div>
      </div>
    </div>
  </section>

  <section class="py-4 bg-light border-bottom">
    <div class="container">
      <div class="row g-4">
        <div class="col-md-4">
          <div class="country-stat-card h-100 p-4">
            <p class="text-muted text-uppercase small mb-2"><?php echo $isSearchActive ? 'Matching Locations' : 'Total Locations'; ?></p>
            <h2 class="fw-bold mb-0"><?php echo number_format($totalLocations); ?></h2>
          </div>
        </div>
        <div class="col-md-4">
          <div class="country-stat-card h-100 p-4">
            <p class="text-muted text-uppercase small mb-2">Regions</p>
            <h2 class="fw-bold mb-0"><?php echo number_format($totalRegions); ?></h2>
          </div>
        </div>
        <div class="col-md-4">
          <div class="country-stat-card h-100 p-4">
            <p class="text-muted text-uppercase small mb-2">Page Type</p>
            <h2 class="fw-bold mb-0">Web Development</h2>
          </div>
        </div>
      </div>
    </div>
  </section>

  <section class="py-4 country-search-wrap border-bottom">
    <div class="container">
      <div class="row align-items-center g-3">
        <div class="col-lg-8">
          <form action="/country" method="get" class="row g-2">
            <div class="col-lg">
              <div class="input-group input-group-lg">
                <span class="input-group-text bg-white border-end-0"><i class="fas fa-search text-primary"></i></span>
                <input type="search" class="form-control border-start-0" id="locationSearchInput" name="q"
                  value="<?php echo eeCountryEscape($searchTerm); ?>"
                  placeholder="Search by city, state, country or page title">
              </div>
            </div>
            <div class="col-lg-auto d-grid d-lg-flex gap-2">
              <button type="submit" class="btn btn-primary btn-lg px-4">Search</button>
              <?php if ($isSearchActive) { ?>
                <a href="/country" class="btn btn-outline-secondary btn-lg">Clear</a>
              <?php } ?>
            </div>
          </form>
        </div>
        <div class="col-lg-4 text-lg-end">
          <span class="country-region-chip">
            <i class="fas fa-location-dot"></i>
            <?php if ($pageLocationCount > 0) { ?>
              Showing <?php echo number_format($showingStart); ?>-<?php echo number_format($showingEnd); ?>
            <?php } else { ?>
              No locations
            <?php } ?>
          </span>
          <p class="text-muted small mb-0 mt-2">
            Page <?php echo number_format($currentPage); ?> of <?php echo number_format($totalPages); ?>
          </p>
        </div>
        <?php if ($isSearchActive) { ?>
          <div class="col-12">
            <p class="text-muted small mb-0">
              Search results for <strong><?php echo eeCountryEscape($searchTerm); ?></strong>.
            </p>
          </div>
        <?php } ?>
        <?php if ($totalLocations > 0) { ?>
          <div class="col-12">
            <p class="text-muted small mb-0">
              <?php echo number_format($totalLocations); ?> locations found across <?php echo number_format($totalRegions); ?> regions.
            </p>
          </div>
        <?php } ?>
      </div>
    </div>
  </section>

  <section class="py-5">
    <div class="container">
      <?php if (empty($locationsByRegion)) { ?>
        <div class="text-center py-5">
          <h3 class="fw-bold mb-3"><?php echo $isSearchActive ? 'No matching locations found.' : 'No other-country locations available right now.'; ?></h3>
          <p class="text-muted mb-0">
            <?php if ($isSearchActive) { ?>
              Try a different search term or <a href="/country">clear the current search</a>.
            <?php } else { ?>
              Add locations from the admin panel and they will appear here automatically.
            <?php } ?>
          </p>
        </div>
      <?php } else { ?>
        <?php foreach ($locationsByRegion as $regionLabel => $locations) { ?>
          <div class="country-region-group mb-5" data-region="<?php echo eeCountryEscape($regionLabel); ?>">
            <div class="country-region-header d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
              <div>
                <h2 class="fw-bold mb-2"><?php echo eeCountryEscape($regionLabel); ?></h2>
                <p class="text-muted mb-0">Website development locations available in this region on the current page.</p>
              </div>
              <span class="country-region-chip">
                <i class="fas fa-layer-group"></i><?php echo number_format(count($locations)); ?> on this page
              </span>
            </div>

            <div class="row">
              <?php foreach ($locations as $location) {
                $metaTitle = trim((string) $location['meta_title']) !== ''
                  ? $location['meta_title']
                  : 'Website Development Company in ' . $location['location_name'];
              ?>
                <div class="col-xl-4 col-md-6 mb-4 country-location-card">
                  <div class="service-card h-100 p-4 bg-white rounded shadow-sm">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                      <span class="badge bg-primary-subtle text-primary px-3 py-2"><?php echo eeCountryEscape($location['city_name']); ?></span>
                      <span class="small text-muted"><?php echo eeCountryEscape($location['state']); ?></span>
                    </div>
                    <h5 class="fw-bold mb-3">
                      <a style="color: black; text-decoration: none;" href="/country/<?php echo rawurlencode($location['slug']); ?>">
                        <i class="fas fa-check-circle text-success me-2"></i>
                        <?php echo eeCountryEscape($metaTitle); ?>
                      </a>
                    </h5>
                    <p class="country-meta mb-0">
                      <?php echo eeCountryEscape($location['location_name']); ?>
                      <?php if (trim((string) $location['country']) !== '') { ?>
                        <span class="mx-2">|</span><?php echo eeCountryEscape($location['country']); ?>
                      <?php } ?>
                    </p>
                  </div>
                </div>
              <?php } ?>
            </div>
          </div>
        <?php } ?>

        <?php if ($totalPages > 1) {
          $paginationStart = max(1, $currentPage - 2);
          $paginationEnd = min($totalPages, $currentPage + 2);

          if (($paginationEnd - $paginationStart) < 4) {
            if ($paginationStart === 1) {
              $paginationEnd = min($totalPages, $paginationStart + 4);
            } elseif ($paginationEnd === $totalPages) {
              $paginationStart = max(1, $paginationEnd - 4);
            }
          }
        ?>
          <nav class="mt-4" aria-label="Other country location pages">
            <ul class="pagination justify-content-center flex-wrap">
              <li class="page-item <?php echo $currentPage === 1 ? 'disabled' : ''; ?>">
                <a class="page-link" href="<?php echo eeCountryEscape(eeCountryBuildPageUrl(max(1, $currentPage - 1), $searchTerm)); ?>" <?php echo $currentPage === 1 ? 'tabindex="-1" aria-disabled="true"' : ''; ?>>
                  Previous
                </a>
              </li>

              <?php if ($paginationStart > 1) { ?>
                <li class="page-item">
                  <a class="page-link" href="<?php echo eeCountryEscape(eeCountryBuildPageUrl(1, $searchTerm)); ?>">1</a>
                </li>
                <?php if ($paginationStart > 2) { ?>
                  <li class="page-item disabled"><span class="page-link">...</span></li>
                <?php } ?>
              <?php } ?>

              <?php for ($page = $paginationStart; $page <= $paginationEnd; $page++) { ?>
                <li class="page-item <?php echo $page === $currentPage ? 'active' : ''; ?>">
                  <a class="page-link" href="<?php echo eeCountryEscape(eeCountryBuildPageUrl($page, $searchTerm)); ?>">
                    <?php echo number_format($page); ?>
                  </a>
                </li>
              <?php } ?>

              <?php if ($paginationEnd < $totalPages) { ?>
                <?php if ($paginationEnd < ($totalPages - 1)) { ?>
                  <li class="page-item disabled"><span class="page-link">...</span></li>
                <?php } ?>
                <li class="page-item">
                  <a class="page-link" href="<?php echo eeCountryEscape(eeCountryBuildPageUrl($totalPages, $searchTerm)); ?>">
                    <?php echo number_format($totalPages); ?>
                  </a>
                </li>
              <?php } ?>

              <li class="page-item <?php echo $currentPage === $totalPages ? 'disabled' : ''; ?>">
                <a class="page-link" href="<?php echo eeCountryEscape(eeCountryBuildPageUrl(min($totalPages, $currentPage + 1), $searchTerm)); ?>" <?php echo $currentPage === $totalPages ? 'tabindex="-1" aria-disabled="true"' : ''; ?>>
                  Next
                </a>
              </li>
            </ul>
          </nav>
        <?php } ?>
      <?php } ?>
    </div>
  </section>

  <section class="py-5 bg-gradient-primary text-white">
    <div class="container">
      <div class="row">
        <div class="col-lg-8 mx-auto text-center">
          <h2 class="fw-bold mb-4">Need Website Development for Your Location?</h2>
          <p class="lead mb-4">
            Open any location page above to view the full service detail and submit the same EverythingEasy quote form.
          </p>
          <div class="d-flex flex-wrap justify-content-center gap-3">
            <a href="tel:+918630840577" class="btn btn-warning btn-lg">
              <i class="fas fa-phone me-2"></i>Call Now: +91 86308 40577
            </a>
            <a href="/contact" class="btn btn-outline-light btn-lg">
              <i class="fas fa-envelope me-2"></i>Get Free Quote
            </a>
          </div>
        </div>
      </div>
    </div>
  </section>

  <?php require_once dirname(__DIR__) . '/footer.php'; ?>

  <script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/js/bootstrap.bundle.min.js"></script>
  <script src="/js/script.js"></script>
</body>

</html>
