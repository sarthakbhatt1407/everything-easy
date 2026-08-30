<?php
$locationPageConfig = array_merge([
  'table' => 'locations',
  'fallback_url' => '/services-locations',
  'detail_base_url' => 'https://everythingeasy.in/it-services',
  'listing_link_url' => '/services-locations',
  'listing_link_label' => 'Services location Web',
  'schema_country_code' => 'IN',
  'schema_area_served' => 'IN',
  'default_og_image' => 'https://everythingeasy.in/images/website_development.jpg',
  'default_twitter_image' => 'https://everythingeasy.in/images/website_development.webp',
], isset($locationPageConfig) && is_array($locationPageConfig) ? $locationPageConfig : []);

require_once __DIR__ . "/backend/config.php";
require_once __DIR__ . '/includes/site-seo.php';
require_once __DIR__ . '/includes/location-canonical.php';

if (!function_exists('eeFrontEscape')) {
  function eeFrontEscape($value)
  {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
  }
}

if (!function_exists('eeFrontQuoteTable')) {
  function eeFrontQuoteTable($tableName)
  {
    $tableName = trim((string) $tableName);
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tableName)) {
      throw new InvalidArgumentException('Invalid location table name.');
    }

    return '`' . $tableName . '`';
  }
}

if (!function_exists('eeFrontFetchStateLinks')) {
  function eeFrontFetchStateLinks($conn, $tableSql, array $currentLocation, $limit = 12)
  {
    $state = eeLocationNormalizeValue($currentLocation['state'] ?? '');
    $currentGroupKey = eeLocationGroupKey($currentLocation);
    $limit = max(1, (int) $limit);

    if ($state === '' || $currentGroupKey === '||||') {
      return [];
    }

    $stmt = $conn->prepare(
      'SELECT id, slug, location_name, city_name, state, meta_title, h1_title, robots, updated_at
       FROM ' . $tableSql . '
       WHERE status = 1 AND LOWER(TRIM(state)) = ?
       ORDER BY city_name ASC, location_name ASC, id ASC'
    );

    if ($stmt === false) {
      logError('State links prepare error: ' . $conn->error);
      return [];
    }

    $stmt->bind_param('s', $state);

    if (!$stmt->execute()) {
      logError('State links execute error: ' . $stmt->error);
      $stmt->close();
      return [];
    }

    $result = $stmt->get_result();
    $grouped = [];

    while ($row = $result->fetch_assoc()) {
      $groupKey = eeLocationGroupKey($row);
      if ($groupKey === $currentGroupKey) {
        continue;
      }

      if (!isset($grouped[$groupKey])) {
        $grouped[$groupKey] = [];
      }

      $grouped[$groupKey][] = $row;
    }

    $stmt->close();

    $links = [];

    foreach ($grouped as $rows) {
      $canonicalRow = eeChooseCanonicalLocationRow($rows);
      if ($canonicalRow === null) {
        continue;
      }

      if (eeLocationIntentFromSlug($canonicalRow['slug'] ?? '') !== 'general') {
        continue;
      }

      $robots = strtolower(trim((string) ($canonicalRow['robots'] ?? 'index, follow')));
      if (strpos($robots, 'noindex') !== false) {
        continue;
      }

      $links[] = $canonicalRow;
    }

    usort($links, function ($left, $right) {
      $cityCompare = strcmp(
        eeLocationNormalizeValue($left['city_name'] ?? ''),
        eeLocationNormalizeValue($right['city_name'] ?? '')
      );

      if ($cityCompare !== 0) {
        return $cityCompare;
      }

      return strcmp(
        eeLocationNormalizeValue($left['location_name'] ?? ''),
        eeLocationNormalizeValue($right['location_name'] ?? '')
      );
    });

    $links = array_slice($links, 0, $limit);

    return $links;
  }
}

if (!function_exists('eeFrontBuildLocationLabel')) {
  function eeFrontBuildLocationLabel($locationName, $cityName, $stateName)
  {
    $parts = [];

    foreach ([$locationName, $cityName, $stateName] as $part) {
      $part = trim((string) $part);
      if ($part === '') {
        continue;
      }

      $alreadyAdded = false;
      foreach ($parts as $existingPart) {
        if (strcasecmp($existingPart, $part) === 0) {
          $alreadyAdded = true;
          break;
        }
      }

      if (!$alreadyAdded) {
        $parts[] = $part;
      }
    }

    return implode(', ', $parts);
  }
}

$slug = isset($_GET['slug']) ? trim((string) $_GET['slug']) : '';
if ($slug === '') {
  header('Location: ' . $locationPageConfig['fallback_url']);
  exit();
}

$conn = getDBConnection();
$tableSql = eeFrontQuoteTable($locationPageConfig['table']);
$stmt = $conn->prepare('SELECT * FROM ' . $tableSql . ' WHERE slug = ? LIMIT 1');

if ($stmt === false) {
  logError('Location detail prepare error: ' . $conn->error);
  header('Location: ' . $locationPageConfig['fallback_url']);
  exit();
}

$stmt->bind_param('s', $slug);
$stmt->execute();
$result = $stmt->get_result();

if ($result && $result->num_rows > 0) {
  $loc = $result->fetch_assoc();
  $stmt->close();
} else {
  $stmt->close();
  header('Location: ' . $locationPageConfig['fallback_url']);
  exit();
}

$currentNavSection = isset($currentNavSection) && $currentNavSection !== ''
  ? (string) $currentNavSection
  : 'services';

$address = $loc['location_name'];
$city = trim((string) ($loc['city_name'] ?? ''));
$state = trim((string) ($loc['state'] ?? ''));
$serviceAreaLabel = eeFrontBuildLocationLabel($loc['location_name'], $city, $state);
$currentSlug = trim((string) ($loc['slug'] ?? $slug));
$normalizedSlug = strtolower($currentSlug);
$canonicalLocationRow = eeFetchCanonicalLocationRow($conn, $tableSql, $loc);
$canonicalSlug = strtolower(trim((string) ($canonicalLocationRow['slug'] ?? $currentSlug)));
$canonicalPath = '/it-services/' . rawurlencode($canonicalSlug);

if ($normalizedSlug !== strtolower($slug)) {
  header('Location: ' . $canonicalPath, true, 301);
  exit();
}

if ($canonicalLocationRow !== null && eeLocationCanRedirectToCanonical($loc, $canonicalLocationRow)) {
  header('Location: ' . $canonicalPath, true, 301);
  exit();
}

$pageTitle = 'Website Development Services in ' . trim((string) $loc['location_name']) . ' | EverythingEasy Technology';
$metaDescription = 'EverythingEasy Technology provides website development services for businesses in '
  . $serviceAreaLabel
  . '. Talk to our team about business websites, ecommerce builds, SEO-ready pages, and ongoing support.';
