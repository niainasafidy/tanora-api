<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';

setCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respondError('Method not allowed. Use POST.', 405);
}

$body  = json_decode(file_get_contents('php://input'), true);
$email = trim($body['email'] ?? '');
$pass  = trim($body['password'] ?? '');

if (!$email || !$pass) {
    respondError('Email and password are required');
}

$pdo  = getDB();
$stmt = $pdo->prepare('SELECT * FROM admins WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
$admin = $stmt->fetch();


if (!$admin || !password_verify($pass, $admin['password'])) {
    respondError('Invalid email or password', 401);
}

$token = createToken($admin['id'], $admin['email']);

respond([
    'token' => $token,
    'admin' => [
        'id'    => $admin['id'],
        'name'  => $admin['name'],
        'email' => $admin['email'],
    ],
]);