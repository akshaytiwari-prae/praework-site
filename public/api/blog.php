<?php
/**
 * GET /api/blog.php?action=list[&limit=6]
 * GET /api/blog.php?action=post&slug=...
 * Public read-only blog feed for the single-page site.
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

$action = $_GET['action'] ?? 'list';

try {
    if ($action === 'post') {
        $slug = trim((string) ($_GET['slug'] ?? ''));
        if ($slug === '') {
            pw_json(400, ['ok' => false, 'error' => 'Missing slug']);
        }
        $stmt = pw_db()->prepare(
            "SELECT id, slug, title, category, excerpt, content, cover_image, meta_title, meta_description, published_at
             FROM blog_posts WHERE slug = ? AND status = 'published' LIMIT 1"
        );
        $stmt->execute([$slug]);
        $post = $stmt->fetch();
        if (!$post) {
            pw_json(404, ['ok' => false, 'error' => 'Article not found']);
        }
        pw_json(200, ['ok' => true, 'post' => $post]);
    }

    $limit = max(1, min(50, (int) ($_GET['limit'] ?? 24)));
    $stmt = pw_db()->prepare(
        "SELECT id, slug, title, category, excerpt, cover_image, published_at
         FROM blog_posts WHERE status = 'published'
         ORDER BY COALESCE(published_at, created_at) DESC LIMIT {$limit}"
    );
    $stmt->execute();
    pw_json(200, ['ok' => true, 'posts' => $stmt->fetchAll()]);
} catch (Throwable $e) {
    pw_log('blog read failed: ' . $e->getMessage());
    pw_json(500, ['ok' => false, 'error' => 'Could not load articles']);
}
