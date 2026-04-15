<?php

define('CLOUDINARY_CLOUD_NAME', 'dav9y6ygz');
define('CLOUDINARY_API_KEY',    '161483249999494');
define('CLOUDINARY_API_SECRET', 'MJJuZtjgZcEx5A_Sw4vqTi2qaq0');

function uploadToCloudinary($filePath, $mimeType) {
    $timestamp = time();
    $params    = "timestamp={$timestamp}" . CLOUDINARY_API_SECRET;
    $signature = sha1($params);

    $curl = curl_init();
    curl_setopt_array($curl, [
        CURLOPT_URL            => "https://api.cloudinary.com/v1_1/" . CLOUDINARY_CLOUD_NAME . "/image/upload",
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => [
            'file'      => new CURLFile($filePath, $mimeType),
            'api_key'   => CLOUDINARY_API_KEY,
            'timestamp' => $timestamp,
            'signature' => $signature,
        ],
    ]);

    $response = curl_exec($curl);
    curl_close($curl);
    return json_decode($response, true);
}

if ($method === 'POST') {
    $auth    = requireAuth();
    $adminId = $auth['sub'];

    if (empty($_FILES['photo'])) respondError('No file uploaded');

    $file    = $_FILES['photo'];
    $caption = trim($_POST['caption'] ?? '');
    $albumId = !empty($_POST['album_id']) ? (int)$_POST['album_id'] : null;

    if ($file['error'] !== UPLOAD_ERR_OK) respondError('Upload error code: ' . $file['error']);
    if ($file['size'] > MAX_FILE_SIZE)    respondError('File too large. Maximum size is 5 MB.');

    $finfo    = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mimeType, ALLOWED_TYPES)) {
        respondError('Only JPEG, PNG, WebP, and GIF images are allowed.');
    }

    // ── Upload to Cloudinary ──────────────────────────────
    try {
        $result = uploadToCloudinary($file['tmp_name'], $mimeType);
    } catch (Exception $e) {
        respondError($e->getMessage(), 500);
    }

    $secureUrl = $result['secure_url'];
    $publicId  = $result['public_id'];
    $width     = $result['width']  ?? null;
    $height    = $result['height'] ?? null;

    // ── Save to DB (store public_id for later deletion) ───
    $ins = $pdo->prepare(
        'INSERT INTO photos (album_id, filename, original_name, caption, url, public_id, width, height, size_bytes, uploaded_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $ins->execute([
        $albumId,
        $publicId,           // store public_id as filename
        $file['name'],
        $caption ?: null,
        $secureUrl,          // full Cloudinary HTTPS URL
        $publicId,
        $width,
        $height,
        $file['size'],
        $adminId,
    ]);
    $newId = $pdo->lastInsertId();

    respond([
        'success' => true,
        'photo'   => [
            'id'        => $newId,
            'url'       => $secureUrl,
            'caption'   => $caption,
            'public_id' => $publicId,
        ],
    ], 201);
}

if ($method === 'DELETE') {
    requireAuth();
    $photoId = (int)($_GET['id'] ?? 0);
    if (!$photoId) respondError('Missing photo ID');

    $stmt = $pdo->prepare('SELECT public_id FROM photos WHERE id = ?');
    $stmt->execute([$photoId]);
    $photo = $stmt->fetch();

    if (!$photo) respondError('Photo not found', 404);

    // ── Delete from Cloudinary ────────────────────────────
    if (!empty($photo['public_id'])) {
        deleteFromCloudinary($photo['public_id']);
    }

    // ── Delete from DB ────────────────────────────────────
    $pdo->prepare('DELETE FROM photos WHERE id = ?')->execute([$photoId]);

    respond(['success' => true, 'message' => 'Photo deleted']);
}

if ($method === 'GET') {
    $albumId = isset($_GET['album_id']) ? (int)$_GET['album_id'] : null;
    $limit   = min((int)($_GET['limit'] ?? 50), 100);
    $page    = max(1, (int)($_GET['page'] ?? 1));
    $offset  = ($page - 1) * $limit;

    if ($albumId) {
        $stmt = $pdo->prepare(
            'SELECT p.*, a.title as album_title
             FROM photos p LEFT JOIN albums a ON p.album_id = a.id
             WHERE p.album_id = ? ORDER BY p.uploaded_at DESC LIMIT ? OFFSET ?'
        );
        $stmt->execute([$albumId, $limit, $offset]);
    } else {
        $stmt = $pdo->prepare(
            'SELECT p.*, a.title as album_title
             FROM photos p LEFT JOIN albums a ON p.album_id = a.id
             ORDER BY p.uploaded_at DESC LIMIT ? OFFSET ?'
        );
        $stmt->execute([$limit, $offset]);
    }

    $photos = $stmt->fetchAll();
    // ✅ URL is already the full Cloudinary URL — no rebuilding needed

    $totalStmt = $pdo->prepare(
        $albumId ? 'SELECT COUNT(*) FROM photos WHERE album_id = ?' : 'SELECT COUNT(*) FROM photos'
    );
    $totalStmt->execute($albumId ? [$albumId] : []);
    $total = (int)$totalStmt->fetchColumn();

    respond(['photos' => $photos, 'total' => $total]);
}