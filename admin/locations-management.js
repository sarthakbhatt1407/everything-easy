const LOCATIONS_API_URL = '../api/locations-api.php';
const SEARCH_DEBOUNCE_MS = 400;

const pageState = {
  page: 1,
  limit: 25,
  total: 0,
  totalPages: 1,
  filters: {
    state: '',
    city: '',
    search: '',
  },
  formMode: 'create',
  deleteId: null,
  alertTimeoutId: null,
  searchTimeoutId: null,
  locationFormModal: null,
  viewLocationModal: null,
  deleteLocationModal: null,
};

const elements = {};

document.addEventListener('DOMContentLoaded', initializeLocationsPage);

async function initializeLocationsPage() {
  cacheElements();
  initializeModals();
  bindEvents();
  prepareCreateForm();
  renderTableSkeleton();
  renderActiveFilters();

  try {
    await loadFilterOptions({ includeSummary: true });
  } catch (error) {
    showPageAlert(error.message || 'Unable to load location filters.', 'danger');
  }

  await loadLocations(1);
}

function cacheElements() {
  elements.sidebar = document.getElementById('sidebar');
  elements.toggleSidebar = document.getElementById('toggleSidebar');
  elements.locationsAlert = document.getElementById('locationsAlert');
  elements.totalLocationsCount = document.getElementById('totalLocationsCount');
  elements.totalStatesCount = document.getElementById('totalStatesCount');
  elements.totalCitiesCount = document.getElementById('totalCitiesCount');
  elements.pageSizeSelect = document.getElementById('pageSizeSelect');
  elements.stateFilter = document.getElementById('stateFilter');
  elements.cityFilter = document.getElementById('cityFilter');
  elements.searchInput = document.getElementById('searchInput');
  elements.applyFiltersBtn = document.getElementById('applyFiltersBtn');
  elements.resetFiltersBtn = document.getElementById('resetFiltersBtn');
  elements.activeFilters = document.getElementById('activeFilters');
  elements.locationsTableBody = document.getElementById('locationsTableBody');
  elements.showingEntries = document.getElementById('showingEntries');
  elements.paginationContainer = document.getElementById('paginationContainer');
  elements.addLocationBtn = document.getElementById('addLocationBtn');
  elements.locationForm = document.getElementById('locationForm');
  elements.locationFormAlert = document.getElementById('locationFormAlert');
  elements.locationFormModalLabel = document.getElementById('locationFormModalLabel');
  elements.locationIdInput = document.getElementById('locationIdInput');
  elements.locationNameInput = document.getElementById('locationNameInput');
  elements.cityNameInput = document.getElementById('cityNameInput');
  elements.stateNameInput = document.getElementById('stateNameInput');
  elements.countryInput = document.getElementById('countryInput');
  elements.serviceTypeInput = document.getElementById('serviceTypeInput');
  elements.statusInput = document.getElementById('statusInput');
  elements.slugPreview = document.getElementById('slugPreview');
  elements.metaTitleInput = document.getElementById('metaTitleInput');
  elements.metaDescriptionInput = document.getElementById('metaDescriptionInput');
  elements.locationFormSubmitBtn = document.getElementById('locationFormSubmitBtn');
  elements.viewLocationModalBody = document.getElementById('viewLocationModalBody');
  elements.deleteLocationName = document.getElementById('deleteLocationName');
  elements.confirmDeleteBtn = document.getElementById('confirmDeleteBtn');
  elements.logoutConfirmBtn = document.getElementById('logoutConfirmBtn');
}

function initializeModals() {
  pageState.locationFormModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('locationFormModal'));
  pageState.viewLocationModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('viewLocationModal'));
  pageState.deleteLocationModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('deleteLocationModal'));
}

