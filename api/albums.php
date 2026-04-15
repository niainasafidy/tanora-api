<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';

setCorsHeaders();

$method = $_SERVER['REQUEST_METHOD'];
$pdo    = getDB();

if ($method === 'GET') {
    $stmt = $pdo->query(
        'SELECT a.*, COUNT(p.id) as photo_count,
                cp.url as cover_url
         FROM albums a
         LEFT JOIN photos p  ON p.album_id = a.id
         LEFT JOIN photos cp ON cp.id = a.cover_photo
         GROUP BY a.id
         ORDER BY a.created_at DESC'
    );
    $albums = $stmt->fetchAll();

    $baseUrl = (isset($_SERVER['HTTPS']) ? 'https' : 'http')
             . '://' . $_SERVER['HTTP_HOST'];
    foreach ($albums as &$a) {
        if ($a['cover_url']) {
            $a['cover_url'] = $baseUrl . $a['cover_url'];
        }
    }

    respond(['albums' => $albums]);
}

if ($method === 'POST') {
    requireAuth();
    $body        = json_decode(file_get_contents('php://input'), true);
    $title       = trim($body['title']       ?? '');
    $description = trim($body['description'] ?? '');

    if (!$title) respondError('Title is required');

    $stmt = $pdo->prepare('INSERT INTO albums (title, description) VALUES (?, ?)');
    $stmt->execute([$title, $description]);

    respond(['success' => true, 'id' => $pdo->lastInsertId()], 201);
}

if ($method === 'DELETE') {
    requireAuth();
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) respondError('Missing album id');

    $pdo->prepare('UPDATE photos SET album_id = NULL WHERE album_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM albums WHERE id = ?')->execute([$id]);

    respond(['success' => true]);
}

respondError('Method not allowed', 405);
