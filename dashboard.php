<?php

declare(strict_types=1);

require_once __DIR__ . '/inc/session.php';
require_once __DIR__ . '/inc/db_connect.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (isset($_GET['logout'])) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
    header('Location: login.php');
    exit;
}

if (!isset($_SESSION['taxline_authenticated']) || $_SESSION['taxline_authenticated'] !== true) {
    header('Location: login.php');
    exit;
}

$operatorName = htmlspecialchars((string) ($_SESSION['operator_name'] ?? 'Tax Line Operator'), ENT_QUOTES, 'UTF-8');
$operatorRole = htmlspecialchars((string) ($_SESSION['operator_role'] ?? 'Standard User'), ENT_QUOTES, 'UTF-8');
$isAdminView = ($_SESSION['view_value'] ?? false) === true;
$accessLabel = $isAdminView ? 'Active Master Admin' : 'Restricted Standard Account';
$accessClass = $isAdminView ? 'status-admin' : 'status-standard';

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$companies = [];
$users = [];
$companyUserCounts = [];

try {
    $db = Database::getConnection();
    $countRows = $db->query(
        'SELECT c.company_name, COUNT(DISTINCT cu.user_id) AS user_count
         FROM companies c
         LEFT JOIN companies_users cu ON cu.company_id = c.id
         GROUP BY c.id, c.company_name'
    )->fetchAll();

    foreach ($countRows as $countRow) {
        $companyUserCounts[(string) $countRow['company_name']] = (int) $countRow['user_count'];
    }

    if ($isAdminView) {
        $companies = $db->query(
            'SELECT id, company_name, ntn FROM companies ORDER BY company_name ASC'
        )->fetchAll();
        $users = $db->query(
            'SELECT u.id, u.name, u.username, u.cnic, u.ntn, u.mobile, u.email,
                    u.register_date, COALESCE(GROUP_CONCAT(c.company_name ORDER BY c.company_name SEPARATOR ", "), "") AS companies
             FROM users u
             LEFT JOIN companies_users cu ON cu.user_id = u.id
             LEFT JOIN companies c ON c.id = cu.company_id
             GROUP BY u.id
             ORDER BY u.id DESC'
        )->fetchAll();
    }
} catch (Throwable $exception) {
    error_log('Dashboard data load failed: ' . $exception->getMessage());
}