function bindEvents() {
  elements.toggleSidebar?.addEventListener('click', function () {
    elements.sidebar?.classList.toggle('active');
  });

  elements.addLocationBtn?.addEventListener('click', function () {
    prepareCreateForm();
  });

  elements.pageSizeSelect?.addEventListener('change', async function () {
    clearTimeout(pageState.searchTimeoutId);
    pageState.limit = Number.parseInt(elements.pageSizeSelect.value, 10) || 25;
    await loadLocations(1);
  });

  elements.stateFilter?.addEventListener('change', async function () {
    clearTimeout(pageState.searchTimeoutId);
    pageState.filters.state = elements.stateFilter.value.trim();
    pageState.filters.city = '';
    elements.cityFilter.value = '';
    await loadFilterOptions({ state: pageState.filters.state, includeSummary: false });
    renderActiveFilters();
    await loadLocations(1);
  });

  elements.cityFilter?.addEventListener('change', async function () {
    clearTimeout(pageState.searchTimeoutId);
    pageState.filters.city = elements.cityFilter.value.trim();
    renderActiveFilters();
    await loadLocations(1);
  });

  elements.searchInput?.addEventListener('input', function () {
    pageState.filters.search = elements.searchInput.value.trim();
    renderActiveFilters();
    clearTimeout(pageState.searchTimeoutId);
    pageState.searchTimeoutId = window.setTimeout(function () {
      loadLocations(1);
    }, SEARCH_DEBOUNCE_MS);
  });

  elements.applyFiltersBtn?.addEventListener('click', async function () {
    clearTimeout(pageState.searchTimeoutId);
    syncFiltersFromControls();
    renderActiveFilters();
    await loadLocations(1);
  });

  elements.resetFiltersBtn?.addEventListener('click', async function () {
    await resetFilters();
  });

  elements.paginationContainer?.addEventListener('click', async function (event) {
    const pageButton = event.target.closest('[data-page]');
    if (!pageButton || pageButton.disabled) {
      return;
    }

    const nextPage = Number.parseInt(pageButton.dataset.page, 10);
    if (!Number.isNaN(nextPage)) {
      await loadLocations(nextPage);
    }
  });

  elements.locationsTableBody?.addEventListener('click', async function (event) {
    const actionButton = event.target.closest('[data-action]');
    if (!actionButton) {
      return;
    }

    const action = actionButton.dataset.action;
    const locationId = Number.parseInt(actionButton.dataset.id || '', 10);

    if (action === 'view' && !Number.isNaN(locationId)) {
      await openViewModal(locationId);
      return;
    }

    if (action === 'edit' && !Number.isNaN(locationId)) {
      await openEditModal(locationId);
      return;
    }

    if (action === 'delete' && !Number.isNaN(locationId)) {
      openDeleteModal(locationId, actionButton.dataset.name || 'this location');
      return;
    }

    if (action === 'clear-filters') {
      await resetFilters();
      return;
    }

    if (action === 'retry') {
      await loadLocations(pageState.page);
    }
  });

  elements.locationForm?.addEventListener('submit', async function (event) {
    event.preventDefault();
    await submitLocationForm();
  });

  elements.locationNameInput?.addEventListener('input', updateSlugPreview);
  elements.confirmDeleteBtn?.addEventListener('click', async function () {
    await deleteLocation();
  });

  elements.logoutConfirmBtn?.addEventListener('click', function () {
    sessionStorage.removeItem('admin_logged_in');
    sessionStorage.removeItem('admin_login_time');
    window.location.replace('login.html');
  });
}

async function loadFilterOptions(options = {}) {
  const state = options.state || pageState.filters.state || '';
  const includeSummary = !!options.includeSummary;
  const params = new URLSearchParams({
    action: 'getFilters',
    include_summary: includeSummary ? '1' : '0',
  });

  if (state) {
    params.set('state', state);
  }

  const response = await fetchJSON(`${LOCATIONS_API_URL}?${params.toString()}`);
  const states = Array.isArray(response.data?.states) ? response.data.states : [];
  const cities = Array.isArray(response.data?.cities) ? response.data.cities : [];

  renderStateOptions(states, state);
  renderCityOptions(cities, state, pageState.filters.city);

  if (includeSummary && response.data?.summary) {
    updateSummaryCards(response.data.summary);
  }
}

