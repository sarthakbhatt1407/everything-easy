const LOCATION_EDITOR_CONFIG = Object.assign(
  {
    apiUrl: '../api/locations-api.php',
    defaultCountry: 'India',
  },
  window.LOCATION_EDITOR_CONFIG || {}
);

const LOCATION_EDITOR_API_URL = LOCATION_EDITOR_CONFIG.apiUrl;
const LOCATION_EDITOR_DEFAULT_COUNTRY = LOCATION_EDITOR_CONFIG.defaultCountry;

const editorState = {
  locationId: Number(window.LOCATION_EDITOR_ID || 0),
  currentLocation: null,
  saveTimeoutId: null,
};

const editorElements = {};

const editorFieldMap = {
  location_name: 'locationNameInput',
  city_name: 'cityNameInput',
  state: 'stateInput',
  country: 'countryInput',
  postal_code: 'postalCodeInput',
  latitude: 'latitudeInput',
  longitude: 'longitudeInput',
  slug: 'slugInput',
  service_type: 'serviceTypeInput',
  area_served: 'areaServedInput',
  short_description: 'shortDescriptionInput',
  meta_title: 'metaTitleInput',
  meta_description: 'metaDescriptionInput',
  meta_keyword: 'metaKeywordInput',
  h1_title: 'h1TitleInput',
  page_title: 'pageTitleInput',
  canonical_url: 'canonicalUrlInput',
  content: 'contentInput',
  schema_type: 'schemaTypeInput',
  schema_json: 'schemaJsonInput',
  faq_json: 'faqJsonInput',
  status: 'statusInput',
  robots: 'robotsInput',
  changefreq: 'changefreqInput',
  priority: 'priorityInput',
  lastmod: 'lastmodInput',
  og_title: 'ogTitleInput',
  og_description: 'ogDescriptionInput',
  og_image: 'ogImageInput',
  image: 'imageInput',
  image_alt: 'imageAltInput',
  banner_image: 'bannerImageInput',
  review_rating: 'reviewRatingInput',
  review_count: 'reviewCountInput',
};

document.addEventListener('DOMContentLoaded', initializeLocationEditor);

async function initializeLocationEditor() {
  cacheEditorElements();
  bindEditorEvents();

  if (!editorState.locationId) {
    showMissingEditorState();
    setSaveButtonsDisabled(true, 'Save Changes');
    return;
  }

  showEditorForm();
  setSaveButtonsDisabled(true, 'Loading...');

  try {
    await loadLocationRecord();
  } catch (error) {
    showMissingEditorState();
    setSaveButtonsDisabled(true, 'Save Changes');
    showEditorAlert(error.message || 'Unable to load this location record.', 'danger');
  } finally {
    if (!editorElements.locationEditorForm.classList.contains('d-none')) {
      setSaveButtonsDisabled(false, 'Save Changes');
    }
  }
}

function cacheEditorElements() {
  editorElements.sidebar = document.getElementById('sidebar');
  editorElements.toggleSidebar = document.getElementById('toggleSidebar');
  editorElements.editorAlert = document.getElementById('editorAlert');
  editorElements.editorMissingState = document.getElementById('editorMissingState');
  editorElements.locationEditorForm = document.getElementById('locationEditorForm');
  editorElements.editorPageTitle = document.getElementById('editorPageTitle');
  editorElements.editorRecordId = document.getElementById('editorRecordId');
  editorElements.editorSlugPreview = document.getElementById('editorSlugPreview');
  editorElements.recordIdValue = document.getElementById('recordIdValue');
  editorElements.createdAtValue = document.getElementById('createdAtValue');
  editorElements.updatedAtValue = document.getElementById('updatedAtValue');
  editorElements.logoutConfirmBtn = document.getElementById('logoutConfirmBtn');
  editorElements.generateSlugBtn = document.getElementById('generateSlugBtn');
  editorElements.slugInput = document.getElementById('slugInput');
  editorElements.locationNameInput = document.getElementById('locationNameInput');
  editorElements.saveButtons = Array.from(document.querySelectorAll('[data-save-location-button]'));

  Object.entries(editorFieldMap).forEach(function ([fieldName, elementId]) {
    editorElements[fieldName] = document.getElementById(elementId);
  });
}

