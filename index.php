<?php

declare(strict_types=1);

require_once __DIR__ . '/inc/session.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (isset($_SESSION['taxline_authenticated']) && $_SESSION['taxline_authenticated'] === true) {
    header('Location: dashboard.php');
    exit;
}

header('Location: login.php');
exit;