async function loadLocations(requestedPage) {
  syncFiltersFromControls();
  renderTableSkeleton();
  elements.showingEntries.textContent = 'Loading locations...';
  elements.paginationContainer.innerHTML = '';

  const params = new URLSearchParams({
    action: 'getAll',
    page: String(requestedPage || 1),
    limit: String(pageState.limit),
  });

  if (pageState.filters.state) {
    params.set('state', pageState.filters.state);
  }

  if (pageState.filters.city) {
    params.set('city', pageState.filters.city);
  }

  if (pageState.filters.search) {
    params.set('search', pageState.filters.search);
  }

  try {
    const response = await fetchJSON(`${LOCATIONS_API_URL}?${params.toString()}`);
    const locations = Array.isArray(response.data?.locations) ? response.data.locations : [];
    const pagination = response.data?.pagination || {
      page: 1,
      limit: pageState.limit,
      total: 0,
      total_pages: 1,
      from: 0,
      to: 0,
    };

    pageState.page = pagination.page || 1;
    pageState.limit = pagination.limit || pageState.limit;
    pageState.total = pagination.total || 0;
    pageState.totalPages = pagination.total_pages || 1;

    renderLocationsTable(locations, pagination);
    renderShowingEntries(pagination);
    renderPagination(pagination);
    renderActiveFilters();
  } catch (error) {
    renderTableErrorState();
    elements.showingEntries.textContent = 'Unable to load locations.';
    showPageAlert(error.message || 'Unable to load locations. Please try again.', 'danger');
  }
}

function renderStateOptions(states, selectedState) {
  const options = ['<option value="">All States</option>'];

  states.forEach(function (stateName) {
    options.push(
      `<option value="${escapeHtml(stateName)}"${stateName === selectedState ? ' selected' : ''}>${escapeHtml(stateName)}</option>`
    );
  });

  elements.stateFilter.innerHTML = options.join('');
  if (selectedState && states.includes(selectedState)) {
    elements.stateFilter.value = selectedState;
  } else {
    elements.stateFilter.value = '';
    pageState.filters.state = '';
  }
}

function renderCityOptions(cities, selectedState, selectedCity) {
  const hasState = !!selectedState;

  if (!hasState) {
    elements.cityFilter.innerHTML = '<option value="">All Cities</option>';
    elements.cityFilter.value = '';
    elements.cityFilter.disabled = true;
    pageState.filters.city = '';
    return;
  }

  const options = ['<option value="">All Cities</option>'];
  cities.forEach(function (cityName) {
    options.push(
      `<option value="${escapeHtml(cityName)}"${cityName === selectedCity ? ' selected' : ''}>${escapeHtml(cityName)}</option>`
    );
  });

  elements.cityFilter.innerHTML = options.join('');
  elements.cityFilter.disabled = false;

  if (selectedCity && cities.includes(selectedCity)) {
    elements.cityFilter.value = selectedCity;
  } else {
    elements.cityFilter.value = '';
    pageState.filters.city = '';
  }
}

function updateSummaryCards(summary) {
  elements.totalLocationsCount.textContent = formatNumber(summary.total_locations || 0);
  elements.totalStatesCount.textContent = formatNumber(summary.total_states || 0);
  elements.totalCitiesCount.textContent = formatNumber(summary.total_cities || 0);
}

