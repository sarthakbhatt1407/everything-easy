<?php
$pageConfig = array_merge([
    'document_title' => 'India Locations - Admin Dashboard',
    'page_title' => 'India Locations',
    'hero_eyebrow' => 'Admin Directory',
    'hero_heading' => 'India Locations',
    'hero_subtitle' => 'Manage states, cities and location records efficiently.',
    'api_url' => '../api/locations-api.php',
    'editor_page_url' => 'location-editor.php',
    'default_country' => 'India',
    'location_placeholder' => 'e.g. Dehradun Web Development',
    'city_placeholder' => 'e.g. Dehradun',
    'state_placeholder' => 'e.g. Uttarakhand',
], isset($pageConfig) && is_array($pageConfig) ? $pageConfig : []);

$activeLocationSection = isset($activeLocationSection) && $activeLocationSection === 'other-countries'
    ? 'other-countries'
    : 'india';

if (!function_exists('eeAdminEscape')) {
    function eeAdminEscape($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

$locationPageScriptConfig = [
    'apiUrl' => $pageConfig['api_url'],
    'editorPageUrl' => $pageConfig['editor_page_url'],
    'defaultCountry' => $pageConfig['default_country'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo eeAdminEscape($pageConfig['document_title']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="admin-style.css">
    <link rel="stylesheet" href="locations-management.css">

    <script>
        window.LOCATIONS_PAGE_CONFIG = <?php echo json_encode($locationPageScriptConfig, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    </script>

    <script>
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
                    <li<?php echo $activeLocationSection === 'india' ? ' class="active"' : ''; ?>>
                        <a href="locations-management.php">
                            <span>India</span>
                        </a>
                    </li>
                    <li<?php echo $activeLocationSection === 'other-countries' ? ' class="active"' : ''; ?>>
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
                <h4 class="page-title"><?php echo eeAdminEscape($pageConfig['page_title']); ?></h4>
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

        <div class="dashboard-container locations-dashboard">
            <div id="locationsAlert" class="alert d-none" role="alert"></div>

            <section class="content-card locations-hero mb-4">
                <div class="locations-hero-content">
                    <div>
                        <p class="locations-eyebrow"><?php echo eeAdminEscape($pageConfig['hero_eyebrow']); ?></p>
                        <h1 class="locations-page-heading"><?php echo eeAdminEscape($pageConfig['hero_heading']); ?></h1>
                        <p class="locations-page-subtitle"><?php echo eeAdminEscape($pageConfig['hero_subtitle']); ?></p>
                    </div>
                    <button class="btn btn-primary" type="button" id="addLocationBtn" data-bs-toggle="modal" data-bs-target="#locationFormModal">
                        <i class="fas fa-plus me-2"></i>Add Location
                    </button>
                </div>
            </section>

            <div class="row g-4 mb-4">
                <div class="col-md-4">
                    <div class="stat-card stat-primary">
                        <div class="stat-icon">
                            <i class="fas fa-map-location-dot"></i>
                        </div>
                        <div class="stat-content">
                            <h3 id="totalLocationsCount">0</h3>
                            <p>Total Locations</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card stat-info">
                        <div class="stat-icon">
                            <i class="fas fa-layer-group"></i>
                        </div>
                        <div class="stat-content">
                            <h3 id="totalStatesCount">0</h3>
                            <p>States</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card stat-warning">
                        <div class="stat-icon">
                            <i class="fas fa-city"></i>
                        </div>
                        <div class="stat-content">
                            <h3 id="totalCitiesCount">0</h3>
                            <p>Cities</p>
                        </div>
                    </div>
                </div>
            </div>

            <section class="content-card">
                <div class="card-header-flex locations-card-header">
                    <div>
                        <h5><i class="fas fa-list me-2"></i>Location Directory</h5>
                        <p class="locations-card-subtitle">Browse and manage location records with server-side filters and pagination.</p>
                    </div>
                    <div class="locations-header-actions">
                        <label class="records-per-page" for="pageSizeSelect">
                            <span>Show</span>
                            <select class="form-select form-select-sm" id="pageSizeSelect">
                                <option value="25" selected>25</option>
                                <option value="50">50</option>
                                <option value="100">100</option>
                            </select>
                        </label>
                    </div>
                </div>

                <div class="locations-toolbar">
                    <div class="row g-3 align-items-end">
                        <div class="col-xl-3 col-md-6">
                            <label class="form-label" for="stateFilter">State</label>
                            <select class="form-select" id="stateFilter">
                                <option value="">All States</option>
                            </select>
                        </div>
                        <div class="col-xl-3 col-md-6">
                            <label class="form-label" for="cityFilter">City</label>
                            <select class="form-select" id="cityFilter" disabled>
                                <option value="">All Cities</option>
                            </select>
                        </div>
                        <div class="col-xl-4 col-md-8">
                            <label class="form-label" for="searchInput">Search</label>
                            <div class="locations-search">
                                <i class="fas fa-search"></i>
                                <input class="form-control" id="searchInput" type="search" placeholder="Search locations...">
                            </div>
                        </div>
                        <div class="col-xl-2 col-md-4">
                            <div class="toolbar-buttons">
                                <button class="btn btn-outline-primary" type="button" id="applyFiltersBtn">Apply Filters</button>
                                <button class="btn btn-light border" type="button" id="resetFiltersBtn">Reset</button>
                            </div>
                        </div>
                    </div>
                    <div class="active-filters" id="activeFilters"></div>
                </div>

                <div class="table-responsive">
                    <table class="custom-table locations-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Location</th>
                                <th>City</th>
                                <th>State</th>
                                <th>Status</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="locationsTableBody">
                            <tr>
                                <td colspan="7" class="text-center py-5 text-muted">Loading locations...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="table-footer">
                    <div class="showing-entries" id="showingEntries">Loading locations...</div>
                    <div class="pagination" id="paginationContainer"></div>
                </div>
            </section>
        </div>
    </div>

    <div class="modal fade" id="locationFormModal" tabindex="-1" aria-labelledby="locationFormModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="locationFormModalLabel">Add Location</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="locationForm" novalidate>
                    <div class="modal-body">
                        <div id="locationFormAlert" class="d-none"></div>
                        <input type="hidden" id="locationIdInput">

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="locationNameInput">Location Name *</label>
                                <input class="form-control" id="locationNameInput" name="location_name" type="text" placeholder="<?php echo eeAdminEscape($pageConfig['location_placeholder']); ?>" required>
                                <div class="invalid-feedback">Please enter a location name.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="cityNameInput">City Name *</label>
                                <input class="form-control" id="cityNameInput" name="city_name" type="text" placeholder="<?php echo eeAdminEscape($pageConfig['city_placeholder']); ?>" required>
                                <div class="invalid-feedback">Please enter a city.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="stateNameInput">State *</label>
                                <input class="form-control" id="stateNameInput" name="state" type="text" placeholder="<?php echo eeAdminEscape($pageConfig['state_placeholder']); ?>" required>
                                <div class="invalid-feedback">Please enter a state.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="countryInput">Country *</label>
                                <input class="form-control" id="countryInput" name="country" type="text" value="<?php echo eeAdminEscape($pageConfig['default_country']); ?>" required>
                                <div class="invalid-feedback">Please enter a country.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="serviceTypeInput">Service Type</label>
                                <select class="form-select" id="serviceTypeInput" name="service_type">
                                    <option value="">Both (Web & App)</option>
                                    <option value="website">Website Development</option>
                                    <option value="application">Application Development</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="statusInput">Status</label>
                                <select class="form-select" id="statusInput" name="status">
                                    <option value="1" selected>Active</option>
                                    <option value="0">Inactive</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <div class="slug-preview">
                                    Generated slug:
                                    <code id="slugPreview">-</code>
                                </div>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="metaTitleInput">Meta Title *</label>
                                <input class="form-control" id="metaTitleInput" name="meta_title" type="text" maxlength="60" placeholder="SEO title for search engines" required>
                                <div class="form-text">Max 60 characters.</div>
                                <div class="invalid-feedback">Please enter a meta title.</div>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="metaDescriptionInput">Meta Description *</label>
                                <textarea class="form-control" id="metaDescriptionInput" name="meta_description" rows="4" maxlength="160" placeholder="SEO description for search engines" required></textarea>
                                <div class="form-text">Max 160 characters.</div>
                                <div class="invalid-feedback">Please enter a meta description.</div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" id="locationFormSubmitBtn">
                            <i class="fas fa-plus me-2"></i><span>Add Location</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="viewLocationModal" tabindex="-1" aria-labelledby="viewLocationModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="viewLocationModalLabel">Location Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="viewLocationModalBody">
                    <div class="text-center py-4 text-muted">
                        <div class="spinner-border spinner-border-sm me-2" role="status"></div>
                        Loading location details...
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="deleteLocationModal" tabindex="-1" aria-labelledby="deleteLocationModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header modal-header-danger">
                    <h5 class="modal-title" id="deleteLocationModalLabel">Delete Location</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2 fw-semibold">Delete Location?</p>
                    <p class="mb-1">Are you sure you want to delete <strong id="deleteLocationName">this location</strong>?</p>
                    <p class="text-muted mb-0">This action cannot be undone.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" id="confirmDeleteBtn">
                        <i class="fas fa-trash me-2"></i>Delete Location
                    </button>
                </div>
            </div>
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
    <script src="locations-management.js"></script>
</body>
</html>
