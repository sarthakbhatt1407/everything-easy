<?php
$locationId = isset($_GET['id']) ? max(0, intval($_GET['id'])) : 0;
$requestedDataset = isset($_GET['dataset']) ? trim((string) $_GET['dataset']) : 'india';
$editorPageConfigs = [
    'india' => [
        'document_title' => 'India Location Editor - Admin Dashboard',
        'breadcrumb_label' => 'India Locations',
        'back_url' => 'locations-management.php',
        'back_label' => 'Back to India Locations',
        'api_url' => '../api/locations-api.php',
        'default_country' => 'India',
        'table_name' => 'locations',
        'area_served_placeholder' => 'e.g. Dehradun, Uttarakhand, North India',
        'empty_state_copy' => 'Open this page from the India Locations table to edit a specific location record.',
    ],
    'other-countries' => [
        'document_title' => 'Other Countries Location Editor - Admin Dashboard',
        'breadcrumb_label' => 'Other Countries Locations',
        'back_url' => 'other-countries.php',
        'back_label' => 'Back to Other Countries',
        'api_url' => '../api/other-country-locations-api.php',
        'default_country' => 'United States',
        'table_name' => 'other_country_locations',
        'area_served_placeholder' => 'e.g. Los Angeles, California, United States',
        'empty_state_copy' => 'Open this page from the Other Countries Locations table to edit a specific location record.',
    ],
];

$editorDataset = array_key_exists($requestedDataset, $editorPageConfigs) ? $requestedDataset : 'india';
$editorPageConfig = $editorPageConfigs[$editorDataset];

