<?php
/**
 * Shared bootstrap for the PraeWorks API (Herd / PHP hosting).
 *
 * Configuration precedence: database (website_settings) > .env > defaults.
 * The database wins so the site can be reconfigured from the admin panel
 * without a deploy.
 */

declare(strict_types=1);

const PW_ROOT = __DIR__ . '/../..';

// ---------------------------------------------------------------------------
// Minimal .env loader (no Composer dependency).
// ---------------------------------------------------------------------------
function pw_env(string $key, ?string $default = null): ?string
{
    static $vars = null;

    if ($vars === null) {
        $vars = [];
        $file = PW_ROOT . '/.env';
        if (is_readable($file)) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                $k = trim($k);
                $v = trim($v);
                if (strlen($v) >= 2 && ($v[0] === '"' || $v[0] === "'") && $v[strlen($v) - 1] === $v[0]) {
                    $v = substr($v, 1, -1);
                }
                $vars[$k] = $v;
            }
        }
    }

    if (array_key_exists($key, $vars) && $vars[$key] !== '') {
        return $vars[$key];
    }
    $fromEnv = getenv($key);
    if ($fromEnv !== false && $fromEnv !== '') {
        return $fromEnv;
    }
    return $default;
}

// ---------------------------------------------------------------------------
// Database
// ---------------------------------------------------------------------------
function pw_db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = pw_env('DB_HOST', '127.0.0.1');
    $port = pw_env('DB_PORT', '3306');
    $name = pw_env('DB_NAME', 'praeworks');
    $user = pw_env('DB_USER', 'root');
    $pass = pw_env('DB_PASSWORD', 'root');

    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );

    return $pdo;
}

// ---------------------------------------------------------------------------
// Settings
// ---------------------------------------------------------------------------
function pw_settings(bool $fresh = false): array
{
    static $settings = null;

    if ($settings !== null && !$fresh) {
        return $settings;
    }

    $defaults = [
        'notification_email' => 'info@praeworks.com',
        'contact_email'      => 'info@praeworks.com',
        'from_email'         => 'info@praeworks.com',
        'from_name'          => 'PraeWorks Website',
        'mail_subject'       => 'New project enquiry from {name}',
        'auto_reply_enabled' => '1',
        'auto_reply_subject' => 'Thanks for contacting PraeWorks',
        'auto_reply_body'    => "Hi {name},\n\nThank you for getting in touch. We will reply within 24 hours.\n\nPraeWorks\ninfo@praeworks.com",
        'min_services'       => '3',
        'services'           => '["Brand identity","Ecommerce store","Website","Performance marketing","SEO","AI agents","SaaS product","White-label support","Others"]',
        'based_in'           => 'Jaipur, India · working internationally',
        'response_time'      => 'Within 24 hours',
        'smtp_host'          => '',
        'smtp_port'          => '465',
        'smtp_secure'        => 'ssl',
        'smtp_user'          => '',
        'smtp_pass'          => '',
        'admin_password_hash'=> '',
    ];

    $settings = $defaults;
    try {
        foreach (pw_db()->query('SELECT setting_key, setting_value FROM website_settings') as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
    } catch (Throwable $e) {
        // Keep defaults so the public site still renders if the DB is down.
        error_log('settings load failed: ' . $e->getMessage());
    }

    return $settings;
}

function pw_setting(string $key, ?string $default = null): ?string
{
    $value = pw_settings()[$key] ?? null;
    if ($value === null || $value === '') {
        return $default;
    }
    return $value;
}

/** Database value first, then environment, then default. */
function pw_config(string $dbKey, string $envKey, string $default = ''): string
{
    $value = pw_setting($dbKey, '');
    if ($value !== null && $value !== '') {
        return $value;
    }
    return (string) pw_env($envKey, $default);
}

function pw_services(): array
{
    $raw = pw_setting('services', '[]');
    $list = json_decode((string) $raw, true);
    if (!is_array($list)) {
        $list = array_filter(array_map('trim', explode(',', (string) $raw)));
    }
    $list = array_values(array_filter(array_map('trim', $list), static fn ($s) => $s !== ''));
    return $list;
}

function pw_save_setting(string $key, string $value): void
{
    $stmt = pw_db()->prepare(
        'INSERT INTO website_settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $stmt->execute([$key, $value]);
    pw_settings(true);
}

// ---------------------------------------------------------------------------
// HTTP helpers
// ---------------------------------------------------------------------------
function pw_json(int $status, array $data): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function pw_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return $_POST;
    }
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        return $decoded;
    }
    return $_POST;
}

function pw_clean(mixed $value, int $max = 5000): string
{
    return mb_substr(trim((string) $value), 0, $max);
}

function pw_esc(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function pw_client_ip(): string
{
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $key) {
        if (!empty($_SERVER[$key])) {
            $ip = explode(',', (string) $_SERVER[$key])[0];
            return mb_substr(trim($ip), 0, 64);
        }
    }
    return '';
}

function pw_log(string $message): void
{
    $dir = PW_ROOT . '/storage/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    @file_put_contents($dir . '/mail.log', '[' . date('c') . '] ' . $message . PHP_EOL, FILE_APPEND);
}

// ---------------------------------------------------------------------------
// Mail
// ---------------------------------------------------------------------------
require_once __DIR__ . '/mailer.php';

/**
 * Send a message using SMTP when configured, otherwise PHP mail().
 * Returns true when the transport accepted the message.
 */
function pw_send_mail(string $to, string $subject, string $text, string $html, ?string $replyToEmail = null, ?string $replyToName = null): bool
{
    $fromEmail = pw_config('from_email', 'SMTP_USER', 'info@praeworks.com');
    $fromName  = pw_setting('from_name', 'PraeWorks Website') ?? 'PraeWorks Website';
    $host      = pw_config('smtp_host', 'SMTP_HOST', '');
    $port      = (int) pw_config('smtp_port', 'SMTP_PORT', '465');
    $secure    = strtolower(pw_config('smtp_secure', 'SMTP_SECURE', $port === 465 ? 'ssl' : 'tls'));
    $user      = pw_config('smtp_user', 'SMTP_USER', '');
    $pass      = pw_config('smtp_pass', 'SMTP_PASS', '');

    if ($host !== '') {
        try {
            $mailer = new SmtpMailer($host, $port, $secure, $user, $pass);
            $mailer->send($fromEmail, $fromName, $to, $subject, $text, $html, $replyToEmail, $replyToName);
            pw_log("SMTP sent to {$to}: {$subject}");
            return true;
        } catch (Throwable $e) {
            pw_log("SMTP failed to {$to}: " . $e->getMessage());
        }
    }

    // Fallback: local MTA. Often unavailable on Windows/Herd, so log the payload.
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'From: ' . pw_encode_header($fromName) . " <{$fromEmail}>",
    ];
    if ($replyToEmail) {
        $headers[] = 'Reply-To: ' . ($replyToName ? pw_encode_header($replyToName) . ' ' : '') . "<{$replyToEmail}>";
    }
    $ok = @mail($to, pw_encode_header($subject), $html, implode("\r\n", $headers));
    pw_log(($ok ? 'mail() sent' : 'mail() failed') . " to {$to}: {$subject}");
    return (bool) $ok;
}

function pw_encode_header(string $value): string
{
    return '=?UTF-8?B?' . base64_encode($value) . '?=';
}

function pw_render_template(string $template, array $vars): string
{
    return strtr($template, $vars);
}
