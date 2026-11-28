<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
pw_require_admin();

$editable = [
    'notification_email', 'contact_email', 'from_email', 'from_name', 'mail_subject',
    'auto_reply_enabled', 'auto_reply_subject', 'auto_reply_body',
    'min_services', 'services', 'based_in', 'response_time',
    'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'smtp_pass',
];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $settings = pw_settings();
    $out = [];
    foreach ($editable as $key) {
        $out[$key] = $settings[$key] ?? '';
    }
    $out['services'] = pw_services();
    $out['smtp_pass'] = '';
    $out['smtp_pass_set'] = ($settings['smtp_pass'] ?? '') !== '';
    pw_json(200, ['ok' => true, 'settings' => $out]);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    pw_json(405, ['ok' => false, 'error' => 'Method not allowed']);
}

$data = pw_body();
$incoming = $data['settings'] ?? [];
if (!is_array($incoming)) {
    pw_json(422, ['ok' => false, 'error' => 'Invalid settings payload']);
}

$errors = [];

foreach (['notification_email', 'contact_email', 'from_email'] as $key) {
    if (isset($incoming[$key]) && $incoming[$key] !== '' && !filter_var($incoming[$key], FILTER_VALIDATE_EMAIL)) {
        $errors[$key] = 'Enter a valid email address.';
    }
}

if (isset($incoming['min_services'])) {
    $incoming['min_services'] = (string) max(1, min(20, (int) $incoming['min_services']));
}

if (isset($incoming['services'])) {
    $services = $incoming['services'];
    if (is_string($services)) {
        $services = preg_split('/\r\n|\r|\n|,/', $services) ?: [];
    }
    $services = array_values(array_filter(array_map(static fn ($s) => trim((string) $s), (array) $services)));
    if (count($services) < 1) {
        $errors['services'] = 'Add at least one service option.';
    }
    $incoming['services'] = json_encode($services, JSON_UNESCAPED_UNICODE);
}

if (isset($incoming['smtp_secure']) && !in_array($incoming['smtp_secure'], ['ssl', 'tls', 'none'], true)) {
    $incoming['smtp_secure'] = 'ssl';
}

if (isset($incoming['auto_reply_enabled'])) {
    $incoming['auto_reply_enabled'] = $incoming['auto_reply_enabled'] ? '1' : '0';
}

if ($errors) {
    pw_json(422, ['ok' => false, 'error' => 'Please check the settings.', 'errors' => $errors]);
}

foreach ($editable as $key) {
    if (!array_key_exists($key, $incoming)) {
        continue;
    }
    // Never blank out a stored SMTP password from the masked form field.
    if ($key === 'smtp_pass' && trim((string) $incoming[$key]) === '') {
        continue;
    }
    pw_save_setting($key, (string) $incoming[$key]);
}

$newPassword = trim((string) ($data['new_password'] ?? ''));
if ($newPassword !== '') {
    if (strlen($newPassword) < 6) {
        pw_json(422, ['ok' => false, 'error' => 'New password must be at least 6 characters.']);
    }
    pw_save_setting('admin_password_hash', password_hash($newPassword, PASSWORD_DEFAULT));
}

pw_json(200, ['ok' => true]);
