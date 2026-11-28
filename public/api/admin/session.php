<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    pw_json(405, ['ok' => false, 'error' => 'Method not allowed']);
}

pw_json(200, [
    'ok'            => true,
    'authenticated' => pw_admin_logged_in(),
    'csrf'          => $_SESSION['csrf'],
]);
