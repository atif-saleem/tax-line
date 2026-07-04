<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__) . '/inc/session.php';
require_once dirname(__DIR__) . '/inc/db_connect.php';

function respond(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

if (!isset($_SESSION['taxline_authenticated']) || $_SESSION['taxline_authenticated'] !== true) {
    respond(401, ['success' => false, 'message' => 'Authentication required.']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    respond(405, ['success' => false, 'message' => 'Method not allowed.']);
}

$companyName = trim((string) ($_GET['company_name'] ?? ''));
if ($companyName === '') {
    respond(422, ['success' => false, 'message' => 'Company name is required.']);
}

try {
    $db = Database::getConnection();

    $companyStmt = $db->prepare(
        'SELECT id, company_name, ntn, registration_number
         FROM companies
         WHERE company_name = :company_name
         LIMIT 1'
    );
    $companyStmt->execute([':company_name' => $companyName]);
    $company = $companyStmt->fetch();

    if (!$company) {
        respond(404, ['success' => false, 'message' => 'Company not found.']);
    }

    $usersStmt = $db->prepare(
        'SELECT u.id, u.name, u.username, u.cnic, u.ntn, u.mobile, u.email, u.register_date
         FROM companies_users cu
         INNER JOIN users u ON u.id = cu.user_id
         WHERE cu.company_id = :company_id
         ORDER BY u.name ASC, u.id ASC'
    );
    $usersStmt->execute([':company_id' => (int) $company['id']]);

    respond(200, [
        'success' => true,
        'data' => [
            'company' => $company,
            'users' => $usersStmt->fetchAll(),
        ],
    ]);
} catch (Throwable $exception) {
    error_log('Company user lookup failed: ' . $exception->getMessage());
    respond(500, ['success' => false, 'message' => 'Unable to load company users.']);
}