function bindEditorEvents() {
  editorElements.toggleSidebar?.addEventListener('click', function () {
    editorElements.sidebar?.classList.toggle('active');
  });

  editorElements.logoutConfirmBtn?.addEventListener('click', function () {
    sessionStorage.removeItem('admin_logged_in');
    sessionStorage.removeItem('admin_login_time');
    window.location.replace('login.html');
  });

  editorElements.locationEditorForm?.addEventListener('submit', async function (event) {
    event.preventDefault();
    await saveLocationRecord();
  });

  editorElements.generateSlugBtn?.addEventListener('click', function () {
    editorElements.slugInput.value = slugify(editorElements.locationNameInput.value);
    updateEditorSlugPreview();
  });

  editorElements.locationNameInput?.addEventListener('input', function () {
    updateEditorHeaderTitle();
  });

  editorElements.slugInput?.addEventListener('input', function () {
    updateEditorSlugPreview();
  });
}

function showMissingEditorState() {
  editorElements.editorMissingState.classList.remove('d-none');
  editorElements.locationEditorForm.classList.add('d-none');
}

function showEditorForm() {
  editorElements.editorMissingState.classList.add('d-none');
  editorElements.locationEditorForm.classList.remove('d-none');
}

async function loadLocationRecord() {
  const response = await fetchEditorJSON(
    `${LOCATION_EDITOR_API_URL}?action=getOne&id=${encodeURIComponent(editorState.locationId)}`
  );
  const location = response.data?.location || null;

  if (!location) {
    throw new Error('Location not found.');
  }

  editorState.currentLocation = location;
  populateLocationEditor(location);
}

function populateLocationEditor(location) {
  Object.entries(editorFieldMap).forEach(function ([fieldName]) {
    const element = editorElements[fieldName];
    if (!element) {
      return;
    }

    if (fieldName === 'lastmod') {
      element.value = toDateTimeLocalValue(location[fieldName]);
      return;
    }

    if (element.tagName === 'SELECT') {
      setSelectValue(element, location[fieldName] ?? '');
      return;
    }

    element.value = location[fieldName] ?? '';
  });

  updateEditorHeaderTitle();
  updateEditorSlugPreview();

  editorElements.editorRecordId.textContent = `Record #${location.id || '--'}`;
  editorElements.recordIdValue.textContent = location.id || '--';
  editorElements.createdAtValue.textContent = formatEditorDateTime(location.created_at);
  editorElements.updatedAtValue.textContent = formatEditorDateTime(location.updated_at);
}

async function saveLocationRecord() {
  clearEditorAlert();
  editorElements.locationEditorForm.classList.add('was-validated');

  if (!editorElements.locationEditorForm.checkValidity()) {
    showEditorAlert('Please complete the required fields before saving.', 'danger');
    return;
  }

  const payload = {
    action: 'update',
    id: editorState.locationId,
    location_name: valueOf('location_name'),
    city_name: valueOf('city_name'),
    state: valueOf('state'),
    country: valueOf('country') || LOCATION_EDITOR_DEFAULT_COUNTRY,
    postal_code: valueOf('postal_code'),
    latitude: valueOf('latitude'),
    longitude: valueOf('longitude'),
    slug: valueOf('slug'),
    service_type: valueOf('service_type'),
    meta_title: valueOf('meta_title'),
    meta_description: valueOf('meta_description'),
    meta_keyword: valueOf('meta_keyword'),
    h1_title: valueOf('h1_title'),
    page_title: valueOf('page_title'),
    short_description: valueOf('short_description'),
    content: valueOf('content'),
    og_title: valueOf('og_title'),
    og_description: valueOf('og_description'),
    og_image: valueOf('og_image'),
    canonical_url: valueOf('canonical_url'),
    robots: valueOf('robots'),
    schema_type: valueOf('schema_type'),
    schema_json: valueOf('schema_json'),
    faq_json: valueOf('faq_json'),
    area_served: valueOf('area_served'),
    image: valueOf('image'),
    image_alt: valueOf('image_alt'),
    banner_image: valueOf('banner_image'),
    review_rating: valueOf('review_rating'),
    review_count: valueOf('review_count'),
    priority: valueOf('priority'),
    changefreq: valueOf('changefreq'),
    lastmod: toMySqlDateTime(valueOf('lastmod')),
    status: Number.parseInt(valueOf('status'), 10) || 0,
  };

  setSaveButtonsDisabled(true, 'Saving...');

  try {
    const response = await fetchEditorJSON(LOCATION_EDITOR_API_URL, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
      },
      body: JSON.stringify(payload),
    });

    showEditorAlert(response.message || 'Location updated successfully.', 'success');
    await loadLocationRecord();
  } catch (error) {
    showEditorAlert(error.message || 'Unable to save this location.', 'danger');
  } finally {
    setSaveButtonsDisabled(false, 'Save Changes');
  }
}

