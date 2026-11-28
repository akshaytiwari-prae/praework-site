<?php
/**
 * GET /api/settings.php
 * Public, non-sensitive settings used to render the enquiry form.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    pw_json(405, ['ok' => false, 'error' => 'Method not allowed']);
}

pw_json(200, [
    'ok'            => true,
    'services'      => pw_services(),
    'min_services'  => max(1, (int) pw_setting('min_services', '3')),
    'contact_email' => pw_setting('contact_email', 'info@praeworks.com'),
    'based_in'      => pw_setting('based_in', 'Jaipur, India · working internationally'),
    'response_time' => pw_setting('response_time', 'Within 24 hours'),
]);