$modules = [
    ['title' => 'Income Tax', 'icon' => 'bi-cash-coin', 'count' => $companyUserCounts['Income Tax'] ?? 0, 'status' => 'Annual returns and wealth statements'],
    ['title' => 'Sales Tax', 'icon' => 'bi-receipt-cutoff', 'count' => $companyUserCounts['Sales Tax'] ?? 0, 'status' => 'Monthly filing and reconciliation'],
    ['title' => 'PRA', 'icon' => 'bi-building-check', 'count' => $companyUserCounts['PRA'] ?? 0, 'status' => 'Punjab Revenue Authority tracking'],
    ['title' => 'SECP', 'icon' => 'bi-bank', 'count' => $companyUserCounts['SECP'] ?? 0, 'status' => 'Corporate compliance cases'],
    ['title' => 'LCCI', 'icon' => 'bi-award', 'count' => $companyUserCounts['LCCI'] ?? 0, 'status' => 'Chamber membership workflows'],
    ['title' => 'Trade Mark', 'icon' => 'bi-patch-check', 'count' => $companyUserCounts['Trade Mark'] ?? 0, 'status' => 'IP registration and objections'],
    ['title' => 'Firm Registration (AOP)', 'icon' => 'bi-people', 'count' => $companyUserCounts['Firm Registration (AOP)'] ?? 0, 'status' => 'Association of persons registry'],
];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tax Line | Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/style.css?v=9" rel="stylesheet">
</head>
<body class="dashboard-body">
    <nav class="top-banner">
        <div class="container-fluid px-4">
            <div class="top-banner-inner">
                <a class="dashboard-brand" href="dashboard.php" aria-label="Tax Line Dashboard">
                    <span class="brand-symbol"><i class="bi bi-shield-lock"></i></span>
                    <span>TAX LINE</span>
                </a>

                <div class="operator-stack">
                    <div class="operator-card">
                        <span class="operator-avatar"><i class="bi bi-person-badge"></i></span>
                        <div>
                            <span class="operator-name"><?php echo $operatorName; ?></span>
                            <span class="operator-role"><?php echo $operatorRole; ?></span>
                        </div>
                    </div>

                    <div class="status-pill <?php echo $accessClass; ?>">
                        <span class="pulse-dot"></span>
                        <?php echo htmlspecialchars($accessLabel, ENT_QUOTES, 'UTF-8'); ?>
                    </div>

                    <a class="btn btn-outline-light exit-btn" href="dashboard.php?logout=1">
                        <i class="bi bi-box-arrow-right me-2"></i>Exit
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <main class="dashboard-shell">
        <section class="dashboard-heading">
            <p class="eyebrow mb-2">Compliance Command Center</p>
            <div class="d-flex flex-column flex-lg-row justify-content-between gap-3">
                <div>
                    <h1>Operational Dashboard</h1>
                    <p class="muted-copy mb-0">Monitor filing queues, corporate registrations, and client compliance workflows from one control surface.</p>
                </div>
                <div class="summary-rail">
                    <div>
                        <span>Session</span>
                        <strong><?php echo $isAdminView ? 'Full Access' : 'Limited Access'; ?></strong>
                    </div>
                    <div>
                        <span>Modules</span>
                        <strong>7 Active</strong>
                    </div>
                </div>
            </div>
        </section>

        <section class="module-grid" aria-label="Tax Line service modules">
            <?php foreach ($modules as $module): ?>
                <button type="button" class="module-card module-card-button" data-company-name="<?php echo htmlspecialchars($module['title'], ENT_QUOTES, 'UTF-8'); ?>" aria-label="View users assigned to <?php echo htmlspecialchars($module['title'], ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="module-card-top">
                        <div class="module-icon">
                            <i class="bi <?php echo htmlspecialchars($module['icon'], ENT_QUOTES, 'UTF-8'); ?>"></i>
                        </div>
                        <span class="module-counter" data-company-count="<?php echo htmlspecialchars($module['title'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo (int) $module['count']; ?></span>
                    </div>
                    <h2><?php echo htmlspecialchars($module['title'], ENT_QUOTES, 'UTF-8'); ?></h2>
                    <p><?php echo htmlspecialchars($module['status'], ENT_QUOTES, 'UTF-8'); ?></p>
                    <div class="module-footer">
                        <span>Tracking Queue</span>
                        <i class="bi bi-arrow-up-right"></i>
                    </div>
                </button>
            <?php endforeach; ?>
        </section>

        <div class="modal fade" id="companyUsersModal" data-can-manage-users="<?php echo $isAdminView ? '1' : '0'; ?>" tabindex="-1" aria-labelledby="companyUsersModalLabel" aria-hidden="true">
            <div class="modal-dialog company-users-dialog modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content taxline-modal company-users-modal">
                    <div class="modal-header">
                        <div>
                            <p class="eyebrow mb-1">Assigned Client Directory</p>
                            <h2 class="modal-title" id="companyUsersModalLabel">Company Users</h2>
                        </div>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div id="companyUsersLoading" class="company-users-loading">
                            <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                            <span>Loading assigned users...</span>
                        </div>
                        <div id="companyUsersAlert" class="alert alert-danger d-none" role="alert"></div>
                        <div id="companyUsersEmpty" class="company-users-empty d-none">
                            <i class="bi bi-person-x"></i>
                            <strong id="companyUsersEmptyText">No users for this company.</strong>
                        </div>
                        <div id="companyUsersContent" class="d-none">
                            <div class="company-meta" id="companyUsersMeta"></div>
                            <div class="company-user-search">
                                <label for="companyUserSearch" class="form-label">Search by CNIC or NTN</label>
                                <div class="company-user-search-control">
                                    <i class="bi bi-search search-leading-icon" aria-hidden="true"></i>
                                    <input type="search" id="companyUserSearch" placeholder="Enter CNIC or NTN" autocomplete="off">
                                    <button type="button" class="search-clear-button" id="clearCompanyUserSearch" title="Clear search" aria-label="Clear search">
                                        <i class="bi bi-x-circle" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>
                            <div id="companyUsersSearchEmpty" class="company-search-empty d-none">No user matches this CNIC or NTN.</div>
                            <div class="table-responsive company-users-table-wrap">
                                <table class="table users-table align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th>Name</th>
                                            <th>Username</th>
                                            <th>CNIC / NTN</th>
                                            <th>Contact</th>
                                            <th>Registered</th>
                                            <?php if ($isAdminView): ?><th class="text-end">Actions</th><?php endif; ?>
                                        </tr>
                                    </thead>
                                    <tbody id="companyUsersTableBody"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($isAdminView): ?>
            <section class="users-section" aria-labelledby="usersHeading">
                <div class="section-toolbar">
                    <div>
                        <p class="eyebrow mb-2">Client Administration</p>
                        <h2 id="usersHeading">Registered Users</h2>
                    </div>
                    <button type="button" class="btn btn-primary" id="addUserButton" data-bs-toggle="modal" data-bs-target="#addUserModal">
                        <i class="bi bi-person-plus me-2"></i>Add User
                    </button>
                </div>

                <div id="userAlert" class="alert d-none" role="alert"></div>

                <div class="table-responsive users-table-wrap">
                    <table class="table users-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Username</th>
                                <th>CNIC / NTN</th>
                                <th>Contact</th>
                                <th>Companies</th>
                                <th>Registered</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="usersTableBody">
                            <?php if ($users === []): ?>
                                <tr id="emptyUsersRow"><td colspan="7" class="empty-table">No users registered yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($users as $user): ?>
                                    <tr data-user-id="<?php echo (int) $user['id']; ?>">
                                        <td><strong><?php echo htmlspecialchars((string) $user['name'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                        <td><?php echo htmlspecialchars((string) $user['username'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string) $user['cnic'], ENT_QUOTES, 'UTF-8'); ?><small><?php echo htmlspecialchars((string) $user['ntn'], ENT_QUOTES, 'UTF-8'); ?></small></td>
                                        <td><?php echo htmlspecialchars((string) $user['email'], ENT_QUOTES, 'UTF-8'); ?><small><?php echo htmlspecialchars((string) ($user['mobile'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></small></td>
                                        <td><?php echo htmlspecialchars($user['companies'] !== '' ? (string) $user['companies'] : 'None assigned', ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo date('d M Y', (int) $user['register_date']); ?></td>
                                        <td class="text-end">
                                            <div class="user-actions">
                                                <button type="button" class="btn btn-sm btn-outline-info edit-user-button" data-user-id="<?php echo (int) $user['id']; ?>" title="Edit user">
                                                    <i class="bi bi-pencil-square"></i><span>Edit</span>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-danger delete-user-button" data-user-id="<?php echo (int) $user['id']; ?>" data-user-name="<?php echo htmlspecialchars((string) $user['name'], ENT_QUOTES, 'UTF-8'); ?>" title="Delete user">
                                                    <i class="bi bi-trash3"></i><span>Delete</span>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <div class="modal fade" id="addUserModal" tabindex="-1" aria-labelledby="addUserModalLabel" aria-hidden="true">
                <div class="modal-dialog modal-xl modal-dialog-scrollable">
                    <div class="modal-content taxline-modal">
                        <form id="addUserForm" action="api/users.php" method="post" novalidate>
                            <div class="modal-header">
                                <div>
                                    <p class="eyebrow mb-1">User Administration</p>
                                    <h2 class="modal-title" id="addUserModalLabel">Add New User</h2>
                                </div>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars((string) $_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                <input type="hidden" name="operation" id="userFormAction" value="create">
                                <input type="hidden" name="user_id" id="userId" value="">
                                <div id="modalFormAlert" class="alert alert-danger d-none" role="alert"></div>

                                <fieldset class="company-selector mb-4">
                                    <legend>Companies / Departments</legend>
                                    <p>Choose one, multiple, or no company assignments.</p>
                                    <div class="company-check-grid">
                                        <?php if ($companies === []): ?>
                                            <div class="company-empty">No companies are available. Add companies to the database first.</div>
                                        <?php else: ?>
                                            <?php foreach ($companies as $company): ?>
                                                <label class="company-check" for="company<?php echo (int) $company['id']; ?>">
                                                    <input class="company-checkbox" type="checkbox" name="company_ids[]" value="<?php echo (int) $company['id']; ?>" id="company<?php echo (int) $company['id']; ?>">
                                                    <span class="company-checkbox-box" aria-hidden="true"><i class="bi bi-check-lg"></i></span>
                                                    <span>
                                                        <strong><?php echo htmlspecialchars((string) $company['company_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                                        <small><?php echo htmlspecialchars((string) $company['ntn'], ENT_QUOTES, 'UTF-8'); ?></small>
                                                    </span>
                                                </label>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </fieldset>

                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label for="userName" class="form-label">Full Name</label>
                                        <input type="text" class="form-control" id="userName" name="name" maxlength="255" required>
                                        <div class="invalid-feedback">Full name is required.</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="userUsername" class="form-label">Username</label>
                                        <input type="text" class="form-control" id="userUsername" name="username" maxlength="50" required>
                                        <div class="invalid-feedback">Username is required.</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="userPassword" class="form-label">Password <span id="passwordOptionalLabel" class="optional-label d-none">Leave blank to keep current password</span></label>
                                        <input type="password" class="form-control" id="userPassword" name="password" minlength="8" maxlength="72" required autocomplete="new-password">
                                        <div class="invalid-feedback">Use at least 8 characters.</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="userEmail" class="form-label">Email Address</label>
                                        <input type="email" class="form-control" id="userEmail" name="email" maxlength="100" required>
                                        <div class="invalid-feedback">Enter a valid email address.</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="userCnic" class="form-label">CNIC</label>
                                        <input type="text" class="form-control" id="userCnic" name="cnic" maxlength="20" required>
                                        <div class="invalid-feedback">CNIC is required.</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="userNtn" class="form-label">NTN</label>
                                        <input type="text" class="form-control" id="userNtn" name="ntn" maxlength="20" required>
                                        <div class="invalid-feedback">NTN is required.</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="userMobile" class="form-label">Mobile</label>
                                        <input type="tel" class="form-control" id="userMobile" name="mobile" maxlength="20">
                                    </div>
                                    <div class="col-md-6">
                                        <label for="userReference" class="form-label">Reference</label>
                                        <input type="text" class="form-control" id="userReference" name="reference" maxlength="255">
                                    </div>
                                    <div class="col-md-6">
                                        <label for="userPin" class="form-label">Filing PIN</label>
                                        <input type="text" class="form-control" id="userPin" name="pin" maxlength="255" autocomplete="off">
                                    </div>
                                    <div class="col-12">
                                        <label for="userAddress" class="form-label">Address</label>
                                        <textarea class="form-control" id="userAddress" name="address" rows="3"></textarea>
                                    </div>
                                </div>

                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-light" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-primary" id="saveUserButton">
                                    <i class="bi bi-check2-circle me-2"></i>Save User
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/users.js?v=6"></script>
    <script src="assets/js/company-users.js?v=3"></script>
</body>
</html>
