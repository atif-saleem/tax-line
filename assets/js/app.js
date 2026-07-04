document.addEventListener('DOMContentLoaded', function () {
    var passwordInput = document.querySelector('input[type="password"]');

    if (passwordInput) {
        passwordInput.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                var form = passwordInput.closest('form');
                if (form) {
                    form.requestSubmit();
                }
            }
        });
    }

    if (document.getElementById('addUserForm')) {
        return;
    }

    var addUserForm = document.getElementById('addUserForm');
    if (!addUserForm) {
        return;
    }

    var saveButton = document.getElementById('saveUserButton');
    var formAlert = document.getElementById('modalFormAlert');
    var pageAlert = document.getElementById('userAlert');

    addUserForm.addEventListener('submit', async function (event) {
        event.preventDefault();
        event.stopPropagation();

        addUserForm.classList.add('was-validated');
        if (!addUserForm.checkValidity()) {
            return;
        }

        saveButton.disabled = true;
        saveButton.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Saving';
        formAlert.classList.add('d-none');

        try {
            var response = await fetch(addUserForm.action, {
                method: 'POST',
                body: new FormData(addUserForm),
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            var result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Unable to save the user.');
            }

            appendUserRow(result.data.user);
            bootstrap.Modal.getOrCreateInstance(document.getElementById('addUserModal')).hide();
            addUserForm.reset();
            addUserForm.classList.remove('was-validated');
            showAlert(pageAlert, result.message, 'success');
        } catch (error) {
            showAlert(formAlert, error.message || 'Unable to save the user.', 'danger');
        } finally {
            saveButton.disabled = false;
            saveButton.innerHTML = '<i class="bi bi-check2-circle me-2"></i>Save User';
        }
    });

    function appendUserRow(user) {
        var tableBody = document.getElementById('usersTableBody');
        var emptyRow = document.getElementById('emptyUsersRow');
        if (emptyRow) {
            emptyRow.remove();
        }

        var row = document.createElement('tr');
        var registeredDate = new Date(Number(user.register_date) * 1000).toLocaleDateString('en-GB', {
            day: '2-digit', month: 'short', year: 'numeric'
        });

        row.innerHTML =
            '<td><strong>' + escapeHtml(user.name) + '</strong></td>' +
            '<td>' + escapeHtml(user.username) + '</td>' +
            '<td>' + escapeHtml(user.cnic) + '<small>' + escapeHtml(user.ntn) + '</small></td>' +
            '<td>' + escapeHtml(user.email) + '<small>' + escapeHtml(user.mobile || '') + '</small></td>' +
            '<td>' + escapeHtml(user.companies || 'None assigned') + '</td>' +
            '<td>' + escapeHtml(registeredDate) + '</td>';

        tableBody.prepend(row);
    }

    function showAlert(element, message, type) {
        element.className = 'alert alert-' + type;
        element.textContent = message;
        element.classList.remove('d-none');
    }

    function escapeHtml(value) {
        var text = document.createElement('div');
        text.textContent = String(value == null ? '' : value);
        return text.innerHTML;
    }
});