function renderLocationsTable(locations, pagination) {
  if (!locations.length) {
    elements.locationsTableBody.innerHTML = `
      <tr>
        <td colspan="7">
          <div class="table-state">
            <div class="table-state-icon">
              <i class="fas fa-map"></i>
            </div>
            <h6>No locations found</h6>
            <p>Try changing your state, city or search filters.</p>
            <button class="btn btn-outline-primary btn-sm" type="button" data-action="clear-filters">Clear Filters</button>
          </div>
        </td>
      </tr>
    `;
    return;
  }

  const rowOffset = pagination.from > 0 ? pagination.from - 1 : 0;

  elements.locationsTableBody.innerHTML = locations
    .map(function (location, index) {
      const statusActive = Number(location.status) === 1;
      const serviceType = formatServiceType(location.service_type);

      return `
        <tr>
          <td data-label="#">${rowOffset + index + 1}</td>
          <td data-label="Location">
            <div class="location-cell">
              <div class="location-title-row">
                <span class="location-name">${escapeHtml(location.location_name || 'Untitled')}</span>
                <span class="service-pill">${escapeHtml(serviceType)}</span>
              </div>
              <div class="location-meta">
                <code>${escapeHtml(location.slug || '-')}</code>
              </div>
            </div>
          </td>
          <td data-label="City">${escapeHtml(location.city_name || '-')}</td>
          <td data-label="State">${escapeHtml(location.state || '-')}</td>
          <td data-label="Status">
            <span class="status-badge ${statusActive ? 'status-active' : 'status-inactive'}">
              ${statusActive ? 'Active' : 'Inactive'}
            </span>
          </td>
          <td data-label="Created">${escapeHtml(formatDate(location.created_at))}</td>
          <td data-label="Actions">
            <div class="action-buttons">
              <button class="btn-action btn-view" type="button" data-action="view" data-id="${location.id}" title="View">
                <i class="fas fa-eye"></i>
              </button>
              <button class="btn-action btn-edit" type="button" data-action="edit" data-id="${location.id}" title="Edit">
                <i class="fas fa-edit"></i>
              </button>
              <button class="btn-action btn-delete" type="button" data-action="delete" data-id="${location.id}" data-name="${escapeHtmlAttribute(location.location_name || 'this location')}" title="Delete">
                <i class="fas fa-trash"></i>
              </button>
            </div>
          </td>
        </tr>
      `;
    })
    .join('');
}

function renderTableSkeleton() {
  const skeletonRows = [];

  for (let index = 0; index < 6; index += 1) {
    skeletonRows.push(`
      <tr class="loading-row">
        <td data-label="#">${index + 1}</td>
        <td data-label="Location">
          <div class="skeleton-line skeleton-line-lg"></div>
          <div class="skeleton-line skeleton-line-sm mt-2"></div>
        </td>
        <td data-label="City"><div class="skeleton-line"></div></td>
        <td data-label="State"><div class="skeleton-line"></div></td>
        <td data-label="Status"><div class="skeleton-chip"></div></td>
        <td data-label="Created"><div class="skeleton-line"></div></td>
        <td data-label="Actions">
          <div class="action-buttons">
            <span class="skeleton-action"></span>
            <span class="skeleton-action"></span>
            <span class="skeleton-action"></span>
          </div>
        </td>
      </tr>
    `);
  }

  elements.locationsTableBody.innerHTML = skeletonRows.join('');
}

function renderTableErrorState() {
  elements.locationsTableBody.innerHTML = `
    <tr>
      <td colspan="7">
        <div class="table-state">
          <div class="table-state-icon error-state-icon">
            <i class="fas fa-triangle-exclamation"></i>
          </div>
          <h6>Unable to load locations.</h6>
          <p>Please try again.</p>
          <button class="btn btn-outline-primary btn-sm" type="button" data-action="retry">Retry</button>
        </div>
      </td>
    </tr>
  `;
}

function renderShowingEntries(pagination) {
  if (!pagination.total) {
    elements.showingEntries.textContent = 'Showing 0 of 0 locations';
    return;
  }

  elements.showingEntries.textContent = `Showing ${formatNumber(pagination.from)}-${formatNumber(
    pagination.to
  )} of ${formatNumber(pagination.total)} locations`;
}

function renderPagination(pagination) {
  if (!pagination.total || pagination.total_pages <= 1) {
    elements.paginationContainer.innerHTML = '';
    return;
  }

  const buttons = [];
  buttons.push(`
    <button class="page-btn" type="button" data-page="${pagination.page - 1}" ${pagination.page === 1 ? 'disabled' : ''}>
      <i class="fas fa-chevron-left"></i>
    </button>
  `);

  buildPaginationItems(pagination.page, pagination.total_pages).forEach(function (item) {
    if (item === 'ellipsis') {
      buttons.push('<button class="page-btn" type="button" disabled>...</button>');
      return;
    }

    buttons.push(`
      <button class="page-btn ${item === pagination.page ? 'active' : ''}" type="button" data-page="${item}">
        ${item}
      </button>
    `);
  });

  buttons.push(`
    <button class="page-btn" type="button" data-page="${pagination.page + 1}" ${pagination.page === pagination.total_pages ? 'disabled' : ''}>
      <i class="fas fa-chevron-right"></i>
    </button>
  `);

  elements.paginationContainer.innerHTML = buttons.join('');
}

