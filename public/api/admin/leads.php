<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
pw_require_admin();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'DELETE') {
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        pw_json(400, ['ok' => false, 'error' => 'Missing lead id']);
    }
    pw_db()->prepare('DELETE FROM contact_leads WHERE id = ?')->execute([$id]);
    pw_json(200, ['ok' => true]);
}

if ($method !== 'GET') {
    pw_json(405, ['ok' => false, 'error' => 'Method not allowed']);
}

$rows = pw_db()->query(
    'SELECT id, name, company, email, services, other_service, project_details, created_at
     FROM contact_leads ORDER BY created_at DESC, id DESC LIMIT 500'
)->fetchAll();

pw_json(200, ['ok' => true, 'leads' => $rows]);