if (!function_exists('eeAdminEscape')) {
    function eeAdminEscape($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

$locationEditorScriptConfig = [
    'apiUrl' => $editorPageConfig['api_url'],
    'defaultCountry' => $editorPageConfig['default_country'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo eeAdminEscape($editorPageConfig['document_title']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="admin-style.css">
    <link rel="stylesheet" href="location-editor.css">

    <script>
        window.LOCATION_EDITOR_ID = <?php echo json_encode($locationId); ?>;
        window.LOCATION_EDITOR_CONFIG = <?php echo json_encode($locationEditorScriptConfig, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;

        (function guardAdminSession() {
            const SESSION_KEY = 'admin_logged_in';
            const SESSION_TIMESTAMP = 'admin_login_time';
            const isLoggedIn = sessionStorage.getItem(SESSION_KEY) === 'true';

            if (!isLoggedIn) {
                sessionStorage.removeItem(SESSION_KEY);
                sessionStorage.removeItem(SESSION_TIMESTAMP);
                window.location.replace('login.html');
                return;
            }

            const loginTime = Number(sessionStorage.getItem(SESSION_TIMESTAMP));
            const elapsedMs = Date.now() - loginTime;
            const maxDurationMs = 24 * 60 * 60 * 1000;

            if (!Number.isFinite(loginTime) || loginTime <= 0 || elapsedMs < 0 || elapsedMs >= maxDurationMs) {
                sessionStorage.removeItem(SESSION_KEY);
                sessionStorage.removeItem(SESSION_TIMESTAMP);
                alert('Your session has expired. Please login again.');
                window.location.replace('login.html');
            }
        })();
    </script>
</head>
<body>
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <h3><i class="fas fa-home"></i> EverythingEasy</h3>
            <p class="text-muted small">Admin Panel</p>
        </div>
        <ul class="sidebar-menu">
            <li>
                <a href="dashboard.html">
                    <i class="fas fa-clipboard-list"></i>
                    <span>Quote Requests</span>
                </a>
            </li>
            <li>
                <a href="blog-management.php">
                    <i class="fas fa-blog"></i>
                    <span>Blog Posts</span>
                </a>
            </li>
            <li>
                <a href="applications-management.php">
                    <i class="fas fa-file-alt"></i>
                    <span>Job Applications</span>
                </a>
            </li>
            <li class="sidebar-menu-group active">
                <div class="sidebar-group-label">
                    <i class="fas fa-map-marker-alt"></i>
                    <span>Locations</span>
                </div>
                <ul class="sidebar-submenu">
                    <li<?php echo $editorDataset === 'india' ? ' class="active"' : ''; ?>>
                        <a href="locations-management.php">
                            <span>India</span>
                        </a>
                    </li>
                    <li<?php echo $editorDataset === 'other-countries' ? ' class="active"' : ''; ?>>
                        <a href="other-countries.php">
                            <span>Other Countries</span>
                        </a>
                    </li>
                </ul>
            </li>
            <li>
                <a href="#" data-bs-toggle="modal" data-bs-target="#logoutModal">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Logout</span>
                </a>
            </li>
        </ul>
    </div>

    <div class="main-content">
        <nav class="topnav">
            <div class="topnav-left">
                <button class="toggle-btn" id="toggleSidebar" type="button" aria-label="Toggle navigation">
                    <i class="fas fa-bars"></i>
                </button>
                <h4 class="page-title"><?php echo eeAdminEscape($editorPageConfig['breadcrumb_label']); ?> Editor</h4>
            </div>
            <div class="topnav-right">
                <div class="admin-profile">
                    <img src="../images/logo.jpg" alt="EverythingEasy Logo" class="admin-avatar">
                    <span>Admin</span>
                </div>
                <button class="btn btn-sm btn-outline-danger ms-3" type="button" data-bs-toggle="modal" data-bs-target="#logoutModal" title="Logout">
                    <i class="fas fa-sign-out-alt"></i>
                </button>
            </div>
        </nav>

        <div class="dashboard-container location-editor-dashboard">
            <div id="editorAlert" class="alert d-none" role="alert"></div>

            <section class="content-card editor-hero">
                <div class="editor-hero-content">
                    <div>
                        <div class="editor-breadcrumbs">
                            <a href="<?php echo eeAdminEscape($editorPageConfig['back_url']); ?>"><?php echo eeAdminEscape($editorPageConfig['breadcrumb_label']); ?></a>
                            <span>/</span>
                            <span>Full Editor</span>
                        </div>
                        <h1 class="editor-page-title" id="editorPageTitle">Edit Location</h1>
                        <p class="editor-page-subtitle">Update every location page attribute from the <code><?php echo eeAdminEscape($editorPageConfig['table_name']); ?></code> table in one place.</p>
                        <div class="editor-page-meta">
                            <span class="editor-meta-chip"><i class="fas fa-hashtag"></i><span id="editorRecordId">Record #--</span></span>
                            <span class="editor-meta-chip"><i class="fas fa-link"></i><code id="editorSlugPreview">-</code></span>
                        </div>
                    </div>
                    <div class="editor-hero-actions">
                        <a href="<?php echo eeAdminEscape($editorPageConfig['back_url']); ?>" class="btn btn-outline-primary">
                            <i class="fas fa-arrow-left me-2"></i><?php echo eeAdminEscape($editorPageConfig['back_label']); ?>
                        </a>
                        <button class="btn btn-primary" type="submit" form="locationEditorForm" data-save-location-button>
                            <i class="fas fa-save me-2"></i>Save Changes
                        </button>
                    </div>
                </div>
            </section>

            <div id="editorMissingState" class="content-card editor-empty-state d-none">
                <div class="table-state">
                    <div class="table-state-icon error-state-icon">
                        <i class="fas fa-map-location-dot"></i>
                    </div>
                    <h6>No location selected</h6>
                    <p><?php echo eeAdminEscape($editorPageConfig['empty_state_copy']); ?></p>
                    <a href="<?php echo eeAdminEscape($editorPageConfig['back_url']); ?>" class="btn btn-outline-primary">Go Back</a>
                </div>
            </div>

            <form id="locationEditorForm" class="d-none" novalidate>
                <div class="row g-4">
                    <div class="col-xl-8">
                        <section class="content-card editor-section">
                            <div class="editor-section-header">
                                <h5><i class="fas fa-map-marker-alt me-2"></i>Basic Information</h5>
                                <p>Primary location details, slug, address data, and service coverage.</p>
                            </div>
                            <div class="editor-section-body">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label" for="locationNameInput">Location Name *</label>
                                        <input class="form-control" id="locationNameInput" type="text" required>
                                        <div class="invalid-feedback">Please enter the location name.</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="slugInput">Slug *</label>
                                        <div class="input-group">
                                            <input class="form-control" id="slugInput" type="text" required>
                                            <button class="btn btn-outline-primary" type="button" id="generateSlugBtn">Generate</button>
                                        </div>
                                        <div class="form-text">You can edit this manually or regenerate it from the location name.</div>
                                        <div class="invalid-feedback">Please enter the slug.</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="cityNameInput">City *</label>
                                        <input class="form-control" id="cityNameInput" type="text" required>
                                        <div class="invalid-feedback">Please enter the city.</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="stateInput">State *</label>
                                        <input class="form-control" id="stateInput" type="text" required>
                                        <div class="invalid-feedback">Please enter the state.</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="countryInput">Country *</label>
                                        <input class="form-control" id="countryInput" type="text" required>
                                        <div class="invalid-feedback">Please enter the country.</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="postalCodeInput">Postal Code</label>
                                        <input class="form-control" id="postalCodeInput" type="text">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="latitudeInput">Latitude</label>
                                        <input class="form-control" id="latitudeInput" type="number" step="0.00000001">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="longitudeInput">Longitude</label>
                                        <input class="form-control" id="longitudeInput" type="number" step="0.00000001">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="serviceTypeInput">Service Type</label>
                                        <select class="form-select" id="serviceTypeInput">
                                            <option value="">Both (Web & App)</option>
                                            <option value="website">Website Development</option>
                                            <option value="application">Application Development</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="areaServedInput">Area Served</label>
                                        <input class="form-control" id="areaServedInput" type="text" placeholder="<?php echo eeAdminEscape($editorPageConfig['area_served_placeholder']); ?>">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="shortDescriptionInput">Short Description</label>
                                        <textarea class="form-control" id="shortDescriptionInput" rows="4"></textarea>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section class="content-card editor-section">
                            <div class="editor-section-header">
                                <h5><i class="fas fa-magnifying-glass me-2"></i>SEO & Page Content</h5>
                                <p>Search metadata, page titles, and the full location page content.</p>
                            </div>
                            <div class="editor-section-body">
                                <div class="row g-3">
                                    <div class="col-12">
                                        <label class="form-label" for="metaTitleInput">Meta Title</label>
                                        <input class="form-control" id="metaTitleInput" type="text" maxlength="255">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="metaDescriptionInput">Meta Description</label>
                                        <textarea class="form-control" id="metaDescriptionInput" rows="4"></textarea>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="metaKeywordInput">Meta Keywords</label>
                                        <textarea class="form-control" id="metaKeywordInput" rows="3" placeholder="keyword 1, keyword 2, keyword 3"></textarea>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="h1TitleInput">H1 Title</label>
                                        <input class="form-control" id="h1TitleInput" type="text">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="pageTitleInput">Page Title</label>
                                        <input class="form-control" id="pageTitleInput" type="text">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="canonicalUrlInput">Canonical URL</label>
                                        <input class="form-control" id="canonicalUrlInput" type="url" placeholder="https://example.com/location-page">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="contentInput">Page Content</label>
                                        <textarea class="form-control code-friendly-textarea" id="contentInput" rows="16" placeholder="Full page content or HTML for the location page"></textarea>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section class="content-card editor-section">
                            <div class="editor-section-header">
                                <h5><i class="fas fa-code me-2"></i>Structured Data & FAQs</h5>
                                <p>Schema and FAQ blocks stored against this location page.</p>
                            </div>
                            <div class="editor-section-body">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label" for="schemaTypeInput">Schema Type</label>
                                        <input class="form-control" id="schemaTypeInput" type="text" placeholder="e.g. LocalBusiness">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="schemaJsonInput">Schema JSON</label>
                                        <textarea class="form-control code-friendly-textarea" id="schemaJsonInput" rows="10" placeholder='{"@context":"https://schema.org"}'></textarea>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="faqJsonInput">FAQ JSON</label>
                                        <textarea class="form-control code-friendly-textarea" id="faqJsonInput" rows="10" placeholder='[{"question":"...","answer":"..."}]'></textarea>
                                    </div>
                                </div>
                            </div>
                        </section>
                    </div>

                    <div class="col-xl-4">
                        <section class="content-card editor-section">
                            <div class="editor-section-header">
                                <h5><i class="fas fa-rocket me-2"></i>Publishing Settings</h5>
                                <p>Status, crawl directives, and sitemap-related values.</p>
                            </div>
                            <div class="editor-section-body">
                                <div class="row g-3">
                                    <div class="col-12">
                                        <label class="form-label" for="statusInput">Status</label>
                                        <select class="form-select" id="statusInput">
                                            <option value="1">Active</option>
                                            <option value="0">Inactive</option>
                                        </select>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="robotsInput">Robots</label>
                                        <select class="form-select" id="robotsInput">
                                            <option value="index, follow">index, follow</option>
                                            <option value="noindex, follow">noindex, follow</option>
                                            <option value="index, nofollow">index, nofollow</option>
                                            <option value="noindex, nofollow">noindex, nofollow</option>
                                        </select>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="changefreqInput">Change Frequency</label>
                                        <select class="form-select" id="changefreqInput">
                                            <option value="always">always</option>
                                            <option value="hourly">hourly</option>
                                            <option value="daily">daily</option>
                                            <option value="weekly">weekly</option>
                                            <option value="monthly">monthly</option>
                                            <option value="yearly">yearly</option>
                                            <option value="never">never</option>
                                        </select>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="priorityInput">Priority</label>
                                        <input class="form-control" id="priorityInput" type="number" min="0" max="1" step="0.1">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="lastmodInput">Last Modified</label>
                                        <input class="form-control" id="lastmodInput" type="datetime-local">
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section class="content-card editor-section">
                            <div class="editor-section-header">
                                <h5><i class="fas fa-image me-2"></i>Media & Open Graph</h5>
                                <p>Social metadata and image paths used by the location page.</p>
                            </div>
                            <div class="editor-section-body">
                                <div class="row g-3">
                                    <div class="col-12">
                                        <label class="form-label" for="ogTitleInput">OG Title</label>
                                        <input class="form-control" id="ogTitleInput" type="text">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="ogDescriptionInput">OG Description</label>
                                        <textarea class="form-control" id="ogDescriptionInput" rows="3"></textarea>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="ogImageInput">OG Image</label>
                                        <input class="form-control" id="ogImageInput" type="text" placeholder="uploads/location/og-image.jpg">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="imageInput">Primary Image</label>
                                        <input class="form-control" id="imageInput" type="text" placeholder="uploads/location/main-image.jpg">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="imageAltInput">Image Alt</label>
                                        <input class="form-control" id="imageAltInput" type="text">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="bannerImageInput">Banner Image</label>
                                        <input class="form-control" id="bannerImageInput" type="text" placeholder="uploads/location/banner-image.jpg">
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section class="content-card editor-section">
                            <div class="editor-section-header">
                                <h5><i class="fas fa-star me-2"></i>Reviews & Record Info</h5>
                                <p>Ratings plus read-only metadata for this location record.</p>
                            </div>
                            <div class="editor-section-body">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label" for="reviewRatingInput">Review Rating</label>
                                        <input class="form-control" id="reviewRatingInput" type="number" min="0" max="5" step="0.1">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="reviewCountInput">Review Count</label>
                                        <input class="form-control" id="reviewCountInput" type="number" min="0" step="1">
                                    </div>
                                </div>

                                <div class="editor-record-meta">
                                    <div class="editor-record-item">
                                        <span class="editor-record-label">Record ID</span>
                                        <strong id="recordIdValue">--</strong>
                                    </div>
                                    <div class="editor-record-item">
                                        <span class="editor-record-label">Created</span>
                                        <strong id="createdAtValue">--</strong>
                                    </div>
                                    <div class="editor-record-item">
                                        <span class="editor-record-label">Updated</span>
                                        <strong id="updatedAtValue">--</strong>
                                    </div>
                                </div>
                            </div>
                        </section>
                    </div>
                </div>

                <div class="editor-footer-actions">
                    <a href="<?php echo eeAdminEscape($editorPageConfig['back_url']); ?>" class="btn btn-secondary">Cancel</a>
                    <button class="btn btn-primary" type="submit" data-save-location-button>
                        <i class="fas fa-save me-2"></i>Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="logoutModal" tabindex="-1" aria-labelledby="logoutModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="logoutModalLabel">Logout</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    Are you sure you want to logout?
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" id="logoutConfirmBtn">Logout</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="location-editor.js"></script>
</body>
</html>