function buildPaginationItems(currentPage, totalPages) {
  const items = [];

  for (let page = 1; page <= totalPages; page += 1) {
    const isEdgePage = page === 1 || page === totalPages;
    const isNearCurrentPage = Math.abs(page - currentPage) <= 1;

    if (isEdgePage || isNearCurrentPage) {
      items.push(page);
      continue;
    }

    if (items[items.length - 1] !== 'ellipsis') {
      items.push('ellipsis');
    }
  }

  return items;
}

function renderActiveFilters() {
  const chips = [];

  if (pageState.filters.state) {
    chips.push(`<span class="filter-chip"><i class="fas fa-layer-group"></i>${escapeHtml(pageState.filters.state)}</span>`);
  }

  if (pageState.filters.city) {
    chips.push(`<span class="filter-chip"><i class="fas fa-city"></i>${escapeHtml(pageState.filters.city)}</span>`);
  }

  if (pageState.filters.search) {
    chips.push(`<span class="filter-chip"><i class="fas fa-search"></i>${escapeHtml(pageState.filters.search)}</span>`);
  }

  if (!chips.length) {
    elements.activeFilters.innerHTML = '<span class="filter-note">Showing all locations.</span>';
    return;
  }

  elements.activeFilters.innerHTML = `<span class="filter-note">Active filters:</span>${chips.join('')}`;
}

function prepareCreateForm() {
  pageState.formMode = 'create';
  elements.locationForm.reset();
  elements.locationForm.classList.remove('was-validated');
  clearFormAlert();
  elements.locationIdInput.value = '';
  elements.countryInput.value = 'India';
  elements.statusInput.value = '1';
  elements.serviceTypeInput.value = '';
  elements.locationFormModalLabel.textContent = 'Add Location';
  elements.locationFormSubmitBtn.innerHTML = '<i class="fas fa-plus me-2"></i><span>Add Location</span>';
  updateSlugPreview();
}

async function openEditModal(locationId) {
  clearFormAlert();
  elements.locationForm.classList.remove('was-validated');

  try {
    const location = await fetchLocation(locationId);
    pageState.formMode = 'update';
    elements.locationFormModalLabel.textContent = 'Edit Location';
    elements.locationFormSubmitBtn.innerHTML = '<i class="fas fa-save me-2"></i><span>Update Location</span>';
    populateLocationForm(location);
    pageState.locationFormModal.show();
  } catch (error) {
    showPageAlert(error.message || 'Unable to load this location.', 'danger');
  }
}

async function openViewModal(locationId) {
  elements.viewLocationModalBody.innerHTML = `
    <div class="text-center py-4 text-muted">
      <div class="spinner-border spinner-border-sm me-2" role="status"></div>
      Loading location details...
    </div>
  `;
  pageState.viewLocationModal.show();

  try {
    const location = await fetchLocation(locationId);
    renderViewModal(location);
  } catch (error) {
    elements.viewLocationModalBody.innerHTML = `
      <div class="table-state border-0 py-4">
        <div class="table-state-icon error-state-icon">
          <i class="fas fa-triangle-exclamation"></i>
        </div>
        <h6>Unable to load location details.</h6>
        <p>Please try again.</p>
      </div>
    `;
  }
}

function populateLocationForm(location) {
  elements.locationIdInput.value = location.id || '';
  elements.locationNameInput.value = location.location_name || '';
  elements.cityNameInput.value = location.city_name || '';
  elements.stateNameInput.value = location.state || '';
  elements.countryInput.value = location.country || 'India';
  elements.serviceTypeInput.value = location.service_type || '';
  elements.statusInput.value = String(location.status ?? '1');
  elements.metaTitleInput.value = location.meta_title || '';
  elements.metaDescriptionInput.value = location.meta_description || '';
  updateSlugPreview();
}