function valueOf(fieldName) {
  const element = editorElements[fieldName];
  if (!element) {
    return '';
  }
  return String(element.value ?? '').trim();
}

function updateEditorHeaderTitle() {
  const locationName = editorElements.locationNameInput.value.trim();
  editorElements.editorPageTitle.textContent = locationName || 'Edit Location';
}

function updateEditorSlugPreview() {
  const slugValue = editorElements.slugInput.value.trim() || '-';
  editorElements.editorSlugPreview.textContent = slugValue;
}

function setSelectValue(selectElement, value) {
  const normalizedValue = value ?? '';
  const optionExists = Array.from(selectElement.options).some(function (option) {
    return option.value === normalizedValue;
  });

  if (!optionExists && normalizedValue !== '') {
    const option = document.createElement('option');
    option.value = normalizedValue;
    option.textContent = normalizedValue;
    selectElement.appendChild(option);
  }

  selectElement.value = normalizedValue;
}

function setSaveButtonsDisabled(isDisabled, label) {
  editorElements.saveButtons.forEach(function (button) {
    button.disabled = isDisabled;
    button.innerHTML = isDisabled
      ? `<span class="spinner-border spinner-border-sm me-2" role="status"></span>${escapeEditorHtml(label)}`
      : `<i class="fas fa-save me-2"></i>${escapeEditorHtml(label)}`;
  });
}

function showEditorAlert(message, type) {
  clearTimeout(editorState.saveTimeoutId);
  editorElements.editorAlert.className = `alert alert-${type} alert-dismissible fade show`;
  editorElements.editorAlert.innerHTML = `
    ${escapeEditorHtml(message)}
    <button type="button" class="btn-close editor-alert-close" aria-label="Close"></button>
  `;

  editorElements.editorAlert.querySelector('.editor-alert-close')?.addEventListener('click', clearEditorAlert);

  if (type !== 'danger') {
    editorState.saveTimeoutId = window.setTimeout(clearEditorAlert, 4500);
  }
}

function clearEditorAlert() {
  editorElements.editorAlert.className = 'alert d-none';
  editorElements.editorAlert.textContent = '';
}

async function fetchEditorJSON(url, options = {}) {
  const response = await fetch(url, options);
  const text = await response.text();
  let payload = null;

  try {
    payload = JSON.parse(text);
  } catch (error) {
    throw new Error('Unexpected server response. Please try again.');
  }

  if (!response.ok || !payload.success) {
    throw new Error(payload.message || 'Request failed. Please try again.');
  }

  return payload;
}

function toDateTimeLocalValue(value) {
  if (!value) {
    return '';
  }

  const normalized = String(value).replace(' ', 'T');
  const date = new Date(normalized);

  if (Number.isNaN(date.getTime())) {
    return '';
  }

  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  const hours = String(date.getHours()).padStart(2, '0');
  const minutes = String(date.getMinutes()).padStart(2, '0');
  return `${year}-${month}-${day}T${hours}:${minutes}`;
}

function toMySqlDateTime(value) {
  if (!value) {
    return '';
  }

  const normalized = String(value).trim();
  if (!normalized) {
    return '';
  }

  const [datePart, timePart = '00:00'] = normalized.split('T');
  return `${datePart} ${timePart}:00`;
}

function formatEditorDateTime(value) {
  if (!value) {
    return '--';
  }

  const parsed = new Date(String(value).replace(' ', 'T'));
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

function slugify(text) {
  return String(text || '')
    .toLowerCase()
    .replace(/[^a-z0-9\s-]/g, '')
    .trim()
    .replace(/[\s-]+/g, '-');
}

function escapeEditorHtml(value) {
  return String(value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}