$metaKeywords = trim((string) (!empty($loc['meta_keyword']) ? $loc['meta_keyword'] : 'EverythingEasy, website development company, web design, SEO company, digital marketing, ecommerce website, India web agency'));
$canonicalUrl = eeSiteAbsoluteUrl($canonicalPath);
$ogTitle = $pageTitle;
$ogDescription = $metaDescription;
$ogImage = trim((string) (!empty($loc['og_image']) ? $loc['og_image'] : $locationPageConfig['default_og_image']));
$twitterImage = trim((string) (!empty($loc['banner_image']) ? $loc['banner_image'] : (!empty($loc['image']) ? $loc['image'] : $locationPageConfig['default_twitter_image'])));
$listingLinkUrl = (string) $locationPageConfig['listing_link_url'];
$listingLinkLabel = (string) $locationPageConfig['listing_link_label'];
$schemaCountryCode = (string) $locationPageConfig['schema_country_code'];
$schemaAreaServed = (string) $locationPageConfig['schema_area_served'];
$pageHeading = 'Website Development Services in ' . trim((string) $loc['location_name']);
$metaRobots = trim((string) (!empty($loc['robots']) ? $loc['robots'] : 'index, follow'));

if (
  $canonicalLocationRow !== null
  && eeLocationNormalizeValue($canonicalLocationRow['slug'] ?? '') !== eeLocationNormalizeValue($currentSlug)
) {
  $metaRobots = 'noindex, follow';
}

$stateServiceLinks = eeFrontFetchStateLinks($conn, $tableSql, $loc, 12);
?>
<!DOCTYPE html>
<html lang="en-IN">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, user-scalable=yes" />
  <meta name="mobile-web-app-capable" content="yes" />
  <meta name="apple-mobile-web-app-capable" content="yes" />
  <meta name="apple-mobile-web-app-status-bar-style" content="default" />
  <meta name="theme-color" content="#0066cc" />

  <title><?php echo eeFrontEscape($pageTitle); ?></title>

  <meta name="description" content="<?php echo eeFrontEscape($metaDescription); ?>">
  <meta name="keywords"
    content="<?php echo eeFrontEscape($metaKeywords); ?>">
  <meta name="author" content="<?php echo eeFrontEscape(eeSiteConfig()['business_name']); ?>">

  <meta name="robots" content="<?php echo eeFrontEscape($metaRobots); ?>">
  <meta name="googlebot" content="<?php echo eeFrontEscape($metaRobots); ?>">

  <!-- Canonical -->
  <link rel="canonical" href="<?php echo eeFrontEscape($canonicalUrl); ?>">

  <!-- Favicon -->
  <link rel="icon" type="image/png" href="https://everythingeasy.in/images/website_development.webp">

  <!-- Open Graph / Social -->
  <meta property="og:title" content="<?php echo eeFrontEscape($ogTitle); ?>">
  <meta property="og:description"
    content="<?php echo eeFrontEscape($ogDescription); ?>">
  <meta property="og:image" content="<?php echo eeFrontEscape($ogImage); ?>">
  <meta property="og:image:width" content="1200">
  <meta property="og:image:height" content="630">
  <meta property="og:url" content="<?php echo eeFrontEscape($canonicalUrl); ?>">
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="<?php echo eeFrontEscape(eeSiteConfig()['business_name']); ?>">



  <!-- Twitter -->
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="<?php echo eeFrontEscape($ogTitle); ?>">
  <meta name="twitter:description" content="<?php echo eeFrontEscape($ogDescription); ?>">
  <meta name="twitter:image" content="<?php echo eeFrontEscape($twitterImage); ?>">

  <!-- Mobile Meta -->
  <meta name="format-detection" content="telephone=no">
  <meta name="HandheldFriendly" content="true">
  <meta name="MobileOptimized" content="320">

  <!-- CSS -->
  <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/css/bootstrap.min.css" rel="stylesheet" />
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" />
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap" rel="stylesheet" />
  <link href="/css/style.css" rel="stylesheet" />
  <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
  <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
  <link rel="manifest" href="/site.webmanifest">
  <?php
  eeRenderJsonLd(eeSiteOrganizationSchema());
  eeRenderJsonLd(eeSiteServiceSchema(
    'Website development services in ' . trim((string) $loc['location_name']),
    $canonicalPath,
    $metaDescription,
    ['@type' => 'Place', 'name' => $serviceAreaLabel]
  ));
  eeRenderJsonLd(eeSiteBreadcrumbSchema([
    ['name' => 'Home', 'url' => '/'],
    ['name' => 'Services Locations', 'url' => '/services-locations'],
    ['name' => $pageHeading, 'url' => $canonicalPath],
  ]));
  ?>
  <style>
    .metric-value {
      font-size: 2.5rem;
      font-weight: 700;
      color: #0066cc;
      line-height: 1.2;
    }

    .breadcrumb-service a {
      color: rgba(255, 255, 255, 0.9);
      text-decoration: none;
    }

    .breadcrumb-service .breadcrumb-item.active {
      color: #ffc107;
    }

    .help-card h3,
    .choose-card h3 {
      font-size: 1.25rem;
      font-weight: 700;
      margin-bottom: 1rem;
      color: #212529;
    }

    .choose-card h3 {
      color: #1e3c72;
    }

    .faq-question {
      font-weight: 700;
      color: #212529;
      margin: 0;
      display: flex;
      align-items: center;
      justify-content: space-between;
      font-size: 17px;
    }

    .faq-item.active .faq-question {
      color: #1e3c72;
    }

    .faq-question i {
      font-size: 16px;
      transition: transform 0.3s ease;
      color: #1e3c72;
      flex-shrink: 0;
      margin-left: 15px;
    }

    .faq-item.active .faq-question i {
      transform: rotate(180deg);
    }

    .service-card-title {
      font-size: 17px;
      font-weight: 600;
      color: #212529;
      margin: 0;
      line-height: 1.4;
    }

    .state-service-card {
      border: 1px solid rgba(13, 110, 253, 0.12);
      border-radius: 20px;
      background: #ffffff;
      box-shadow: 0 16px 40px rgba(15, 23, 42, 0.08);
      transition: transform 0.25s ease, box-shadow 0.25s ease;
    }

    .state-service-card:hover {
      transform: translateY(-4px);
      box-shadow: 0 20px 48px rgba(15, 23, 42, 0.12);
    }

    .state-service-link {
      color: #111827;
      text-decoration: none;
    }

    .state-service-link:hover {
      color: #0d6efd;
    }
  </style>
</head>


