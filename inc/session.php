<?php

declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    $sessionDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'sessions';

    if (!is_dir($sessionDirectory) && !mkdir($sessionDirectory, 0755, true) && !is_dir($sessionDirectory)) {
        throw new RuntimeException('Unable to create the session storage directory.');
    }

    if (!is_writable($sessionDirectory)) {
        throw new RuntimeException('The session storage directory is not writable.');
    }

    session_save_path($sessionDirectory);
    session_name('TAXLINESESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}
