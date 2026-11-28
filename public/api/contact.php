<?php
/**
 * POST /api/contact.php
 * Validates the unified enquiry form, stores it in contact_leads and emails
 * the notification address configured in website_settings.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    pw_json(405, ['ok' => false, 'error' => 'Method not allowed']);
}

$data = pw_body();

// Honeypot: real visitors never fill this hidden field.
if (trim((string) ($data['website'] ?? '')) !== '') {
    pw_json(200, ['ok' => true, 'message' => 'Thank you! Your brief has been sent.']);
}

$name           = pw_clean($data['name'] ?? '', 255);
$company        = pw_clean($data['company'] ?? '', 255);
$email          = pw_clean($data['email'] ?? '', 255);
$projectDetails = pw_clean($data['project_details'] ?? '', 5000);
$otherService   = pw_clean($data['other_service'] ?? '', 255);

$rawServices = $data['services'] ?? [];
if (is_string($rawServices)) {
    $rawServices = array_filter(array_map('trim', explode(',', $rawServices)));
}
$allowedServices = pw_services();
// The last configured option is the "type it yourself" option.
$otherLabel = !empty($allowedServices) ? end($allowedServices) : 'Others';
$services = [];
foreach ((array) $rawServices as $service) {
    $service = trim((string) $service);
    if ($service !== '' && in_array($service, $allowedServices, true)) {
        $services[] = $service;
    }
}
$services = array_values(array_unique($services));
$minServices = max(1, (int) pw_setting('min_services', '3'));

$errors = [];

if ($name === '') {
    $errors['name'] = 'Please enter your name.';
} elseif (mb_strlen($name) < 2) {
    $errors['name'] = 'Please enter at least 2 characters.';
}

if ($email === '') {
    $errors['email'] = 'Please enter your email address.';
} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255) {
    $errors['email'] = 'Please enter a valid email address.';
}

if (count($services) < $minServices) {
    $errors['services'] = 'Please choose at least ' . $minServices . ' services.';
}

if (in_array($otherLabel, $services, true) && $otherService === '') {
    $errors['other_service'] = 'Please tell us which other service you need.';
}

if ($projectDetails === '') {
    $errors['project_details'] = 'Please tell us a little about the project.';
} elseif (mb_strlen($projectDetails) < 10) {
    $errors['project_details'] = 'Please add a little more detail (at least 10 characters).';
}

if ($errors) {
    pw_json(422, [
        'ok'     => false,
        'error'  => 'Please check the highlighted fields.',
        'errors' => $errors,
    ]);
}

$servicesText = implode(', ', $services);

try {
    $stmt = pw_db()->prepare(
        'INSERT INTO contact_leads (name, company, email, services, other_service, project_details)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $name,
        $company !== '' ? $company : null,
        $email,
        $servicesText,
        $otherService !== '' ? $otherService : null,
        $projectDetails,
    ]);
    $leadId = (int) pw_db()->lastInsertId();
} catch (Throwable $e) {
    pw_log('lead insert failed: ' . $e->getMessage());
    pw_json(500, ['ok' => false, 'error' => 'We could not save your enquiry. Please try again or email info@praeworks.com.']);
}

// ---------------------------------------------------------------------------
// Notify the team
// ---------------------------------------------------------------------------
$to = pw_setting('notification_email', 'info@praeworks.com') ?? 'info@praeworks.com';
$subject = pw_render_template(
    pw_setting('mail_subject', 'New project enquiry from {name}') ?? 'New project enquiry',
    ['{name}' => $name, '{company}' => $company, '{email}' => $email]
);

$lines = [
    'New website enquiry',
    '',
    'Name: ' . $name,
    'Company: ' . ($company !== '' ? $company : '—'),
    'Email: ' . $email,
    'Services: ' . $servicesText,
    'Other service: ' . ($otherService !== '' ? $otherService : '—'),
    'Submitted: ' . date('Y-m-d H:i:s'),
    '',
    'Project details:',
    $projectDetails,
];
$text = implode("\n", $lines);

$html = '<h2 style="font-family:Manrope,Arial,sans-serif">New website enquiry</h2>'
    . '<table cellpadding="6" style="font-family:Manrope,Arial,sans-serif;font-size:14px;border-collapse:collapse">'
    . '<tr><td><b>Name</b></td><td>' . pw_esc($name) . '</td></tr>'
    . '<tr><td><b>Company</b></td><td>' . pw_esc($company !== '' ? $company : '—') . '</td></tr>'
    . '<tr><td><b>Email</b></td><td><a href="mailto:' . pw_esc($email) . '">' . pw_esc($email) . '</a></td></tr>'
    . '<tr><td><b>Services</b></td><td>' . pw_esc($servicesText) . '</td></tr>'
    . '<tr><td><b>Other</b></td><td>' . pw_esc($otherService !== '' ? $otherService : '—') . '</td></tr>'
    . '<tr><td><b>Submitted</b></td><td>' . date('Y-m-d H:i:s') . '</td></tr>'
    . '</table>'
    . '<p style="font-family:Manrope,Arial,sans-serif;white-space:pre-wrap">' . pw_esc($projectDetails) . '</p>';

$mailSent = pw_send_mail($to, $subject, $text, $html, $email, $name);

// ---------------------------------------------------------------------------
// Optional thank-you email to the visitor
// ---------------------------------------------------------------------------
if (pw_setting('auto_reply_enabled', '0') === '1') {
    $replySubject = pw_render_template(
        pw_setting('auto_reply_subject', 'Thanks for contacting PraeWorks') ?? 'Thanks for contacting PraeWorks',
        ['{name}' => $name, '{company}' => $company]
    );
    $replyText = pw_render_template(
        pw_setting('auto_reply_body', "Hi {name},\n\nThank you for getting in touch.\n\nPraeWorks") ?? '',
        ['{name}' => $name, '{company}' => $company, '{services}' => $servicesText]
    );
    $replyHtml = nl2br(pw_esc($replyText));
    pw_send_mail($email, $replySubject, $replyText, $replyHtml, $to, 'PraeWorks');
}

pw_json(200, [
    'ok'        => true,
    'id'        => $leadId,
    'mail_sent' => $mailSent,
    'message'   => 'Thank you! Your brief has been sent. We will reply within one working day.',
]);