<body>


  <?php require_once __DIR__ . '/navbar.php'; ?>
  <!-- Navigation Container -->

  <!-- Hero Section -->
  <section class="service-hero">
    <div class="container">
      <div class="row align-items-center">
        <div class="col-lg-6">
          <div class="hero-content">
            <nav aria-label="breadcrumb" class="mb-3">
              <ol class="breadcrumb breadcrumb-service mb-0">
                <li class="breadcrumb-item"><a href="/">Home</a></li>
                <li class="breadcrumb-item"><a href="/services-locations">Services Locations</a></li>
                <li class="breadcrumb-item active" aria-current="page"><?php echo eeFrontEscape(trim((string) $loc['location_name'])); ?></li>
              </ol>
            </nav>
            <p class="text-warning mb-3 fw-semibold text-uppercase">
              PROFESSIONAL WEBSITE DEVELOPMENT
            </p>
            <h1 class="display-4 fw-bold mb-4 text-white">
              <?php echo eeFrontEscape($pageHeading); ?>
            </h1>
            <p class="lead mb-4 text-white" style="font-size: 1.35rem;">
              EverythingEasy Technology helps businesses in <?php echo eeFrontEscape($serviceAreaLabel); ?> plan,
              build, and maintain websites that are fast, responsive, and easy to manage. We support business websites,
              landing pages, ecommerce builds, and ongoing improvements with a service-area approach rather than a
              claim of a staffed office in every locality.
            </p>
          </div>
        </div>

        <div class="col-lg-5 col-md-8 col-sm-10 mx-auto">
          <div class="card shadow-lg border-0" style="
                border-radius: 20px;
                max-width: 450px;
                margin-left: auto;
                margin-right: auto;
              " id="hero-contact-form">
            <div class="card-body p-3 p-md-4">
              <p class="fw-bold mb-3 text-center" style="color: #1e3c72; font-size: 1.25rem">
                Get a Free Quote
              </p>
              <form id="heroQuoteForm" class="hero-quote-form">
                <div class="mb-2">
                  <input type="text" class="form-control" id="heroName" name="name" placeholder="Your Name*" required
                    style="
                        border-radius: 8px;
                        width: 100%;
                        box-sizing: border-box;
                        padding: 10px 14px;
                        font-size: 14px;
                      " />
                </div>
                <div class="mb-2">
                  <input type="email" class="form-control" id="heroEmail" name="email" placeholder="Your Email*"
                    required style="
                        border-radius: 8px;
                        width: 100%;
                        box-sizing: border-box;
                        padding: 10px 14px;
                        font-size: 14px;
                      " />
                </div>
                <div class="mb-2">
                  <input type="tel" class="form-control" id="heroPhone" name="phone" placeholder="Phone Number*"
                    required style="
                        border-radius: 8px;
                        width: 100%;
                        box-sizing: border-box;
                        padding: 10px 14px;
                        font-size: 14px;
                      " />
                </div>
                <div class="mb-2">
                  <select class="form-select" id="heroService" name="service" required style="
                        border-radius: 8px;
                        width: 100%;
                        box-sizing: border-box;
                        padding: 10px 14px;
                        font-size: 14px;
                      ">
                    <option value="">Select Service*</option>
                    <option value="web-development">Web Development</option>
                    <option value="app-development">
                      Mobile App Development
                    </option>
                    <option value="cloud-solutions">Cloud Solutions</option>
                    <option value="seo">E-Commerce Development</option>
                    <option value="seo">UI/UX Design</option>
                    <option value="seo">Digital Marketing</option>
                    <option value="other">Other Services</option>
                  </select>
                </div>
                <div class="mb-3">
                  <textarea class="form-control" id="heroMessage" name="message" rows="2"
                    placeholder="Brief about your project (optional)" style="
                        border-radius: 8px;
                        width: 100%;
                        box-sizing: border-box;
                        padding: 10px 14px;
                        font-size: 14px;
                      "></textarea>
                </div>
                <button type="submit" class="btn btn-primary w-100" style="
                      border-radius: 8px;
                      padding: 10px;
                      font-size: 15px;
                      font-weight: 600;
                    ">
                  Submit Request
                </button>
                <div id="heroFormResult" class="mt-2 d-none"></div>
              </form>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Metrics Section -->
  <section class="metrics-section">
    <div class="container">
      <div class="row">
        <div class="col-md-3 col-6">
          <div class="metric-box">
            <div class="metric-value">60+</div>
            <p>Projects Delivered</p>
          </div>
        </div>
        <div class="col-md-3 col-6">
          <div class="metric-box">
            <div class="metric-value">Responsive</div>
            <p>Website Builds</p>
          </div>
        </div>
        <div class="col-md-3 col-6">
          <div class="metric-box">
            <div class="metric-value">SEO</div>
            <p>Ready Structure</p>
          </div>
        </div>
        <div class="col-md-3 col-6">
          <div class="metric-box">
            <div class="metric-value">Support</div>
            <p>After Launch</p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Case Studies Section -->
  <section class="case-study-section">
    <div class="container">
      <div class="text-center mb-5">
        <h2 class="fw-bold">
          Case Studies - Our Clients' Success Stories in <?php echo $loc['location_name']; ?>
        </h2>
        <p class="lead text-muted">
          We build website solutions for service businesses, ecommerce brands,
          educators, and operational teams that need clear user journeys and dependable performance.
          These examples illustrate the kinds of digital outcomes businesses in <?php echo $loc['location_name']; ?>
          often ask us to support.
        </p>
      </div>

      <div class="row">
        <!-- Case Study 1 -->
        <div class="col-lg-6">
          <div class="case-study-card">
            <div class="d-flex align-items-center mb-3">
              <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center" style="
                    width: 80px;
                    height: 80px;
                    font-size: 24px;
                    font-weight: 700;
                  ">
                EC
              </div>
              <div class="ms-3">
                <h3 class="h5 mb-1">E-Commerce Platform</h3>
                <p class="text-muted mb-0">Online Retail Solutions</p>
              </div>
            </div>
            <table class="results-table">
              <thead>
                <tr>
                  <th>Metric</th>
                  <th>Improvement</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td>Page Load Speed</td>
                  <td><span class="badge-success">↑ 75%</span></td>
                </tr>
                <tr>
                  <td>System Uptime</td>
                  <td><span class="badge-success">99.9%</span></td>
                </tr>
                <tr>
                  <td>Transaction Processing</td>
                  <td><span class="badge-success">↑ 200%</span></td>
                </tr>
                <tr>
                  <td>Security Incidents</td>
                  <td><span class="badge-success">↓ 95%</span></td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Case Study 2 -->
        <div class="col-lg-6">
          <div class="case-study-card">
            <div class="d-flex align-items-center mb-3">
              <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center" style="
                    width: 80px;
                    height: 80px;
                    font-size: 24px;
                    font-weight: 700;
                  ">
                HC
              </div>
              <div class="ms-3">
                <h3 class="h5 mb-1">Healthcare Management System</h3>
                <p class="text-muted mb-0">Digital Health Solutions</p>
              </div>
            </div>
            <table class="results-table">
              <thead>
                <tr>
                  <th>Metric</th>
                  <th>Improvement</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td>Patient Data Processing</td>
                  <td><span class="badge-success">↑ 150%</span></td>
                </tr>
                <tr>
                  <td>Appointment Automation</td>
                  <td><span class="badge-success">90%</span></td>
                </tr>
                <tr>
                  <td>Data Security Compliance</td>
                  <td><span class="badge-success">100%</span></td>
                </tr>
                <tr>
                  <td>Staff Productivity</td>
                  <td><span class="badge-success">↑ 65%</span></td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Case Study 3 -->
        <div class="col-lg-6">
          <div class="case-study-card">
            <div class="d-flex align-items-center mb-3">
              <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center" style="
                    width: 80px;
                    height: 80px;
                    font-size: 24px;
                    font-weight: 700;
                  ">
                FT
              </div>
              <div class="ms-3">
                <h3 class="h5 mb-1">FinTech Application</h3>
                <p class="text-muted mb-0">Financial Technology Platform</p>
              </div>
            </div>
            <table class="results-table">
              <thead>
                <tr>
                  <th>Metric</th>
                  <th>Improvement</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td>Transaction Security</td>
                  <td><span class="badge-success">Bank-Grade</span></td>
                </tr>
                <tr>
                  <td>API Response Time</td>
                  <td><span class="badge-success">↓ 80%</span></td>
                </tr>
                <tr>
                  <td>User Authentication</td>
                  <td><span class="badge-success">Multi-Factor</span></td>
                </tr>
                <tr>
                  <td>Scalability</td>
                  <td><span class="badge-success">↑ 300%</span></td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Case Study 4 -->
        <div class="col-lg-6">
          <div class="case-study-card">
            <div class="d-flex align-items-center mb-3">
              <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center" style="
                    width: 80px;
                    height: 80px;
                    font-size: 24px;
                    font-weight: 700;
                  ">
                ED
              </div>
              <div class="ms-3">
                <h3 class="h5 mb-1">Education Portal</h3>
                <p class="text-muted mb-0">E-Learning Platform</p>
              </div>
            </div>
            <table class="results-table">
              <thead>
                <tr>
                  <th>Metric</th>
                  <th>Improvement</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td>Concurrent Users</td>
                  <td><span class="badge-success">10,000+</span></td>
                </tr>
                <tr>
                  <td>Video Streaming Quality</td>
                  <td><span class="badge-success">4K Ready</span></td>
                </tr>
                <tr>
                  <td>Mobile Accessibility</td>
                  <td><span class="badge-success">Cross-Platform</span></td>
                </tr>
                <tr>
                  <td>Content Delivery</td>
                  <td><span class="badge-success">↑ 120%</span></td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- How We Can Help Section -->
  <section class="how-we-help">
    <div class="container">
      <div class="text-center mb-5">
        <h2 class="fw-bold">
          How We Can Help Your <?php echo $loc['location_name']; ?> Business Grow Online
        </h2>
        <p class="lead text-muted">
          Choosing the right website development partner in <?php echo $loc['location_name']; ?> is
          crucial for your business success. Here's what sets us apart and why
          <?php echo $loc['location_name']; ?> businesses trust us with their web development needs.
        </p>
      </div>

      <div class="row">
        <div class="col-lg-4 col-md-6">
          <div class="help-card">
            <i class="fas fa-shield-alt"></i>
            <h3>Security & Compliance</h3>
            <p>
              We prioritize your website security with industry-leading
              practices. Our websites are built with enterprise-grade security
              protocols, SSL certificates, and regular security updates to
              protect your business and customer data.
            </p>
          </div>
        </div>

        <div class="col-lg-4 col-md-6">
          <div class="help-card">
            <i class="fas fa-chart-line"></i>
            <h3>Regional Project Planning</h3>
            <p>
              We plan website structure, content flow, and launch steps around
              the needs of businesses in <?php echo $loc['location_name']; ?> and nearby service areas.
            </p>
          </div>
        </div>

        <div class="col-lg-4 col-md-6">
          <div class="help-card">
            <i class="fas fa-users"></i>
            <h3>Dedicated Support Team</h3>
            <p>
              Our team supports businesses in <?php echo $loc['location_name']; ?> with launch coordination,
              updates, and ongoing maintenance planning so the website stays usable and easy to manage over time.
            </p>
          </div>
        </div>

        <div class="col-lg-4 col-md-6">
          <div class="help-card">
            <i class="fas fa-cogs"></i>
            <h3>Customized Website Solutions</h3>
            <p>
              Every <?php echo $loc['location_name']; ?> business is unique, and so are our websites. We
              take time to understand your specific requirements and create
              tailored web solutions that align with your business goals and
              budget constraints.
            </p>
          </div>
        </div>

        <div class="col-lg-4 col-md-6">
          <div class="help-card">
            <i class="fas fa-rocket"></i>
            <h3>Modern Web Technologies</h3>
            <p>
              Stay ahead of the competition with the latest web technologies.
              We use responsive design, fast loading speeds, SEO optimization,
              and modern frameworks to build scalable, future-proof websites
              for your <?php echo $loc['location_name']; ?> business.
            </p>
          </div>
        </div>

        <div class="col-lg-4 col-md-6">
          <div class="help-card">
            <i class="fas fa-handshake"></i>
            <h3>Transparent Communication</h3>
            <p>
              We believe in complete transparency. Regular progress reports,
              clear documentation, and open communication channels ensure
              you're always informed about your website development status and
              can provide feedback at any stage.
            </p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Why Choose Us Section -->
  <section class="why-choose">
    <div class="container">
      <div class="text-center mb-5">
        <h2 class="fw-bold">
          Why Choose EverythingEasy Technology for Website Development in
          <?php echo $loc['location_name']; ?>
        </h2>
        <p class="lead text-muted">
          Explore how we approach planning, delivery, and support for businesses in
          <?php echo $loc['location_name']; ?> that need a clear website roadmap.
        </p>
      </div>

      <div class="row">
        <div class="col-lg-6">
          <div class="choose-card">
            <h3 class="h5">
              <i class="fas fa-trophy me-2"></i> Local Expertise in <?php echo $loc['location_name']; ?>
            </h3>
            <p class="mb-0">
              We build service-area pages and business websites with attention
              to responsive layouts, crawlable structure, and clear contact paths for
              businesses in <?php echo $loc['location_name']; ?>.
            </p>
          </div>
        </div>

        <div class="col-lg-6">
          <div class="choose-card">
            <h3 class="h5">
              <i class="fas fa-dollar-sign me-2"></i> Affordable Website
              Development
            </h3>
            <p class="mb-0">
              We offer premium website development services at competitive
              prices in <?php echo $loc['location_name']; ?>. Our flexible pricing models and efficient
              development processes ensure you get maximum value for your
              investment without compromising on quality.
            </p>
          </div>
        </div>

        <div class="col-lg-6">
          <div class="choose-card">
            <h3 class="h5"><i class="fas fa-clock me-2"></i> On-Time Delivery</h3>
            <p class="mb-0">
              We understand the importance of deadlines for <?php echo $loc['location_name']; ?>
              businesses. Our agile methodology and experienced project
              managers ensure timely delivery of your website projects without
              sacrificing quality or functionality.
            </p>
          </div>
        </div>

        <div class="col-lg-6">
          <div class="choose-card">
            <h3 class="h5">
              <i class="fas fa-sync-alt me-2"></i> Ongoing Website Maintenance
            </h3>
            <p class="mb-0">
              Our relationship doesn't end at website launch. We provide
              comprehensive maintenance and support services to ensure your
              website continues to perform optimally and evolves with your
              <?php echo $loc['location_name']; ?> business needs.
            </p>
          </div>
        </div>

        <div class="col-lg-6">
          <div class="choose-card">
            <h3 class="h5"><i class="fas fa-star me-2"></i> Clear Project Communication</h3>
            <p class="mb-0">
              We share scopes, milestones, and update cycles clearly so your team
              knows what is being built, when reviews are needed, and how launch support works.
            </p>
          </div>
        </div>

        <div class="col-lg-6">
          <div class="choose-card">
            <h3 class="h5">
              <i class="fas fa-laptop-code me-2"></i> Modern Web Technologies
            </h3>
            <p class="mb-0">
              We work with the latest and most reliable web technologies
              including React, WordPress, PHP, HTML5, CSS3, and more. Our
              tech-agnostic approach ensures we choose the right tools for
              your specific website requirements in <?php echo $loc['location_name']; ?>.
            </p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- CTA Section -->
  <section class="boost-cta">
    <div class="container">
      <h2>Ready to Launch Your Website in <?php echo $loc['location_name']; ?>?</h2>
      <p>
        Let’s plan a website that supports your business goals in <?php echo $loc['location_name']; ?>,
        with clear scope, responsive design, and launch support from our team.
      </p>
      <a href="tel:+918630840577" class="btn btn-warning btn-lg me-3">
        <i class="fas fa-phone-alt me-2"></i>Call Us Now
      </a>
      <a href="#contact" class="btn btn-outline-light btn-lg">
        Get a Free Quote
      </a>
    </div>
  </section>

  <!-- FAQ Section -->
  <section class="faq-section">
    <div class="container">
      <div class="text-center mb-5">
        <h2 class="fw-bold">
          Website Development in <?php echo $loc['location_name']; ?>: Frequently Asked Questions
        </h2>
        <p class="lead text-muted">
          Welcome to our FAQ section, where we aim to provide answers to
          common questions about our website development services in <?php echo $loc['location_name']; ?>.
          If you have a question that's not covered here, please feel free to
          reach out to us directly.
        </p>
      </div>

      <div class="row">
        <div class="col-lg-8 mx-auto">
          <div class="faq-item" onclick="toggleFaq(this)">
            <p class="faq-question">
              How much does website development cost in <?php echo $loc['location_name']; ?>?
              <i class="fas fa-chevron-down"></i>
            </p>
            <div class="faq-answer">
              <p>
                The cost of website development in <?php echo $loc['location_name']; ?> varies depending
                on project scope, complexity, features, and design
                requirements. We offer flexible pricing models from basic
                business websites to advanced e-commerce platforms. After
                understanding your requirements, we provide a detailed quote
                with transparent pricing and no hidden costs.
              </p>
            </div>
          </div>

          <div class="faq-item" onclick="toggleFaq(this)">
            <p class="faq-question">
              How long does it take to build a website in <?php echo $loc['location_name']; ?>?
              <i class="fas fa-chevron-down"></i>
            </p>
            <div class="faq-answer">
              <p>
                Website development timelines depend on complexity and
                requirements. A simple business website might take 2-4 weeks,
                while e-commerce or custom applications can take 6-12 weeks.
                We use agile methodology for iterative delivery, ensuring you
                see progress throughout the development cycle. We work closely
                with <?php echo $loc['location_name']; ?> businesses to meet their launch deadlines.
              </p>
            </div>
          </div>

          <div class="faq-item" onclick="toggleFaq(this)">
            <p class="faq-question">
              What technologies do you use for website development?
              <i class="fas fa-chevron-down"></i>
            </p>
            <div class="faq-answer">
              <p>
                We work with a wide range of modern web technologies including
                WordPress, React, HTML5, CSS3, JavaScript, PHP, and responsive
                frameworks like Bootstrap. We also specialize in e-commerce
                platforms like WooCommerce and Shopify. We choose technologies
                based on your specific needs and budget in <?php echo $loc['location_name']; ?>.
              </p>
            </div>
          </div>

          <div class="faq-item" onclick="toggleFaq(this)">
            <p class="faq-question">
              Do you provide ongoing support after website launch?
              <i class="fas fa-chevron-down"></i>
            </p>
            <div class="faq-answer">
              <p>
                Yes! We offer comprehensive post-launch support and
                maintenance services for all our <?php echo $loc['location_name']; ?> clients. This
                includes bug fixes, security updates, content updates,
                performance optimization, and scheduled technical support. We
                believe in building long-term partnerships with <?php echo $loc['location_name']; ?>
                businesses.
              </p>
            </div>
          </div>

          <div class="faq-item" onclick="toggleFaq(this)">
            <p class="faq-question">
              Will my website be mobile-friendly and SEO optimized?
              <i class="fas fa-chevron-down"></i>
            </p>
            <div class="faq-answer">
              <p>
                Absolutely! All our websites are fully responsive and
                mobile-friendly, working perfectly on all devices. We also
                include basic SEO optimization (meta tags, structured data,
                fast loading, mobile optimization) to help your <?php echo $loc['location_name']; ?>
                business rank better in search engines.
              </p>
            </div>
          </div>

          <div class="faq-item" onclick="toggleFaq(this)">
            <p class="faq-question">
              How do you ensure website security?
              <i class="fas fa-chevron-down"></i>
            </p>
            <div class="faq-answer">
              <p>
                Security is our top priority for all <?php echo $loc['location_name']; ?> clients. We
                implement SSL certificates, secure hosting, regular backups,
                security plugins, firewall protection, and regular security
                updates. All our websites follow industry-standard security
                practices to protect your business and customer data.
              </p>
            </div>
          </div>

          <div class="faq-item" onclick="toggleFaq(this)">
            <p class="faq-question">
              Do you work with small businesses in <?php echo $loc['location_name']; ?>?
              <i class="fas fa-chevron-down"></i>
            </p>
            <div class="faq-answer">
              <p>
                Yes! We work with businesses of all sizes in <?php echo $loc['location_name']; ?> – from
                small local shops to large enterprises. For small businesses,
                we offer affordable starter websites, scalable solutions, and
                cost-effective packages. We understand the unique needs of
                <?php echo $loc['location_name']; ?>'s local business community.
              </p>
            </div>
          </div>

          <div class="faq-item" onclick="toggleFaq(this)">
            <p class="faq-question">
              What is your website development process?
              <i class="fas fa-chevron-down"></i>
            </p>
            <div class="faq-answer">
              <p>
                We follow a clear process: Consultation & Planning → Design &
                Wireframing → Development → Content Integration → Testing & QA
                → Launch → Training & Support. You'll have regular updates and
                opportunities for feedback throughout. We use project
                management tools to keep <?php echo $loc['location_name']; ?> clients informed at every
                stage.
              </p>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Specialized Services Section -->
  <section class="specialized-services">
    <div class="container">
      <div class="text-center mb-5">
        <h2 class="fw-bold">
          Our Specialized Website Development Services in <?php echo $loc['location_name']; ?>
        </h2>
        <p class="lead text-muted">
          Comprehensive web solutions tailored to <?php echo $loc['location_name']; ?> businesses
        </p>
      </div>

      <div class="service-grid">
        <a href="/services#web-development" class="service-card-item">
          <i class="fas fa-laptop-code"></i>
          <p class="service-card-title">Web Development Services</p>
        </a>

        <a href="/services#mobile-apps" class="service-card-item">
          <i class="fas fa-mobile-alt"></i>
          <p class="service-card-title">Mobile App Development</p>
        </a>

        <a href="/services#cloud" class="service-card-item">
          <i class="fas fa-cloud"></i>
          <p class="service-card-title">Cloud Solutions</p>
        </a>

        <a href="/services#ecommerce" class="service-card-item">
          <i class="fas fa-shopping-cart"></i>
          <p class="service-card-title">E-Commerce Development</p>
        </a>

        <a href="/services#ai" class="service-card-item">
          <i class="fas fa-brain"></i>
          <p class="service-card-title">AI & Machine Learning</p>
        </a>

        <a href="/services#devops" class="service-card-item">
          <i class="fas fa-server"></i>
          <p class="service-card-title">DevOps Services</p>
        </a>

        <a href="/services#cybersecurity" class="service-card-item">
          <i class="fas fa-shield-alt"></i>
          <p class="service-card-title">Cybersecurity Solutions</p>
        </a>

        <a href="/services#ui-ux" class="service-card-item">
          <i class="fas fa-paint-brush"></i>
          <p class="service-card-title">UI/UX Design</p>
        </a>

        <a href="/services#database" class="service-card-item">
          <i class="fas fa-database"></i>
          <p class="service-card-title">Database Management</p>
        </a>

        <a href="/services#api" class="service-card-item">
          <i class="fas fa-plug"></i>
          <p class="service-card-title">API Development</p>
        </a>

        <a href="/services#blockchain" class="service-card-item">
          <i class="fas fa-link"></i>
          <p class="service-card-title">Blockchain Solutions</p>
        </a>

        <a href="/services#iot" class="service-card-item">
          <i class="fas fa-microchip"></i>
          <p class="service-card-title">IoT Development</p>
        </a>

        <a href="/services#consulting" class="service-card-item">
          <i class="fas fa-comments"></i>
          <p class="service-card-title">IT Consulting</p>
        </a>

        <a href="/services#qa" class="service-card-item">
          <i class="fas fa-check-double"></i>
          <p class="service-card-title">QA & Testing Services</p>
        </a>

        <a href="/services#maintenance" class="service-card-item">
          <i class="fas fa-tools"></i>
          <p class="service-card-title">Maintenance & Support</p>
        </a>

        <a href="/services#digital-transformation" class="service-card-item">
          <i class="fas fa-chart-line"></i>
          <p class="service-card-title">Digital Transformation</p>
        </a>
      </div>
    </div>
  </section>

  <!-- Why Choose Section - Detailed -->
  <section class="py-5 bg-white">
    <div class="container">
      <div class="text-center mb-5">
        <h2 class="fw-bold">
          Website Development Company in <?php echo $loc['location_name']; ?>: Why Choose EverythingEasy Technology?
        </h2>
      </div>

      <div class="mb-5">
        <p class="lead" style="line-height: 1.9; color: #6c757d">
          Web development plays an important role in enhancing one's visibility or online presence. In that case,
          finding the most appropriate website development company in <?php echo $loc['location_name']; ?> can either
          make or break your business.
          This is what we at EverythingEasy Technology proudly do: we dive into the intricacies of web development and
          how it avails the growth of your business.
        </p>

        <p style="line-height: 1.9; color: #6c757d">
          Consequently, we intend to develop processes with specific characteristics of each client company as a
          <strong> website development company in <?php echo $loc['location_name']; ?>.</strong> Our people have both
          the technical know-how and the
          imagination required to make your site perform at the top of the search engine result pages. Driving organic
          traffic, enhancing visibility, and most especially turning the clicks into repeat customers, has been the core
          objective for many years of practice.

        </p>

        <p style="line-height: 1.9; color: #6c757d">
          What makes us different, however, is how we approach this differently: we pursue transparency and strive to
          provide results that are quantifiable. EverythingEasy Technology applies the most recent analytics and
          technologies to offer screenshots of analysis and implementable roadmaps. Services are offered to all kinds of
          businesses: whether just coming up or fully functional, we provide services to different types of businesses.
        </p>

        <p style="line-height: 1.9; color: #6c757d">
          Whether it's responsive design, e-commerce development, or custom web applications, we take a holistic
          approach towards each of these strategies to ensure long-term success for your brand. Try EverythingEasy
          Technology, a reliable <strong> website development company in <?php echo $loc['location_name']; ?> </strong>,
          and watch your business grow.

        </p>
      </div>

      <div class="mb-5">
        <h3 class="fw-bold mb-4">
          Choosing a Website Development Partner in <?php echo $loc['location_name']; ?>
        </h3>

        <p style="line-height: 1.9; color: #6c757d">
          When comparing website development providers for <?php echo $loc['location_name']; ?>,
          it helps to look for clear delivery scope, practical technical choices, and a process that matches
          your business goals instead of generic promises.
        </p>

        <p style="line-height: 1.9; color: #6c757d">
          Our work can include responsive website builds, ecommerce features, CMS setup, and conversion-focused
          page planning for businesses targeting customers in <?php echo $loc['location_name']; ?> and nearby areas.
        </p>

        <p style="line-height: 1.9; color: #6c757d">
          That service-area approach helps align internal links, content sections, and enquiry paths with
          the local searches your customers already use.
        </p>
      </div>

      <div class="mb-5">
        <h3 class="fw-bold mb-4">
          Website Delivery Priorities for Businesses in <?php echo $loc['location_name']; ?>
        </h3>

        <p style="line-height: 1.9; color: #6c757d">
          A useful business website needs more than a homepage and contact form. Teams serving
          <?php echo $loc['location_name']; ?> usually need fast-loading layouts, mobile-friendly pages,
          service copy that answers local intent, and a structure that is easy to update after launch.

        </p>

        <p style="line-height: 1.9; color: #6c757d">
          We focus on those fundamentals by planning site speed, mobile responsiveness, CMS flexibility,
          and search-friendly page structure around the needs of businesses that want to reach customers
          in and around <?php echo $loc['location_name']; ?>.
        </p>
      </div>

      <div class="mb-5">
        <h3 class="fw-bold mb-4">
          Website Development Support for <?php echo $loc['location_name']; ?> Service Areas
        </h3>

        <p style="line-height: 1.9; color: #6c757d">
          We support website development projects targeting <?php echo $loc['location_name']; ?> with planning,
          design, implementation, and refinement work that is built around enquiries, usability, and maintainability.
        </p>

        <p style="line-height: 1.9; color: #6c757d">
          Typical delivery areas include responsive design, modern CMS builds, ecommerce setup,
          structured service pages, and technical improvements that help visitors understand what you offer
          and move toward contact or quote actions.
        </p>

        <p style="line-height: 1.9; color: #6c757d">
          The goal is a website that supports real sales conversations and can keep improving after launch
          without depending on a full rebuild every time the business grows.
        </p>
      </div>

      <div class="mb-5">
        <h3 class="fw-bold mb-4">
          Why Businesses in <?php echo $loc['location_name']; ?> Work With EverythingEasy Technology
        </h3>

        <p style="line-height: 1.9; color: #6c757d">
          Choosing a website development partner for <?php echo $loc['location_name']; ?> means balancing
          usability, maintainability, and search visibility. We focus on practical build decisions,
          clear project communication, and launch support that businesses can actually use.
        </p>

        <h3 class="fw-bold mt-4 mb-3 h5" style="color: #1e3c72">
          Benefits of a Service-Area Focus in <?php echo $loc['location_name']; ?>
        </h3>

        <p style="line-height: 1.9; color: #6c757d">
          A service-area approach helps us structure calls to action, internal links, and page content around the
          places your customers already search for. That keeps the website useful for local discovery without claiming
          a staffed office in every targeted area.

        </p>
      </div>

      <div class="mb-5">
        <h3 class="fw-bold mb-4">
          Why Developing Websites Locally Matters for Businesses in <?php echo $loc['location_name']; ?>
        </h3>

        <p style="line-height: 1.9; color: #6c757d">
          Having a full-fledged online presence is a must for any <?php echo $loc['location_name']; ?>-based company in
          today's digitized economy. The whole concept of local website development actually denotes the creation of
          websites that are optimized for the local market of <?php echo $loc['location_name']; ?>, hence assuring
          better targeting and higher conversion rates from the local customers.
        </p>

        <h3 class="fw-bold mt-4 mb-3 h5" style="color: #1e3c72">
          Recognizing the Need for Professional Website Development in <?php echo $loc['location_name']; ?>
        </h3>

        <p style="line-height: 1.9; color: #6c757d">
          <strong>Professional website development in <?php echo $loc['location_name']; ?></strong> refers to creating
          a site for representing your business effectively in the local market. Location-based optimization helps in
          making it easier for companies operating in <?php echo $loc['location_name']; ?> to appear in relevant local
          service searches and guide visitors toward enquiry or contact actions.
        </p>

        <p style="line-height: 1.9; color: #6c757d">
          This means that with modern web development strategies, your business is going to be better placed in local
          searches and found much more quickly by customers. Emphasizing responsive design, fast loading speeds, mobile
          optimization, and user-friendly interfaces will definitely leave a mark on the local audience.
        </p>
      </div>

      <div class="mb-5">
        <h3 class="fw-bold mb-4">
          Important Website Development Services for <?php echo $loc['location_name']; ?> Businesses
        </h3>

        <p style="line-height: 1.9; color: #6c757d">
          During recent years, more businesses in <?php echo $loc['location_name']; ?> have come to understand the
          importance of having professional website development. Primary services include custom website design,
          e-commerce development, content management systems, and mobile app integrations. Rich in content, modern in
          design, and technically optimized to provide a better user experience.
          By emphasizing these aspects, you will ensure that your business ranks at the top of the search results, which
          would further be helpful in increasing customer engagement, online sales, and brand recognition in
          <?php echo $loc['location_name']; ?>.
        </p>

        <p style="line-height: 1.9; color: #6c757d">
          Website Development Companies in <?php echo $loc['location_name']; ?>: What Sets Us Apart
          There are numerous website development firms around me, but Everything Easy stands out due to the fact that we
          don't just build a website; we craft digital experiences. We aim to create long-term strategies that achieve
          success. Our professionals work from planning and design through development and optimization to make sure
          that your website delivers results.
        </p>
      </div>

      <div class="mb-5">
        <h3 class="fw-bold mb-4">
          Finding Website Development Services Near Me
        </h3>

        <p style="line-height: 1.9; color: #6c757d">
          If you are comparing website development options near <?php echo $loc['location_name']; ?>,
          focus on whether the team can explain scope clearly, show relevant delivery experience,
          and support launch, maintenance, and future updates without overpromising.
        </p>
      </div>

    </div>
  </section>

  <?php if (!empty($stateServiceLinks)) { ?>
    <section class="py-5 bg-light">
      <div class="container">
        <div class="row mb-5">
          <div class="col-lg-8">
            <span class="badge bg-primary-subtle text-primary px-3 py-2 mb-3">State-Wise Service Coverage</span>
            <h2 class="fw-bold mb-3">
              We Provide Website Development Services Across <?php echo eeFrontEscape($state); ?>
            </h2>
            <p class="lead text-muted mb-0">
              In <?php echo eeFrontEscape($state); ?>, we also provide website development services in the locations
              listed below. Explore these internal pages for stronger interlinking and better regional service coverage.
            </p>
          </div>
        </div>

        <div class="row g-4">
          <?php foreach ($stateServiceLinks as $stateLocation) {
            $stateLocationTitle = trim((string) $stateLocation['meta_title']) !== ''
              ? trim((string) $stateLocation['meta_title'])
              : 'Website Development Company in ' . $stateLocation['location_name'];
          ?>
            <div class="col-xl-3 col-lg-4 col-md-6">
              <div class="state-service-card h-100 p-4">
                <div class="d-flex align-items-center justify-content-between mb-3">
                  <span class="badge bg-light text-primary border">
                    <?php echo eeFrontEscape($stateLocation['city_name']); ?>
                  </span>
                  <span class="small text-muted"><?php echo eeFrontEscape($state); ?></span>
                </div>
                <h3 class="fw-bold mb-3 h5">
                  <a class="state-service-link" href="/it-services/<?php echo rawurlencode($stateLocation['slug']); ?>">
                    <i class="fas fa-location-arrow text-success me-2"></i><?php echo eeFrontEscape($stateLocationTitle); ?>
                  </a>
                </h3>
                <p class="text-muted mb-0"><?php echo eeFrontEscape($stateLocation['location_name']); ?></p>
              </div>
            </div>
          <?php } ?>
        </div>
      </div>
    </section>
  <?php } ?>

  <!-- Contact CTA Section -->
  <section class="py-5 bg-light" id="contact">
    <div class="container">
      <div class="row align-items-center">
        <div class="col-lg-8">
          <h3 class="fw-bold mb-3">
            Ready to Start Your Website Project in <?php echo $loc['location_name']; ?>?
          </h3>
          <p class="lead text-muted mb-lg-0">
            Let's discuss how we can help transform your <?php echo $loc['location_name']; ?> business
            with an innovative website. Contact us today for a free
            consultation and quote.
          </p>
        </div>
        <div class="col-lg-4 text-lg-end">
          <a href="/contact" class="btn btn-primary btn-lg">
            <i class="fas fa-envelope me-2"></i>Contact Us Now
          </a>
        </div>
      </div>
    </div>
  </section>

  <!-- Footer Container -->
  <?php require_once __DIR__ . '/footer.php'; ?>



  <!-- Bootstrap JS -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/js/bootstrap.bundle.min.js"></script>

  <!-- FAQ Toggle Script -->
  <script>
    function toggleFaq(element) {
      element.classList.toggle("active");
    }

    // Smooth scrolling for anchor links
    document.querySelectorAll('a[href^="#"]').forEach((anchor) => {
      anchor.addEventListener("click", function (e) {
        e.preventDefault();
        const target = document.querySelector(this.getAttribute("href"));
        if (target) {
          target.scrollIntoView({
            behavior: "smooth",
            block: "start",
          });
        }
      });
    });

    // Add animation on scroll
    const observerOptions = {
      threshold: 0.1,
      rootMargin: "0px 0px -50px 0px",
    };

    const observer = new IntersectionObserver(function (entries) {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.style.opacity = "1";
          entry.target.style.transform = "translateY(0)";
        }
      });
    }, observerOptions);

    document
      .querySelectorAll(".case-study-card, .help-card, .choose-card")
      .forEach((el) => {
        el.style.opacity = "0";
        el.style.transform = "translateY(20px)";
        el.style.transition = "opacity 0.6s ease, transform 0.6s ease";
        observer.observe(el);
      });
  </script>

  <!-- Quote Form Handler -->
  <script>
    // Function to submit quote form
    function submitQuoteForm(formId, resultId) {
      const form = document.getElementById(formId);
      const formResult = document.getElementById(resultId);

      // Check if form exists before adding event listener
      if (!form) {
        console.warn(`Form with ID "${formId}" not found`);
        return;
      }

      form.addEventListener("submit", function (e) {
        e.preventDefault();

        // Get form data
        const formData = new FormData(this);

        // Split name into firstName and lastName
        const fullName = formData.get("name").trim().split(" ");
        const firstName = fullName[0];
        const lastName = fullName.slice(1).join(" ") || firstName;

        // Prepare data for API
        const data = {
          firstName: firstName,
          lastName: lastName,
          email: formData.get("email"),
          phone: formData.get("phone"),
          service: formData.get("service"),
          message:
            formData.get("message") || "Quick quote request from homepage",
        };

        // Show loading state
        const submitBtn = this.querySelector('button[type="submit"]');
        const originalText = submitBtn.innerHTML;
        submitBtn.innerHTML =
          '<i class="fas fa-spinner fa-spin me-2"></i>Sending...';
        submitBtn.disabled = true;

        // Show instant confirmation for better UX while email processing continues.
        if (formResult) {
          formResult.className = "mt-2 alert alert-success";
          formResult.innerHTML =
            '<i class="fas fa-check-circle me-2"></i>Thank you! Your request has been submitted successfully.';
          formResult.classList.remove("d-none");
        }

        // Reset form and button immediately so users are not blocked by mail send time.
        form.reset();
        form.classList.remove("was-validated");
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;

        // Submit via AJAX
        fetch("https://everythingeasy.in/backend/submit-quote.php", {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
          },
          body: JSON.stringify(data),
        })
          .then((response) => response.json())
          .then((result) => {
            if (!result.success) {
              // Show error message
              if (formResult) {
                formResult.className = "mt-2 alert alert-danger";
                formResult.innerHTML =
                  '<i class="fas fa-exclamation-circle me-2"></i>' +
                  (result.message || "Unable to process your request. Please try again.");
                formResult.classList.remove("d-none");
              }

              // Hide message after 5 seconds
              setTimeout(() => {
                if (formResult) {
                  formResult.classList.add("d-none");
                }
              }, 5000);
            }
          })
          .catch((error) => {
            console.error("Error:", error);

            // Show error message
            if (formResult) {
              formResult.className = "mt-2 alert alert-danger";
              formResult.innerHTML =
                '<i class="fas fa-exclamation-circle me-2"></i>An error occurred. Please try again later.';
              formResult.classList.remove("d-none");
            }

            // Hide message after 5 seconds
            setTimeout(() => {
              if (formResult) {
                formResult.classList.add("d-none");
              }
            }, 5000);
          });
      });
    }

    // Initialize form when DOM is loaded
    document.addEventListener("DOMContentLoaded", function () {
      submitQuoteForm("heroQuoteForm", "heroFormResult");
    });
  </script>
</body>

</html>
