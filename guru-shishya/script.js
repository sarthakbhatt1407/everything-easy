(function () {
    'use strict';

    const config = window.GS_APP_CONFIG || {};
    const refs = {};
    const appState = {
        csrfToken: typeof config.csrfToken === 'string' ? config.csrfToken : '',
        masterStates: Array.isArray(config.states) ? config.states.slice() : [],
        filters: {
            search: '',
            state: '',
            district: ''
        },
        pagination: {
            page: 1,
            limit: 10,
            total: 0,
            total_pages: 1,
            from: 0,
            to: 0
        },
        addresses: [],
        selectedIds: new Set(),
        summaryTotal: 0,
        pendingDeleteId: 0,
        requestSerial: 0,
        searchTimer: 0,
        noticeTimer: 0
    };

    document.addEventListener('DOMContentLoaded', init);

    function init() {
        if (!config.isAuthenticated) {
            return;
        }

        cacheReferences();
        if (!refs.addForm || !refs.tableBody) {
            return;
        }

        populateSelect(refs.addState, appState.masterStates, '', 'Select State');
        populateSelect(refs.editState, appState.masterStates, '', 'Select State');

        bindTabs();
        bindForms();
        bindFilters();
        bindTableEvents();
        bindModalEvents();
        bindNumericInputs([
            refs.pincode,
            refs.mobile1,
            refs.mobile2,
            refs.editPincode,
            refs.editMobile1,
            refs.editMobile2
        ]);

        if (config.bootError) {
            showNotice(config.bootError, 'danger', 0);
        }

        refreshAllData({ preservePage: false }).catch(handleError);
    }

    function cacheReferences() {
        refs.notice = document.getElementById('gsNotice');
        refs.totalCollected = document.getElementById('gsTotalCollected');
        refs.selectedCount = document.getElementById('gsSelectedCount');
        refs.tabCount = document.getElementById('gsTabCount');
        refs.manageSummary = document.getElementById('gsManageSummary');
        refs.selectionSummary = document.getElementById('gsSelectionSummary');
        refs.clearSelectionButton = document.getElementById('gsClearSelectionButton');
        refs.refreshButton = document.getElementById('gsRefreshButton');
        refs.printAllButton = document.getElementById('gsPrintAllButton');
        refs.printSelectedButton = document.getElementById('gsPrintSelectedButton');
        refs.searchInput = document.getElementById('gsSearchInput');
        refs.filterState = document.getElementById('gsFilterState');
        refs.filterDistrict = document.getElementById('gsFilterDistrict');
        refs.pageSize = document.getElementById('gsPageSize');
        refs.tableBody = document.getElementById('gsTableBody');
        refs.tableMeta = document.getElementById('gsTableMeta');
        refs.pagination = document.getElementById('gsPagination');
        refs.selectAllVisible = document.getElementById('gsSelectAllVisible');
        refs.addForm = document.getElementById('gsAddForm');
        refs.editForm = document.getElementById('gsEditForm');
        refs.saveButton = document.getElementById('gsSaveButton');
        refs.updateButton = document.getElementById('gsUpdateButton');
        refs.confirmDeleteButton = document.getElementById('gsConfirmDeleteButton');
        refs.deleteTarget = document.getElementById('gsDeleteTarget');
        refs.addState = document.getElementById('gsState');
        refs.editState = document.getElementById('gsEditState');
        refs.pincode = document.getElementById('gsPincode');
        refs.mobile1 = document.getElementById('gsMobile1');
        refs.mobile2 = document.getElementById('gsMobile2');
        refs.editPincode = document.getElementById('gsEditPincode');
        refs.editMobile1 = document.getElementById('gsEditMobile1');
        refs.editMobile2 = document.getElementById('gsEditMobile2');
        refs.editModal = document.getElementById('gsEditModal');
        refs.deleteModal = document.getElementById('gsDeleteModal');
        refs.editId = document.getElementById('gsEditId');
        refs.tabButtons = Array.from(document.querySelectorAll('.gs-tab-button'));
        refs.tabPanels = Array.from(document.querySelectorAll('.gs-tab-panel'));
    }

    function bindTabs() {
        refs.tabButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                setActiveTab(button.getAttribute('data-gs-tab-target') || '');
            });
        });
    }

    function bindForms() {
        refs.addForm.addEventListener('submit', async function (event) {
            event.preventDefault();
            if (!validateForm(refs.addForm)) {
                return;
            }

            setButtonBusy(refs.saveButton, true, 'Saving...');

            try {
                await requestApi('save', {
                    method: 'POST',
                    body: collectAddressPayload(refs.addForm)
                });

                refs.addForm.reset();
                refs.addState.value = '';
                refs.addForm.querySelector('[name="full_name"]').focus();
                await refreshAllData({ preservePage: false });
                showNotice('Address saved successfully.', 'success');
            } catch (error) {
                handleError(error);
            } finally {
                setButtonBusy(refs.saveButton, false);
            }
        });

        refs.editForm.addEventListener('submit', async function (event) {
            event.preventDefault();
            if (!validateForm(refs.editForm)) {
                return;
            }

            setButtonBusy(refs.updateButton, true, 'Updating...');

            try {
                await requestApi('update', {
                    method: 'POST',
                    body: collectAddressPayload(refs.editForm)
                });

                closeModal(refs.editModal);
                await refreshAllData({ preservePage: true });
                showNotice('Address updated successfully.', 'success');
            } catch (error) {
                handleError(error);
            } finally {
                setButtonBusy(refs.updateButton, false);
            }
        });
    }

    function bindFilters() {
        refs.refreshButton.addEventListener('click', function () {
            refreshAllData({ preservePage: true }).catch(handleError);
        });

        refs.searchInput.addEventListener('input', function () {
            window.clearTimeout(appState.searchTimer);
            appState.searchTimer = window.setTimeout(function () {
                appState.filters.search = refs.searchInput.value.trim();
                appState.pagination.page = 1;
                loadAddresses().catch(handleError);
            }, 280);
        });

        refs.filterState.addEventListener('change', async function () {
            appState.filters.state = refs.filterState.value;
            appState.filters.district = '';
            appState.pagination.page = 1;

            try {
                await loadFilterOptions();
                await loadAddresses();
            } catch (error) {
                handleError(error);
            }
        });

        refs.filterDistrict.addEventListener('change', function () {
            appState.filters.district = refs.filterDistrict.value;
            appState.pagination.page = 1;
            loadAddresses().catch(handleError);
        });

        refs.pageSize.addEventListener('change', function () {
            appState.pagination.limit = parseInt(refs.pageSize.value, 10) || 10;
            appState.pagination.page = 1;
            loadAddresses().catch(handleError);
        });

        refs.clearSelectionButton.addEventListener('click', function () {
            appState.selectedIds.clear();
            updateOverview();
            renderSelectAllState();
        });

        refs.printAllButton.addEventListener('click', function () {
            openPrintView('all');
        });

        refs.printSelectedButton.addEventListener('click', function () {
            openPrintView('selected');
        });

        refs.pagination.addEventListener('click', function (event) {
            const button = event.target.closest('[data-page]');
            if (!button) {
                return;
            }

            const targetPage = parseInt(button.getAttribute('data-page') || '0', 10);
            if (targetPage <= 0 || targetPage === appState.pagination.page) {
                return;
            }

            appState.pagination.page = targetPage;
            loadAddresses().catch(handleError);
        });
    }

    function bindTableEvents() {
        refs.selectAllVisible.addEventListener('change', function () {
            appState.addresses.forEach(function (address) {
                const id = Number(address.id || 0);
                if (!id) {
                    return;
                }

                if (refs.selectAllVisible.checked) {
                    appState.selectedIds.add(id);
                } else {
                    appState.selectedIds.delete(id);
                }
            });

            updateOverview();
            renderSelectAllState();
        });

        refs.tableBody.addEventListener('change', function (event) {
            const checkbox = event.target.closest('[data-gs-select-id]');
            if (!checkbox) {
                return;
            }

            const id = Number(checkbox.getAttribute('data-gs-select-id') || 0);
            if (!id) {
                return;
            }

            if (checkbox.checked) {
                appState.selectedIds.add(id);
            } else {
                appState.selectedIds.delete(id);
            }

            updateOverview();
            renderSelectAllState();
        });

        refs.tableBody.addEventListener('click', function (event) {
            const actionButton = event.target.closest('[data-gs-row-action]');
            if (!actionButton) {
                return;
            }

            const action = actionButton.getAttribute('data-gs-row-action');
            const id = Number(actionButton.getAttribute('data-id') || 0);
            if (!id) {
                return;
            }

            if (action === 'edit') {
                openEditModal(id).catch(handleError);
                return;
            }

            if (action === 'delete') {
                openDeleteModal(id, actionButton.getAttribute('data-name') || 'Selected address');
            }
        });
    }

    function bindModalEvents() {
        document.querySelectorAll('[data-gs-close-edit-modal]').forEach(function (element) {
            element.addEventListener('click', function () {
                closeModal(refs.editModal);
            });
        });

        document.querySelectorAll('[data-gs-close-delete-modal]').forEach(function (element) {
            element.addEventListener('click', function () {
                closeModal(refs.deleteModal);
            });
        });

        refs.confirmDeleteButton.addEventListener('click', async function () {
            if (!appState.pendingDeleteId) {
                closeModal(refs.deleteModal);
                return;
            }

            setButtonBusy(refs.confirmDeleteButton, true, 'Deleting...');

            try {
                await requestApi('delete', {
                    method: 'POST',
                    body: {
                        id: appState.pendingDeleteId
                    }
                });

                appState.selectedIds.delete(appState.pendingDeleteId);
                appState.pendingDeleteId = 0;
                closeModal(refs.deleteModal);
                await refreshAllData({ preservePage: true });
                showNotice('Address deleted successfully.', 'success');
            } catch (error) {
                handleError(error);
            } finally {
                setButtonBusy(refs.confirmDeleteButton, false);
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape') {
                return;
            }

            if (!refs.editModal.hidden) {
                closeModal(refs.editModal);
            }

            if (!refs.deleteModal.hidden) {
                closeModal(refs.deleteModal);
            }
        });
    }

    function bindNumericInputs(inputs) {
        inputs.forEach(function (input) {
            if (!input) {
                return;
            }

            input.addEventListener('input', function () {
                const maxLength = parseInt(input.getAttribute('maxlength') || '50', 10);
                input.value = input.value.replace(/\D+/g, '').slice(0, maxLength);
            });
        });
    }

    async function refreshAllData(options) {
        const settings = options || {};
        if (!settings.preservePage) {
            appState.pagination.page = 1;
        }

        await loadFilterOptions();
        await loadAddresses();
    }

    async function loadFilterOptions() {
        const data = await requestApi('filters', {
            query: {
                state: appState.filters.state
            }
        });

        const states = Array.isArray(data.states) ? data.states.filter(Boolean) : [];
        const districts = Array.isArray(data.districts) ? data.districts.filter(Boolean) : [];
        appState.summaryTotal = Number(data.summary && data.summary.total_addresses ? data.summary.total_addresses : 0);

        if (appState.filters.state && states.indexOf(appState.filters.state) === -1) {
            appState.filters.state = '';
            appState.filters.district = '';
        }

        populateSelect(refs.filterState, states, appState.filters.state, 'All States');
        refs.filterState.value = appState.filters.state;

        if (appState.filters.state === '') {
            appState.filters.district = '';
            populateSelect(refs.filterDistrict, [], '', 'All Districts');
            refs.filterDistrict.disabled = true;
        } else {
            if (appState.filters.district && districts.indexOf(appState.filters.district) === -1) {
                appState.filters.district = '';
            }

            populateSelect(refs.filterDistrict, districts, appState.filters.district, 'All Districts');
            refs.filterDistrict.disabled = false;
            refs.filterDistrict.value = appState.filters.district;
        }

        updateOverview();
    }

    async function loadAddresses() {
        appState.filters.search = refs.searchInput.value.trim();
        renderLoadingState();

        const requestSerial = ++appState.requestSerial;
        const data = await requestApi('list', {
            query: {
                page: appState.pagination.page,
                limit: appState.pagination.limit,
                search: appState.filters.search,
                state: appState.filters.state,
                district: appState.filters.district
            }
        });

        if (requestSerial !== appState.requestSerial) {
            return;
        }

        appState.addresses = Array.isArray(data.addresses) ? data.addresses : [];
        appState.pagination = normalizePagination(data.pagination);

        renderTable();
        renderPagination();
        updateOverview();
    }

    function renderLoadingState() {
        refs.tableBody.innerHTML = '<tr><td colspan="8" class="gs-table-empty">Loading saved addresses...</td></tr>';
        refs.tableMeta.textContent = 'Loading saved addresses...';
        refs.pagination.innerHTML = '';
    }

    function renderTable() {
        if (appState.addresses.length === 0) {
            const emptyText = hasActiveFilters()
                ? 'No matching addresses were found for the current filters.'
                : 'No addresses have been saved yet.';
            refs.tableBody.innerHTML = '<tr><td colspan="8" class="gs-table-empty">' + escapeHtml(emptyText) + '</td></tr>';
            renderSelectAllState();
            return;
        }

        refs.tableBody.innerHTML = appState.addresses.map(function (address) {
            const id = Number(address.id || 0);
            const fullName = escapeHtml(address.full_name || '');
            const district = escapeHtml(address.district || '');
            const state = escapeHtml(address.state || '');
            const pincode = escapeHtml(address.pincode || '');
            const mobile1 = escapeHtml(address.mobile_1 || '');
            const mobile2 = escapeHtml(address.mobile_2 || '');
            const specialNote = String(address.special_note || '').trim();
            const selected = appState.selectedIds.has(id) ? ' checked' : '';

            return '' +
                '<tr>' +
                    '<td>' +
                        '<label class="gs-checkbox-wrap">' +
                            '<input type="checkbox" data-gs-select-id="' + id + '"' + selected + '>' +
                            '<span>Select</span>' +
                        '</label>' +
                    '</td>' +
                    '<td><div class="gs-row-name">' + fullName + '</div></td>' +
                    '<td>' + renderAddressCell(address, specialNote) + '</td>' +
                    '<td><div class="gs-row-location">' + district + '</div></td>' +
                    '<td><div class="gs-row-location">' + state + '</div></td>' +
                    '<td><div class="gs-row-location">' + pincode + '</div></td>' +
                    '<td>' +
                        '<div class="gs-row-mobile">' +
                            (mobile1 ? '<div><strong>M1:</strong> ' + mobile1 + '</div>' : '') +
                            (mobile2 ? '<div><strong>M2:</strong> ' + mobile2 + '</div>' : '') +
                            (!mobile1 && !mobile2 ? '<div>-</div>' : '') +
                        '</div>' +
                    '</td>' +
                    '<td>' +
                        '<div class="gs-table-actions">' +
                            '<button class="gs-table-action" type="button" data-gs-row-action="edit" data-id="' + id + '">Edit</button>' +
                            '<button class="gs-table-action gs-table-action-delete" type="button" data-gs-row-action="delete" data-id="' + id + '" data-name="' + fullName + '">Delete</button>' +
                        '</div>' +
                    '</td>' +
                '</tr>';
        }).join('');

        renderSelectAllState();
    }

    function renderAddressCell(address, specialNote) {
        const lines = [];
        const houseFlat = String(address.house_flat_no || '').trim();
        const addressBody = String(address.address || '').trim();

        if (houseFlat) {
            lines.push('<div>' + escapeHtml(houseFlat) + '</div>');
        }

        if (addressBody) {
            addressBody.split(/\r\n|\n|\r/).forEach(function (line) {
                const trimmedLine = line.trim();
                if (trimmedLine) {
                    lines.push('<div>' + escapeHtml(trimmedLine) + '</div>');
                }
            });
        }

        if (lines.length === 0) {
            lines.push('<div>-</div>');
        }

        if (specialNote) {
            lines.push('<div class="gs-row-address-note">Note: ' + escapeHtml(specialNote) + '</div>');
        }

        return '<div class="gs-row-address">' + lines.join('') + '</div>';
    }

    function renderPagination() {
        const totalPages = Number(appState.pagination.total_pages || 1);
        const currentPage = Number(appState.pagination.page || 1);

        if (totalPages <= 1) {
            refs.pagination.innerHTML = '';
            return;
        }

        const items = buildPaginationItems(totalPages, currentPage);
        const fragments = [];

        if (currentPage > 1) {
            fragments.push(
                '<button class="gs-page-button" type="button" data-page="' + (currentPage - 1) + '">Prev</button>'
            );
        }

        items.forEach(function (item) {
            if (item === '...') {
                fragments.push('<span class="gs-page-ellipsis">...</span>');
                return;
            }

            const activeClass = item === currentPage ? ' is-active' : '';
            fragments.push(
                '<button class="gs-page-button' + activeClass + '" type="button" data-page="' + item + '">' + item + '</button>'
            );
        });

        if (currentPage < totalPages) {
            fragments.push(
                '<button class="gs-page-button" type="button" data-page="' + (currentPage + 1) + '">Next</button>'
            );
        }

        refs.pagination.innerHTML = fragments.join('');
    }

    function buildPaginationItems(totalPages, currentPage) {
        if (totalPages <= 7) {
            const allPages = [];
            for (let page = 1; page <= totalPages; page += 1) {
                allPages.push(page);
            }
            return allPages;
        }

        const pages = [1];
        if (currentPage > 3) {
            pages.push('...');
        }

        for (let page = currentPage - 1; page <= currentPage + 1; page += 1) {
            if (page > 1 && page < totalPages) {
                pages.push(page);
            }
        }

        if (currentPage < totalPages - 2) {
            pages.push('...');
        }

        pages.push(totalPages);
        return pages;
    }

    async function openEditModal(id) {
        const data = await requestApi('getOne', {
            query: {
                id: id
            }
        });

        const address = data.address || {};
        refs.editId.value = String(address.id || '');
        setFormValue(refs.editForm, 'full_name', address.full_name || '');
        setFormValue(refs.editForm, 'house_flat_no', address.house_flat_no || '');
        setFormValue(refs.editForm, 'district', address.district || '');
        setFormValue(refs.editForm, 'address', address.address || '');
        setFormValue(refs.editForm, 'state', address.state || '');
        setFormValue(refs.editForm, 'pincode', address.pincode || '');
        setFormValue(refs.editForm, 'mobile_1', address.mobile_1 || '');
        setFormValue(refs.editForm, 'mobile_2', address.mobile_2 || '');
        setFormValue(refs.editForm, 'special_note', address.special_note || '');

        openModal(refs.editModal);
        const firstInput = refs.editForm.querySelector('[name="full_name"]');
        if (firstInput) {
            firstInput.focus();
        }
    }

    function openDeleteModal(id, name) {
        appState.pendingDeleteId = id;
        refs.deleteTarget.textContent = name || 'Selected address';
        openModal(refs.deleteModal);
    }

    function openModal(modal) {
        if (!modal) {
            return;
        }

        modal.hidden = false;
        document.body.classList.add('gs-modal-open');
    }

    function closeModal(modal) {
        if (!modal) {
            return;
        }

        modal.hidden = true;
        appState.pendingDeleteId = modal === refs.deleteModal ? 0 : appState.pendingDeleteId;
        if (modal === refs.deleteModal) {
            refs.deleteTarget.textContent = 'Selected address';
        }

        if (refs.editModal.hidden && refs.deleteModal.hidden) {
            document.body.classList.remove('gs-modal-open');
        }
    }

    function setActiveTab(target) {
        refs.tabButtons.forEach(function (button) {
            const isActive = button.getAttribute('data-gs-tab-target') === target;
            button.classList.toggle('is-active', isActive);
        });

        refs.tabPanels.forEach(function (panel) {
            const isActive = panel.getAttribute('data-gs-tab-panel') === target;
            panel.classList.toggle('is-active', isActive);
        });
    }

    function updateOverview() {
        const total = Number(appState.summaryTotal || 0);
        const selectedCount = appState.selectedIds.size;
        const currentTotal = Number(appState.pagination.total || 0);
        const from = Number(appState.pagination.from || 0);
        const to = Number(appState.pagination.to || 0);
        const summaryText = total === 1 ? '1 Address Collected' : total + ' Addresses Collected';

        refs.totalCollected.textContent = String(total);
        refs.tabCount.textContent = String(total);
        refs.selectedCount.textContent = String(selectedCount);
        refs.manageSummary.textContent = summaryText;
        refs.printSelectedButton.disabled = selectedCount === 0;
        refs.clearSelectionButton.hidden = selectedCount === 0;
        refs.selectionSummary.textContent = selectedCount === 0
            ? 'No addresses selected'
            : selectedCount + ' address' + (selectedCount === 1 ? '' : 'es') + ' selected for print';

        if (currentTotal === 0) {
            refs.tableMeta.textContent = hasActiveFilters()
                ? 'No matching addresses found.'
                : 'No addresses saved yet.';
        } else {
            refs.tableMeta.textContent =
                'Showing ' + from + '-' + to + ' of ' + currentTotal + ' matching address' + (currentTotal === 1 ? '' : 'es') + '.';
        }
    }

    function renderSelectAllState() {
        const visibleIds = appState.addresses.map(function (address) {
            return Number(address.id || 0);
        }).filter(Boolean);

        const selectedVisible = visibleIds.filter(function (id) {
            return appState.selectedIds.has(id);
        }).length;

        refs.selectAllVisible.checked = visibleIds.length > 0 && selectedVisible === visibleIds.length;
        refs.selectAllVisible.indeterminate = selectedVisible > 0 && selectedVisible < visibleIds.length;
    }

    function collectAddressPayload(form) {
        const formData = new FormData(form);
        return {
            id: String(formData.get('id') || '').trim(),
            full_name: String(formData.get('full_name') || '').trim(),
            house_flat_no: String(formData.get('house_flat_no') || '').trim(),
            address: String(formData.get('address') || '').trim(),
            district: String(formData.get('district') || '').trim(),
            state: String(formData.get('state') || '').trim(),
            pincode: String(formData.get('pincode') || '').trim(),
            mobile_1: String(formData.get('mobile_1') || '').trim(),
            mobile_2: String(formData.get('mobile_2') || '').trim(),
            special_note: String(formData.get('special_note') || '').trim()
        };
    }

    function validateForm(form) {
        if (!form.checkValidity()) {
            form.reportValidity();
            return false;
        }

        return true;
    }

    function populateSelect(select, values, selectedValue, placeholder) {
        if (!select) {
            return;
        }

        const options = ['<option value="">' + escapeHtml(placeholder) + '</option>'];
        values.forEach(function (value) {
            const safeValue = escapeHtml(value);
            const selected = value === selectedValue ? ' selected' : '';
            options.push('<option value="' + safeValue + '"' + selected + '>' + safeValue + '</option>');
        });

        select.innerHTML = options.join('');
    }

    function setFormValue(form, fieldName, value) {
        const field = form.elements[fieldName];
        if (!field) {
            return;
        }

        field.value = value;
    }

    function normalizePagination(pagination) {
        const source = pagination || {};
        return {
            page: Number(source.page || 1),
            limit: Number(source.limit || appState.pagination.limit || 10),
            total: Number(source.total || 0),
            total_pages: Number(source.total_pages || 1),
            from: Number(source.from || 0),
            to: Number(source.to || 0)
        };
    }

    function hasActiveFilters() {
        return Boolean(appState.filters.search || appState.filters.state || appState.filters.district);
    }

    function openPrintView(mode) {
        if (mode === 'selected' && appState.selectedIds.size === 0) {
            showNotice('Select at least one address before printing selected records.', 'info');
            return;
        }

        const url = new URL('index.php', window.location.href);
        url.searchParams.set('view', 'print');
        url.searchParams.set('mode', mode);
        url.searchParams.set('autoprint', '1');

        if (mode === 'selected') {
            url.searchParams.set('ids', Array.from(appState.selectedIds).join(','));
        } else {
            if (appState.filters.search) {
                url.searchParams.set('search', appState.filters.search);
            }
            if (appState.filters.state) {
                url.searchParams.set('state', appState.filters.state);
            }
            if (appState.filters.district) {
                url.searchParams.set('district', appState.filters.district);
            }
        }

        const popup = window.open(url.toString(), '_blank', 'noopener');
        if (!popup) {
            window.location.href = url.toString();
        }
    }

    async function requestApi(action, options) {
        const settings = options || {};
        const url = new URL('index.php', window.location.href);
        url.searchParams.set('action', action);

        if (settings.query) {
            Object.keys(settings.query).forEach(function (key) {
                const value = settings.query[key];
                if (value !== '' && value !== null && typeof value !== 'undefined') {
                    url.searchParams.set(key, String(value));
                }
            });
        }

        const fetchOptions = {
            method: settings.method || 'GET',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        };

        if (settings.body) {
            fetchOptions.headers['Content-Type'] = 'application/json';
            fetchOptions.body = JSON.stringify(Object.assign({}, settings.body, {
                csrf_token: appState.csrfToken
            }));
        }

        const response = await fetch(url.toString(), fetchOptions);
        let payload = null;

        try {
            payload = await response.json();
        } catch (error) {
            payload = null;
        }

        if (!response.ok || !payload || payload.success !== true) {
            const message = payload && payload.message ? payload.message : 'The request could not be completed.';
            const error = new Error(message);
            error.status = response.status;
            throw error;
        }

        return payload.data || {};
    }

    function showNotice(message, type, duration) {
        if (!refs.notice) {
            return;
        }

        refs.notice.hidden = false;
        refs.notice.className = 'gs-notice gs-notice-' + (type || 'info');
        refs.notice.textContent = message;

        window.clearTimeout(appState.noticeTimer);
        if (duration === 0) {
            return;
        }

        appState.noticeTimer = window.setTimeout(function () {
            refs.notice.hidden = true;
        }, typeof duration === 'number' ? duration : 4200);
    }

    function handleError(error) {
        const message = error && error.message ? error.message : 'Something went wrong. Please try again.';
        showNotice(message, 'danger');

        if (error && (error.status === 401 || error.status === 419)) {
            window.setTimeout(function () {
                window.location.href = 'index.php';
            }, 1400);
        }
    }

    function setButtonBusy(button, isBusy, busyText) {
        if (!button) {
            return;
        }

        if (!button.dataset.originalLabel) {
            button.dataset.originalLabel = button.textContent;
        }

        button.disabled = isBusy;
        button.textContent = isBusy ? busyText : button.dataset.originalLabel;
    }

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }
}());
