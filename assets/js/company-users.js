document.addEventListener('DOMContentLoaded', function () {
    var cardButtons = document.querySelectorAll('.module-card-button');
    var modalElement = document.getElementById('companyUsersModal');

    if (!modalElement || cardButtons.length === 0) {
        return;
    }

    var modal = bootstrap.Modal.getOrCreateInstance(modalElement);
    var modalTitle = document.getElementById('companyUsersModalLabel');
    var loading = document.getElementById('companyUsersLoading');
    var alertBox = document.getElementById('companyUsersAlert');
    var emptyState = document.getElementById('companyUsersEmpty');
    var emptyText = document.getElementById('companyUsersEmptyText');
    var content = document.getElementById('companyUsersContent');
    var meta = document.getElementById('companyUsersMeta');
    var tableBody = document.getElementById('companyUsersTableBody');
    var searchInput = document.getElementById('companyUserSearch');
    var clearSearchButton = document.getElementById('clearCompanyUserSearch');
    var searchEmpty = document.getElementById('companyUsersSearchEmpty');
    var canManageUsers = modalElement.dataset.canManageUsers === '1';

    cardButtons.forEach(function (card) {
        card.addEventListener('click', function () {
            loadCompanyUsers(card.dataset.companyName);
        });
    });

    searchInput.addEventListener('input', filterUsers);
    clearSearchButton.addEventListener('click', function () {
        searchInput.value = '';
        filterUsers();
        searchInput.focus();
    });

    tableBody.addEventListener('click', function (event) {
        if (event.target.closest('.edit-user-button')) {
            modal.hide();
        }
    });

    document.addEventListener('taxline:user-deleted', function () {
        if (tableBody.querySelectorAll('tr[data-user-id]').length === 0) {
            content.classList.add('d-none');
            emptyText.textContent = 'No users for ' + modalTitle.textContent + '.';
            emptyState.classList.remove('d-none');
        }
        refreshCompanyCounts();
    });

    document.addEventListener('taxline:user-saved', refreshCompanyCounts);

    async function loadCompanyUsers(companyName) {
        resetModal(companyName);
        modal.show();

        try {
            var response = await fetch('api/company_users.php?company_name=' + encodeURIComponent(companyName), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            var result = await parseJsonResponse(response);

            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Unable to load company users.');
            }

            renderCompany(result.data.company);
            renderUsers(result.data.users, result.data.company.company_name);
        } catch (error) {
            loading.classList.add('d-none');
            alertBox.textContent = error.message || 'Unable to load company users.';
            alertBox.classList.remove('d-none');
        }
    }

    function resetModal(companyName) {
        modalTitle.textContent = companyName;
        loading.classList.remove('d-none');
        alertBox.classList.add('d-none');
        emptyState.classList.add('d-none');
        content.classList.add('d-none');
        tableBody.innerHTML = '';
        meta.innerHTML = '';
        searchInput.value = '';
        searchEmpty.classList.add('d-none');
    }

    function renderCompany(company) {
        meta.innerHTML =
            '<div><span>Company ID</span><strong>' + escapeHtml(company.id) + '</strong></div>' +
            '<div><span>NTN</span><strong>' + escapeHtml(company.ntn) + '</strong></div>' +
            '<div><span>Registration</span><strong>' + escapeHtml(company.registration_number || 'Not specified') + '</strong></div>';
    }

    function renderUsers(users, companyName) {
        loading.classList.add('d-none');

        if (!Array.isArray(users) || users.length === 0) {
            emptyText.textContent = 'No users for ' + companyName + '.';
            emptyState.classList.remove('d-none');
            return;
        }

        users.forEach(function (user) {
            var row = document.createElement('tr');
            row.dataset.userId = user.id;
            row.dataset.searchValue = normalizeSearch(user.cnic + ' ' + user.ntn);
            var registeredDate = new Date(Number(user.register_date) * 1000).toLocaleDateString('en-GB', {
                day: '2-digit', month: 'short', year: 'numeric'
            });

            row.innerHTML =
                '<td><strong>' + escapeHtml(user.name) + '</strong></td>' +
                '<td>' + escapeHtml(user.username) + '</td>' +
                '<td>' + escapeHtml(user.cnic) + '<small>' + escapeHtml(user.ntn) + '</small></td>' +
                '<td>' + escapeHtml(user.email) + '<small>' + escapeHtml(user.mobile || '') + '</small></td>' +
                '<td>' + escapeHtml(registeredDate) + '</td>' +
                (canManageUsers
                    ? '<td class="text-end"><div class="user-actions">' +
                        '<button type="button" class="btn btn-sm btn-outline-info edit-user-button" data-user-id="' + escapeHtml(user.id) + '" title="Edit user"><i class="bi bi-pencil-square"></i><span>Edit</span></button>' +
                        '<button type="button" class="btn btn-sm btn-outline-danger delete-user-button" data-user-id="' + escapeHtml(user.id) + '" data-user-name="' + escapeHtml(user.name) + '" title="Delete user"><i class="bi bi-trash3"></i><span>Delete</span></button>' +
                    '</div></td>'
                    : '');
            tableBody.appendChild(row);
        });

        content.classList.remove('d-none');
    }

    function filterUsers() {
        var query = normalizeSearch(searchInput.value);
        var rows = tableBody.querySelectorAll('tr[data-user-id]');
        var visibleCount = 0;

        rows.forEach(function (row) {
            var matches = query === '' || row.dataset.searchValue.includes(query);
            row.classList.toggle('d-none', !matches);
            if (matches) {
                visibleCount += 1;
            }
        });

        searchEmpty.classList.toggle('d-none', visibleCount !== 0 || rows.length === 0);
    }

    function normalizeSearch(value) {
        return String(value || '').toLowerCase().replace(/[^a-z0-9]/g, '');
    }

    async function refreshCompanyCounts() {
        try {
            var response = await fetch('api/company_counts.php', {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            var result = await parseJsonResponse(response);

            if (!response.ok || !result.success) {
                return;
            }

            document.querySelectorAll('[data-company-count]').forEach(function (counter) {
                var companyName = counter.dataset.companyCount;
                counter.textContent = String(result.data.counts[companyName] || 0);
            });
        } catch (error) {
            console.error('Unable to refresh company counts.', error);
        }
    }

    async function parseJsonResponse(response) {
        var contentType = response.headers.get('content-type') || '';
        if (!contentType.includes('application/json')) {
            throw new Error('The server returned an invalid response. Please sign in again.');
        }
        return response.json();
    }

    function escapeHtml(value) {
        var element = document.createElement('div');
        element.textContent = String(value == null ? '' : value);
        return element.innerHTML;
    }
});
