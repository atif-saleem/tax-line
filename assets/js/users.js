document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('addUserForm');
    if (!form) {
        return;
    }

    var modalElement = document.getElementById('addUserModal');
    var modal = bootstrap.Modal.getOrCreateInstance(modalElement);
    var modalTitle = document.getElementById('addUserModalLabel');
    var addButton = document.getElementById('addUserButton');
    var saveButton = document.getElementById('saveUserButton');
    var actionInput = document.getElementById('userFormAction');
    var userIdInput = document.getElementById('userId');
    var passwordInput = document.getElementById('userPassword');
    var passwordOptionalLabel = document.getElementById('passwordOptionalLabel');
    var formAlert = document.getElementById('modalFormAlert');
    var pageAlert = document.getElementById('userAlert');
    var csrfToken = form.elements.namedItem('csrf_token').value;

    addButton.addEventListener('click', prepareCreateMode);

    document.addEventListener('click', function (event) {
        var editButton = event.target.closest('.edit-user-button');
        if (editButton) {
            openEditModal(editButton);
            return;
        }

        var deleteButton = event.target.closest('.delete-user-button');
        if (deleteButton) {
            deleteUser(deleteButton);
        }
    });

    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        event.stopPropagation();
        form.classList.add('was-validated');

        if (!form.checkValidity()) {
            return;
        }

        setSaveLoading(true);
        hideAlert(formAlert);

        try {
            var response = await fetch(form.getAttribute('action'), {
                method: 'POST',
                body: new FormData(form),
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            var result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Unable to save the user.');
            }

            renderUserRow(result.data.user, actionInput.value === 'update');
            document.dispatchEvent(new CustomEvent('taxline:user-saved'));
            modal.hide();
            prepareCreateMode();
            showAlert(pageAlert, result.message, 'success');
        } catch (error) {
            showAlert(formAlert, error.message || 'Unable to save the user.', 'danger');
        } finally {
            setSaveLoading(false);
        }
    });

    async function openEditModal(button) {
        button.disabled = true;
        hideAlert(pageAlert);

        try {
            var response = await fetch('api/users.php?id=' + encodeURIComponent(button.dataset.userId), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            var result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Unable to load the user.');
            }

            prepareEditMode(result.data.user);
            modal.show();
        } catch (error) {
            showAlert(pageAlert, error.message || 'Unable to load the user.', 'danger');
        } finally {
            button.disabled = false;
        }
    }

    async function deleteUser(button) {
        var userName = button.dataset.userName;
        if (!window.confirm('Delete ' + userName + '? This action cannot be undone.')) {
            return;
        }

        button.disabled = true;
        hideAlert(pageAlert);

        var payload = new FormData();
        payload.append('csrf_token', csrfToken);
        payload.append('operation', 'delete');
        payload.append('user_id', button.dataset.userId);

        try {
            var response = await fetch('api/users.php', {
                method: 'POST',
                body: payload,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            var result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Unable to delete the user.');
            }

            document.querySelectorAll('tr[data-user-id="' + button.dataset.userId + '"]').forEach(function (row) {
                row.remove();
            });
            ensureEmptyRow();
            showAlert(pageAlert, result.message, 'success');
            document.dispatchEvent(new CustomEvent('taxline:user-deleted', {
                detail: { userId: String(button.dataset.userId) }
            }));
        } catch (error) {
            button.disabled = false;
            showAlert(pageAlert, error.message || 'Unable to delete the user.', 'danger');
        }
    }

    function prepareCreateMode() {
        form.reset();
        form.classList.remove('was-validated');
        actionInput.value = 'create';
        userIdInput.value = '';
        modalTitle.textContent = 'Add New User';
        passwordInput.required = true;
        passwordInput.value = '';
        passwordOptionalLabel.classList.add('d-none');
        hideAlert(formAlert);
    }

    function prepareEditMode(user) {
        prepareCreateMode();
        actionInput.value = 'update';
        userIdInput.value = user.id;
        modalTitle.textContent = 'Edit User';
        passwordInput.required = false;
        passwordOptionalLabel.classList.remove('d-none');

        setFieldValue('name', user.name);
        setFieldValue('username', user.username);
        setFieldValue('email', user.email);
        setFieldValue('cnic', user.cnic);
        setFieldValue('ntn', user.ntn);
        setFieldValue('mobile', user.mobile);
        setFieldValue('reference', user.reference);
        setFieldValue('pin', user.pin);
        setFieldValue('address', user.address);

        var companyIds = (user.company_ids || []).map(String);
        form.querySelectorAll('.company-checkbox').forEach(function (checkbox) {
            checkbox.checked = companyIds.indexOf(checkbox.value) !== -1;
        });
    }

    function setFieldValue(name, value) {
        var field = form.elements.namedItem(name);
        if (field) {
            field.value = value == null ? '' : String(value);
        }
    }

    function setSaveLoading(loading) {
        saveButton.disabled = loading;
        saveButton.innerHTML = loading
            ? '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Saving'
            : '<i class="bi bi-check2-circle me-2"></i>Save User';
    }

    function renderUserRow(user, updating) {
        var tableBody = document.getElementById('usersTableBody');
        var emptyRow = document.getElementById('emptyUsersRow');
        if (emptyRow) {
            emptyRow.remove();
        }

        var row = updating ? tableBody.querySelector('tr[data-user-id="' + user.id + '"]') : null;
        if (!row) {
            row = document.createElement('tr');
            row.dataset.userId = user.id;
            tableBody.prepend(row);
        }

        var registeredDate = new Date(Number(user.register_date) * 1000).toLocaleDateString('en-GB', {
            day: '2-digit', month: 'short', year: 'numeric'
        });

        row.innerHTML =
            '<td><strong>' + escapeHtml(user.name) + '</strong></td>' +
            '<td>' + escapeHtml(user.username) + '</td>' +
            '<td>' + escapeHtml(user.cnic) + '<small>' + escapeHtml(user.ntn) + '</small></td>' +
            '<td>' + escapeHtml(user.email) + '<small>' + escapeHtml(user.mobile || '') + '</small></td>' +
            '<td>' + escapeHtml(user.companies || 'None assigned') + '</td>' +
            '<td>' + escapeHtml(registeredDate) + '</td>' +
            '<td class="text-end"><div class="user-actions">' +
                '<button type="button" class="btn btn-sm btn-outline-info edit-user-button" data-user-id="' + escapeHtml(user.id) + '" title="Edit user"><i class="bi bi-pencil-square"></i><span>Edit</span></button>' +
                '<button type="button" class="btn btn-sm btn-outline-danger delete-user-button" data-user-id="' + escapeHtml(user.id) + '" data-user-name="' + escapeHtml(user.name) + '" title="Delete user"><i class="bi bi-trash3"></i><span>Delete</span></button>' +
            '</div></td>';
    }

    function ensureEmptyRow() {
        var tableBody = document.getElementById('usersTableBody');
        if (!tableBody.querySelector('tr[data-user-id]')) {
            tableBody.innerHTML = '<tr id="emptyUsersRow"><td colspan="7" class="empty-table">No users registered yet.</td></tr>';
        }
    }

    function showAlert(element, message, type) {
        element.className = 'alert alert-' + type;
        element.textContent = message;
        element.classList.remove('d-none');
    }

    function hideAlert(element) {
        element.classList.add('d-none');
        element.textContent = '';
    }

    function escapeHtml(value) {
        var element = document.createElement('div');
        element.textContent = String(value == null ? '' : value);
        return element.innerHTML;
    }
});
