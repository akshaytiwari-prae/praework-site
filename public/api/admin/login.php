<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    pw_json(405, ['ok' => false, 'error' => 'Method not allowed']);
}

$data = pw_body();
$password = (string) ($data['password'] ?? '');

if (!pw_check_password($password)) {
    // Small delay to slow down guessing.
    usleep(400000);
    pw_json(401, ['ok' => false, 'error' => 'Incorrect password.']);
}

session_regenerate_id(true);
$_SESSION['admin'] = true;

pw_json(200, ['ok' => true, 'csrf' => $_SESSION['csrf']]);