function renderViewModal(location) {
  const details = [
    { label: 'Location Name', value: location.location_name || '-' },
    { label: 'City', value: location.city_name || '-' },
    { label: 'State', value: location.state || '-' },
    { label: 'Country', value: location.country || 'India' },
    { label: 'Slug', value: `<code>${escapeHtml(location.slug || '-')}</code>`, raw: true },
    { label: 'Service Type', value: formatServiceType(location.service_type) },
    { label: 'Status', value: Number(location.status) === 1 ? 'Active' : 'Inactive' },
    { label: 'Meta Title', value: location.meta_title || '-' },
    { label: 'Meta Description', value: location.meta_description || '-' },
    { label: 'Created', value: formatDateTime(location.created_at) },
    { label: 'Updated', value: formatDateTime(location.updated_at) },
  ];

  elements.viewLocationModalBody.innerHTML = `
    <div class="location-view-grid">
      ${details
        .map(function (detail) {
          return `
            <div class="location-view-card">
              <span class="location-view-label">${escapeHtml(detail.label)}</span>
              <div class="location-view-value">${detail.raw ? detail.value : escapeHtml(detail.value)}</div>
            </div>
          `;
        })
        .join('')}
    </div>
  `;
}

async function submitLocationForm() {
  clearFormAlert();
  elements.locationForm.classList.add('was-validated');

  if (!elements.locationForm.checkValidity()) {
    return;
  }

  const payload = {
    action: pageState.formMode === 'update' ? 'update' : 'create',
    location_name: elements.locationNameInput.value.trim(),
    city_name: elements.cityNameInput.value.trim(),
    state: elements.stateNameInput.value.trim(),
    country: elements.countryInput.value.trim() || 'India',
    service_type: elements.serviceTypeInput.value,
    status: Number.parseInt(elements.statusInput.value, 10) || 0,
    meta_title: elements.metaTitleInput.value.trim(),
    meta_description: elements.metaDescriptionInput.value.trim(),
  };

  if (pageState.formMode === 'update') {
    payload.id = Number.parseInt(elements.locationIdInput.value, 10);
  }

  const submittedMode = pageState.formMode;
  const refreshPage = submittedMode === 'create' ? 1 : pageState.page;
  setFormSubmitting(true);

  try {
    const response = await fetchJSON(LOCATIONS_API_URL, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
      },
      body: JSON.stringify(payload),
    });

    pageState.locationFormModal.hide();
    prepareCreateForm();
    showPageAlert(response.message || 'Location saved successfully.', 'success');
    await refreshLocationsData({
      page: refreshPage,
      includeSummary: true,
    });
  } catch (error) {
    setFormAlert(error.message || 'Unable to save the location.', 'danger');
  } finally {
    setFormSubmitting(false);
  }
}

function openDeleteModal(locationId, locationName) {
  pageState.deleteId = locationId;
  elements.deleteLocationName.textContent = locationName;
  pageState.deleteLocationModal.show();
}

async function deleteLocation() {
  if (!pageState.deleteId) {
    return;
  }

  elements.confirmDeleteBtn.disabled = true;

  try {
    const response = await fetchJSON(LOCATIONS_API_URL, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
      },
      body: JSON.stringify({
        action: 'delete',
        id: pageState.deleteId,
      }),
    });

    pageState.deleteLocationModal.hide();
    pageState.deleteId = null;
    showPageAlert(response.message || 'Location deleted successfully.', 'success');
    await refreshLocationsData({ page: pageState.page, includeSummary: true });
  } catch (error) {
    showPageAlert(error.message || 'Unable to delete this location.', 'danger');
  } finally {
    elements.confirmDeleteBtn.disabled = false;
  }
}

async function refreshLocationsData(options = {}) {
  await loadFilterOptions({
    state: pageState.filters.state,
    includeSummary: !!options.includeSummary,
  });
  await loadLocations(options.page || pageState.page);
}

async function resetFilters() {
  pageState.filters = {
    state: '',
    city: '',
    search: '',
  };

  clearTimeout(pageState.searchTimeoutId);
  elements.pageSizeSelect.value = String(pageState.limit);
  elements.stateFilter.value = '';
  elements.cityFilter.innerHTML = '<option value="">All Cities</option>';
  elements.cityFilter.disabled = true;
  elements.searchInput.value = '';
  renderActiveFilters();
  await loadFilterOptions({ includeSummary: false });
  await loadLocations(1);
}

async function fetchLocation(locationId) {
  const response = await fetchJSON(`${LOCATIONS_API_URL}?action=getOne&id=${encodeURIComponent(locationId)}`);
  return response.data?.location || {};
}

