<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
pw_require_admin();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$db = pw_db();

if ($method === 'GET') {
    if (!empty($_GET['id'])) {
        $stmt = $db->prepare('SELECT * FROM blog_posts WHERE id = ?');
        $stmt->execute([(int) $_GET['id']]);
        $post = $stmt->fetch();
        if (!$post) {
            pw_json(404, ['ok' => false, 'error' => 'Post not found']);
        }
        pw_json(200, ['ok' => true, 'post' => $post]);
    }

    $rows = $db->query(
        'SELECT id, slug, title, category, excerpt, cover_image, status, published_at, created_at, updated_at
         FROM blog_posts ORDER BY COALESCE(published_at, created_at) DESC'
    )->fetchAll();
    pw_json(200, ['ok' => true, 'posts' => $rows]);
}

if ($method === 'DELETE') {
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        pw_json(400, ['ok' => false, 'error' => 'Missing post id']);
    }
    $db->prepare('DELETE FROM blog_posts WHERE id = ?')->execute([$id]);
    pw_json(200, ['ok' => true]);
}

if ($method !== 'POST') {
    pw_json(405, ['ok' => false, 'error' => 'Method not allowed']);
}

$data = pw_body();
$id = (int) ($data['id'] ?? 0);
$title = pw_clean($data['title'] ?? '', 255);
$slug = pw_slugify((string) ($data['slug'] ?? ''));
$category = pw_clean($data['category'] ?? '', 120);
$excerpt = pw_clean($data['excerpt'] ?? '', 1000);
$content = trim((string) ($data['content'] ?? ''));
$cover = pw_clean($data['cover_image'] ?? '', 500);
$metaTitle = pw_clean($data['meta_title'] ?? '', 255);
$metaDescription = pw_clean($data['meta_description'] ?? '', 320);
$status = ($data['status'] ?? 'draft') === 'published' ? 'published' : 'draft';
$publishedAt = trim((string) ($data['published_at'] ?? ''));

$errors = [];
if ($title === '') {
    $errors['title'] = 'Title is required.';
}
if (trim(strip_tags($content)) === '') {
    $errors['content'] = 'Content is required.';
}
if ($errors) {
    pw_json(422, ['ok' => false, 'error' => 'Please complete the required fields.', 'errors' => $errors]);
}

if ($slug === '') {
    $slug = pw_slugify($title) ?: 'article-' . time();
}

// Keep slugs unique.
$base = $slug;
$n = 2;
while (true) {
    $stmt = $db->prepare('SELECT id FROM blog_posts WHERE slug = ? AND id <> ? LIMIT 1');
    $stmt->execute([$slug, $id]);
    if (!$stmt->fetch()) {
        break;
    }
    $slug = $base . '-' . $n++;
}

$publishedAt = $publishedAt !== '' ? date('Y-m-d H:i:s', strtotime($publishedAt) ?: time()) : null;
if ($status === 'published' && $publishedAt === null) {
    $publishedAt = date('Y-m-d H:i:s');
}

if ($id > 0) {
    $stmt = $db->prepare(
        'UPDATE blog_posts SET slug=?, title=?, category=?, excerpt=?, content=?, cover_image=?,
         meta_title=?, meta_description=?, status=?, published_at=? WHERE id=?'
    );
    $stmt->execute([$slug, $title, $category, $excerpt, $content, $cover ?: null, $metaTitle ?: null, $metaDescription ?: null, $status, $publishedAt, $id]);
} else {
    $stmt = $db->prepare(
        'INSERT INTO blog_posts (slug, title, category, excerpt, content, cover_image, meta_title, meta_description, status, published_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$slug, $title, $category, $excerpt, $content, $cover ?: null, $metaTitle ?: null, $metaDescription ?: null, $status, $publishedAt]);
    $id = (int) $db->lastInsertId();
}

$stmt = $db->prepare('SELECT * FROM blog_posts WHERE id = ?');
$stmt->execute([$id]);

pw_json(200, ['ok' => true, 'post' => $stmt->fetch()]);
