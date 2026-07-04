<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__) . '/inc/session.php';
require_once dirname(__DIR__) . '/inc/db_connect.php';

if (!isset($_SESSION['taxline_authenticated']) || $_SESSION['taxline_authenticated'] !== true) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Authentication required.']);
    exit;
}

try {
    $db = Database::getConnection();
    $rows = $db->query(
        'SELECT c.company_name, COUNT(DISTINCT cu.user_id) AS user_count
         FROM companies c
         LEFT JOIN companies_users cu ON cu.company_id = c.id
         GROUP BY c.id, c.company_name'
    )->fetchAll();

    $counts = [];
    foreach ($rows as $row) {
        $counts[(string) $row['company_name']] = (int) $row['user_count'];
    }

    echo json_encode(['success' => true, 'data' => ['counts' => $counts]], JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    error_log('Company count lookup failed: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to load company counts.']);
}
