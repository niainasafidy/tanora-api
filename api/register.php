<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';

setCorsHeaders();

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    requireAuth();
    $pdo = getDB();

    $search  = trim($_GET['search']  ?? '');
    $program = trim($_GET['program'] ?? '');
    $status  = trim($_GET['status']  ?? '');
    $page    = max(1, (int)($_GET['page']  ?? 1));
    $limit   = min(100, max(1, (int)($_GET['limit'] ?? 20)));
    $offset  = ($page - 1) * $limit;

    $where  = ['1=1'];
    $params = [];

    if ($search) {
        $where[]  = '(first_name LIKE ? OR last_name LIKE ? OR email LIKE ? OR whatsapp LIKE ?)';
        $like     = "%$search%";
        $params   = array_merge($params, [$like, $like, $like, $like]);
    }
    if ($program) { $where[] = 'program = ?'; $params[] = $program; }
    if ($status)  { $where[] = 'status = ?';  $params[] = $status;  }

    $whereStr = implode(' AND ', $where);

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM volunteers WHERE $whereStr");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $dataParams = array_merge($params, [$limit, $offset]);
    $stmt = $pdo->prepare(
        "SELECT * FROM volunteers WHERE $whereStr ORDER BY created_at DESC LIMIT ? OFFSET ?"
    );
    $stmt->execute($dataParams);
    $rows = $stmt->fetchAll();

    respond([
        'volunteers' => $rows,
        'total'      => $total,
        'page'       => $page,
        'pages'      => (int)ceil($total / $limit),
    ]);
}

if ($method === 'POST') {
    $body      = json_decode(file_get_contents('php://input'), true);
    $firstName = trim($body['first_name'] ?? '');
    $lastName  = trim($body['last_name']  ?? '');
    $email     = trim($body['email']      ?? '');
    $whatsapp  = trim($body['whatsapp']   ?? '');  
    $startDate = trim($body['start_date'] ?? '');
    $program   = trim($body['program']    ?? '');

    $errors = [];
    if (!$firstName) $errors['first_name'] = 'First name is required';
    if (!$lastName)  $errors['last_name']  = 'Last name is required';

    if (!$email) {
        $errors['email'] = 'Email is required';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Invalid email address';
    }

    if (!$whatsapp) {
        $errors['whatsapp'] = 'WhatsApp number is required';
    } elseif (!preg_match('/^\+\d{6,15}$/', preg_replace('/\s+/', '', $whatsapp))) {
        $errors['whatsapp'] = 'Invalid WhatsApp number (e.g. +261341234567)';
    }

    if (!$startDate) $errors['start_date'] = 'Start date is required';
    if (!$program)   $errors['program']    = 'Program is required';

    if ($errors) respond(['errors' => $errors], 422);

    $pdo = getDB();

    $slotStmt = $pdo->prepare(
        'SELECT * FROM volunteer_slots WHERE slot_date = ? AND active = 1'
    );
    $slotStmt->execute([$startDate]);
    $slot = $slotStmt->fetch();

    if (!$slot) respondError('No session available on this date');
    if ($slot['booked'] >= $slot['total_spots']) respondError('This date is fully booked');

    $dupStmt = $pdo->prepare(
        'SELECT id FROM volunteers WHERE email = ? AND start_date = ?'
    );
    $dupStmt->execute([$email, $startDate]);
    if ($dupStmt->fetch()) respondError('You are already registered for this date');

    $ins = $pdo->prepare(
        'INSERT INTO volunteers (first_name, last_name, email, whatsapp, start_date, program)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $ins->execute([
        $firstName,
        $lastName,
        $email,
        preg_replace('/\s+/', '', $whatsapp), 
        $startDate,
        $slot['program'],
    ]);
    $newId = $pdo->lastInsertId();

    $pdo->prepare('UPDATE volunteer_slots SET booked = booked + 1 WHERE slot_date = ?')
        ->execute([$startDate]);

    respond([
        'success'  => true,
        'id'       => $newId,
        'message'  => 'Registration successful! Welcome to Tanora ChangeMakers.',
        'whatsapp' => preg_replace('/\s+/', '', $whatsapp),
    ], 201);
}

respondError('Method not allowed', 405);