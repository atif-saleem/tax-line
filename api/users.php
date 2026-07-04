<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__) . '/inc/session.php';
require_once dirname(__DIR__) . '/inc/UserClass.php';

function sendJson(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

if (!isset($_SESSION['taxline_authenticated']) || $_SESSION['taxline_authenticated'] !== true) {
    sendJson(401, ['success' => false, 'message' => 'Authentication required.']);
}

if (($_SESSION['view_value'] ?? false) !== true) {
    sendJson(403, ['success' => false, 'message' => 'Administrator access is required.']);
}

function fetchUserRow(PDO $db, int $userId): array
{
    $stmt = $db->prepare(
        'SELECT u.id, u.name, u.username, u.cnic, u.ntn, u.mobile, u.email,
                u.address, u.reference, u.pin, u.register_date,
                COALESCE(GROUP_CONCAT(c.company_name ORDER BY c.company_name SEPARATOR ", "), "") AS companies
         FROM users u
         LEFT JOIN companies_users cu ON cu.user_id = u.id
         LEFT JOIN companies c ON c.id = cu.company_id
         WHERE u.id = :user_id
         GROUP BY u.id
         LIMIT 1'
    );
    $stmt->execute([':user_id' => $userId]);
    return $stmt->fetch() ?: [];
}

$db = Database::getConnection();
$userService = new UserClass($db);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $userId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$userId) {
        sendJson(422, ['success' => false, 'message' => 'A valid user ID is required.']);
    }

    $user = fetchUserRow($db, (int) $userId);
    if ($user === []) {
        sendJson(404, ['success' => false, 'message' => 'User not found.']);
    }

    $companyStmt = $db->prepare('SELECT company_id FROM companies_users WHERE user_id = :user_id');
    $companyStmt->execute([':user_id' => (int) $userId]);
    $user['company_ids'] = array_map('intval', $companyStmt->fetchAll(PDO::FETCH_COLUMN));

    sendJson(200, ['success' => true, 'data' => ['user' => $user]]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson(405, ['success' => false, 'message' => 'Method not allowed.']);
}

$csrfToken = (string) ($_POST['csrf_token'] ?? '');
$sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
if ($sessionToken === '' || !hash_equals($sessionToken, $csrfToken)) {
    sendJson(419, ['success' => false, 'message' => 'The security token is invalid or expired.']);
}

$action = (string) ($_POST['operation'] ?? 'create');

if ($action === 'delete') {
    $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$userId) {
        sendJson(422, ['success' => false, 'message' => 'A valid user ID is required.']);
    }

    $result = $userService->deleteUser((int) $userId);
    sendJson($result['success'] ? 200 : 422, $result);
}

$input = [
    'name' => trim((string) ($_POST['name'] ?? '')),
    'username' => trim((string) ($_POST['username'] ?? '')),
    'password' => (string) ($_POST['password'] ?? ''),
    'cnic' => trim((string) ($_POST['cnic'] ?? '')),
    'ntn' => trim((string) ($_POST['ntn'] ?? '')),
    'mobile' => trim((string) ($_POST['mobile'] ?? '')),
    'email' => trim((string) ($_POST['email'] ?? '')),
    'address' => trim((string) ($_POST['address'] ?? '')),
    'reference' => trim((string) ($_POST['reference'] ?? '')),
    'pin' => trim((string) ($_POST['pin'] ?? '')),
];

if ($action === 'update' && $input['password'] === '') {
    unset($input['password']);
}

$companyIds = $_POST['company_ids'] ?? [];
if (!is_array($companyIds)) {
    $companyIds = [];
}

$userId = 0;
if ($action === 'update') {
    $userId = (int) filter_var($_POST['user_id'] ?? 0, FILTER_VALIDATE_INT);
    if ($userId <= 0) {
        sendJson(422, ['success' => false, 'message' => 'A valid user ID is required.']);
    }
    $result = $userService->updateUserWithCompanies($userId, $input, $companyIds);
} else {
    $result = $userService->registerUserWithCompanies($input, $companyIds);
}

if (!$result['success']) {
    sendJson(422, $result);
}

$userId = (int) $result['data']['user_id'];
$user = fetchUserRow($db, $userId);

sendJson($action === 'update' ? 200 : 201, [
    'success' => true,
    'message' => $action === 'update' ? 'User updated successfully.' : 'User created successfully.',
    'data' => ['user' => $user],
]);
