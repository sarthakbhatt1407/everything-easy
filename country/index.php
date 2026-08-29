<?php
$slug = isset($_GET['slug']) ? trim((string) $_GET['slug']) : '';

if ($slug !== '') {
  $locationPageConfig = [
    'table' => 'other_country_locations',
    'fallback_url' => '/country',
    'detail_base_url' => 'https://everythingeasy.in/country',
    'listing_link_url' => '/country',
    'listing_link_label' => 'Other Countries Web',
    'schema_country_code' => 'US',
    'schema_area_served' => 'US',
    'default_og_image' => 'https://everythingeasy.in/images/website_development.jpg',
    'default_twitter_image' => 'https://everythingeasy.in/images/website_development.webp',
  ];
  $currentNavSection = 'services';

  require dirname(__DIR__) . '/it-services.php';
  exit();
}

require_once dirname(__DIR__) . '/backend/config.php';

if (!function_exists('eeCountryEscape')) {
  function eeCountryEscape($value)
  {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
  }
}

$currentNavSection = 'services';
$conn = getDBConnection();
$result = mysqli_query(
  $conn,
  "SELECT location_name, city_name, state, country, slug, meta_title
   FROM other_country_locations
   WHERE status = 1
   ORDER BY COALESCE(NULLIF(country, ''), state) ASC, city_name ASC, location_name ASC"
);

if ($result === false) {
  logError('Country listing query error: ' . $conn->error);
  $locationsByRegion = [];
} else {
  $locationsByRegion = [];
  while ($row = mysqli_fetch_assoc($result)) {
    $regionLabel = trim((string) $row['country']) !== '' ? trim((string) $row['country']) : trim((string) $row['state']);
    if ($regionLabel === '') {
      $regionLabel = 'Other Locations';
    }

    if (!isset($locationsByRegion[$regionLabel])) {
      $locationsByRegion[$regionLabel] = [];
    }

    $locationsByRegion[$regionLabel][] = $row;
  }
}

$totalLocations = 0;
foreach ($locationsByRegion as $locations) {
  $totalLocations += count($locations);
}

$totalRegions = count($locationsByRegion);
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
  <link rel="canonical" href="https://everythingeasy.in/country" />
  <meta property="og:title" content="Other Countries Service Locations - EverythingEasy" />
  <meta property="og:description"
    content="Explore website development locations outside India and open detailed service pages for each location." />
  <meta property="og:image" content="https://everythingeasy.in/images/website_development.jpg" />
  <meta property="og:url" content="https://everythingeasy.in/country" />
  <meta property="og:type" content="website" />
  <meta name="twitter:card" content="summary_large_image" />
  <meta name="twitter:title" content="Other Countries Service Locations - EverythingEasy" />
  <meta name="twitter:description"
    content="Explore website development locations outside India and open detailed service pages for each location." />
  <meta name="twitter:image" content="https://everythingeasy.in/images/website_development.webp" />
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
            <p class="text-muted text-uppercase small mb-2">Total Locations</p>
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
          <div class="input-group input-group-lg">
            <span class="input-group-text bg-white border-end-0"><i class="fas fa-search text-primary"></i></span>
            <input type="search" class="form-control border-start-0" id="locationSearchInput"
              placeholder="Search by city, state, country or page title">
          </div>
        </div>
        <div class="col-lg-4 text-lg-end">
          <span class="country-region-chip">
            <i class="fas fa-location-dot"></i>
            <span id="visibleLocationCount"><?php echo number_format($totalLocations); ?></span> visible locations
          </span>
        </div>
      </div>
    </div>
  </section>

  <section class="py-5">
    <div class="container">
      <?php if (empty($locationsByRegion)) { ?>
        <div class="text-center py-5">
          <h3 class="fw-bold mb-3">No other-country locations available right now.</h3>
          <p class="text-muted mb-0">Add locations from the admin panel and they will appear here automatically.</p>
        </div>
      <?php } else { ?>
        <?php foreach ($locationsByRegion as $regionLabel => $locations) { ?>
          <div class="country-region-group mb-5" data-region="<?php echo eeCountryEscape($regionLabel); ?>">
            <div class="country-region-header d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
              <div>
                <h2 class="fw-bold mb-2"><?php echo eeCountryEscape($regionLabel); ?></h2>
                <p class="text-muted mb-0">Website development locations available in this region.</p>
              </div>
              <span class="country-region-chip">
                <i class="fas fa-layer-group"></i><?php echo number_format(count($locations)); ?> locations
              </span>
            </div>

            <div class="row">
              <?php foreach ($locations as $location) {
                $metaTitle = trim((string) $location['meta_title']) !== ''
                  ? $location['meta_title']
                  : 'Website Development Company in ' . $location['location_name'];
                $searchValue = strtolower(
                  trim(
                    implode(' ', [
                      $location['location_name'],
                      $location['city_name'],
                      $location['state'],
                      $location['country'],
                      $metaTitle,
                      $location['slug'],
                    ])
                  )
                );
              ?>
                <div class="col-xl-4 col-md-6 mb-4 country-location-card" data-search="<?php echo eeCountryEscape($searchValue); ?>">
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
  <script>
    document.addEventListener("DOMContentLoaded", function () {
      const searchInput = document.getElementById("locationSearchInput");
      const locationCards = Array.from(document.querySelectorAll(".country-location-card"));
      const regionGroups = Array.from(document.querySelectorAll(".country-region-group"));
      const visibleCount = document.getElementById("visibleLocationCount");

      function filterLocations() {
        const query = (searchInput.value || "").trim().toLowerCase();
        let visibleLocations = 0;

        locationCards.forEach((card) => {
          const haystack = card.dataset.search || "";
          const matches = query === "" || haystack.includes(query);
          card.style.display = matches ? "" : "none";
          if (matches) {
            visibleLocations += 1;
          }
        });

        regionGroups.forEach((group) => {
          const hasVisibleCard = Array.from(group.querySelectorAll(".country-location-card")).some((card) => card.style.display !== "none");
          group.style.display = hasVisibleCard ? "" : "none";
        });

        visibleCount.textContent = visibleLocations.toLocaleString("en-US");
      }

      searchInput.addEventListener("input", filterLocations);
    });
  </script>
</body>

</html>
