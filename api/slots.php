<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';

setCorsHeaders();

$method = $_SERVER['REQUEST_METHOD'];
$pdo    = getDB();

if ($method === 'GET') {
    $month = $_GET['month'] ?? date('Y-m');

    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        respondError('Invalid month format. Use YYYY-MM');
    }

    $start = $month . '-01';
    $end   = date('Y-m-t', strtotime($start));

    $stmt = $pdo->prepare(
        'SELECT slot_date, program, total_spots,
                booked, (total_spots - booked) as remaining,
                (booked < total_spots AND active = 1) as available
         FROM volunteer_slots
         WHERE slot_date BETWEEN ? AND ? AND active = 1
         ORDER BY slot_date'
    );
    $stmt->execute([$start, $end]);
    $slots = $stmt->fetchAll();

    $result = [];
    foreach ($slots as $s) {
        $result[$s['slot_date']] = [
            'available' => (bool)$s['available'],
            'spots'     => (int)$s['remaining'],
            'program'   => $s['program'],
        ];
    }

    respond($result);
}

if ($method === 'POST') {
    requireAuth();
    $body    = json_decode(file_get_contents('php://input'), true);
    $date    = trim($body['date']    ?? '');
    $program = trim($body['program'] ?? '');
    $spots   = (int)($body['spots']  ?? 10);
    $active  = isset($body['active']) ? (int)(bool)$body['active'] : 1;

    if (!$date || !$program) {
        respondError('date and program are required');
    }

    $stmt = $pdo->prepare(
        'INSERT INTO volunteer_slots (slot_date, program, total_spots, active)
         VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
           program     = VALUES(program),
           total_spots = VALUES(total_spots),
           active      = VALUES(active)'
    );
    $stmt->execute([$date, $program, $spots, $active]);

    respond(['success' => true, 'message' => 'Slot saved']);
}

if ($method === 'DELETE') {
    requireAuth();
    $date = $_GET['date'] ?? '';
    if (!$date) respondError('date parameter required');

    $pdo->prepare('DELETE FROM volunteer_slots WHERE slot_date = ?')->execute([$date]);
    respond(['success' => true]);
}

respondError('Method not allowed', 405);