function syncFiltersFromControls() {
  pageState.filters.state = elements.stateFilter.value.trim();
  pageState.filters.city = elements.cityFilter.value.trim();
  pageState.filters.search = elements.searchInput.value.trim();
  pageState.limit = Number.parseInt(elements.pageSizeSelect.value, 10) || 25;
}

function updateSlugPreview() {
  const rawName = elements.locationNameInput.value.trim();
  elements.slugPreview.textContent = rawName ? slugify(rawName) : '-';
}

function setFormSubmitting(isSubmitting) {
  elements.locationFormSubmitBtn.disabled = isSubmitting;
  if (isSubmitting) {
    elements.locationFormSubmitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status"></span><span>Saving...</span>';
    return;
  }

  elements.locationFormSubmitBtn.innerHTML =
    pageState.formMode === 'update'
      ? '<i class="fas fa-save me-2"></i><span>Update Location</span>'
      : '<i class="fas fa-plus me-2"></i><span>Add Location</span>';
}

function setFormAlert(message, type) {
  elements.locationFormAlert.className = `alert alert-${type}`;
  elements.locationFormAlert.textContent = message;
}

function clearFormAlert() {
  elements.locationFormAlert.className = 'd-none';
  elements.locationFormAlert.textContent = '';
}

function showPageAlert(message, type) {
  clearTimeout(pageState.alertTimeoutId);
  elements.locationsAlert.className = `alert alert-${type} alert-dismissible fade show`;
  elements.locationsAlert.innerHTML = `
    ${escapeHtml(message)}
    <button type="button" class="btn-close locations-alert-close" aria-label="Close"></button>
  `;

  const closeButton = elements.locationsAlert.querySelector('.locations-alert-close');
  closeButton?.addEventListener('click', function () {
    hidePageAlert();
  });

  if (type !== 'danger') {
    pageState.alertTimeoutId = window.setTimeout(function () {
      hidePageAlert();
    }, 4500);
  }
}

function hidePageAlert() {
  elements.locationsAlert.className = 'alert d-none';
  elements.locationsAlert.textContent = '';
}

async function fetchJSON(url, options = {}) {
  const response = await fetch(url, options);
  const responseText = await response.text();
  let payload = null;

  try {
    payload = JSON.parse(responseText);
  } catch (error) {
    throw new Error('Unexpected server response. Please try again.');
  }

  if (!response.ok || !payload.success) {
    throw new Error(payload.message || 'Request failed. Please try again.');
  }

  return payload;
}

function buildPaginationItems(currentPage, totalPages) {
  const items = [];

  for (let page = 1; page <= totalPages; page += 1) {
    const isEdgePage = page === 1 || page === totalPages;
    const isNearCurrentPage = Math.abs(page - currentPage) <= 1;

    if (isEdgePage || isNearCurrentPage) {
      items.push(page);
      continue;
    }

    if (items[items.length - 1] !== 'ellipsis') {
      items.push('ellipsis');
    }
  }

  return items;
}

function formatServiceType(value) {
  if (value === 'website') {
    return 'Website';
  }

  if (value === 'application') {
    return 'Application';
  }

  return 'Both';
}

function formatDate(value) {
  if (!value) {
    return '-';
  }

  const parsed = new Date(value);
  if (Number.isNaN(parsed.getTime())) {
    return value;
  }

  return new Intl.DateTimeFormat('en-IN', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  }).format(parsed);
}

function formatDateTime(value) {
  if (!value) {
    return '-';
  }

  const parsed = new Date(value);
  if (Number.isNaN(parsed.getTime())) {
    return value;
  }

  return new Intl.DateTimeFormat('en-IN', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
  }).format(parsed);
}

function formatNumber(value) {
  return new Intl.NumberFormat('en-IN').format(Number(value) || 0);
}

function slugify(text) {
  return text
    .toLowerCase()
    .replace(/[^a-z0-9\s-]/g, '')
    .trim()
    .replace(/[\s-]+/g, '-');
}

function escapeHtml(value) {
  return String(value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function escapeHtmlAttribute(value) {
  return escapeHtml(value).replace(/`/g, '&#96;');
}
