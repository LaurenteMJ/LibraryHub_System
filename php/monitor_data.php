<?php

require_once __DIR__ . '/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    exit;
}
if (($_SESSION['role'] ?? '') !== 'admin') {
    log_event('ADMIN_ACCESS_DENIED', (string) ($_SESSION['username'] ?? ''), (int) $_SESSION['user_id']);
    http_response_code(403);
    exit;
}

$summary = [
    'login_success' => 0,
    'login_failed' => 0,
    'accounts_locked' => 0,
    'ips_blocked' => 0,
    'otps_sent' => 0,
    'otps_failed' => 0,
    'alerts_sent' => 0,
];
$stmt = $conn->prepare(
    'SELECT event_type, COUNT(*) AS total
     FROM activity_log WHERE created_at >= CURDATE()
     GROUP BY event_type'
);
$stmt->execute();
$result = $stmt->get_result();
$eventMap = [];
while ($row = $result->fetch_assoc()) {
    $eventMap[$row['event_type']] = (int) $row['total'];
}
$stmt->close();
$summary['login_success'] = $eventMap['LOGIN_SUCCESS'] ?? 0;
$summary['login_failed'] = $eventMap['LOGIN_FAILED'] ?? 0;
$summary['otps_sent'] = $eventMap['OTP_SENT'] ?? 0;
$summary['otps_failed'] = $eventMap['OTP_FAILED'] ?? 0;
$summary['alerts_sent'] = $eventMap['ALERT_EMAIL_SENT'] ?? 0;
$result = $conn->query('SELECT COUNT(*) AS total FROM users WHERE locked_until > NOW()');
$summary['accounts_locked'] = (int) $result->fetch_assoc()['total'];
$result = $conn->query('SELECT COUNT(*) AS total FROM ip_blocks WHERE blocked_until > NOW()');
$summary['ips_blocked'] = (int) $result->fetch_assoc()['total'];

$hourly = [];
$now = new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));
$start = $now->modify('-23 hours')->setTime((int) $now->modify('-23 hours')->format('H'), 0);
$hourlyStmt = $conn->prepare(
    "SELECT DATE_FORMAT(created_at, '%Y-%m-%d %H:00:00') AS hour_bucket, COUNT(*) AS total
     FROM activity_log
     WHERE event_type = 'LOGIN_FAILED'
       AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
     GROUP BY hour_bucket ORDER BY hour_bucket"
);
$hourlyStmt->execute();
$hourResult = $hourlyStmt->get_result();
$hourMap = [];
while ($row = $hourResult->fetch_assoc()) {
    $hourMap[$row['hour_bucket']] = (int) $row['total'];
}
$hourlyStmt->close();
for ($i = 0; $i < 24; $i++) {
    $hour = $start->modify('+' . $i . ' hours');
    $key = $hour->format('Y-m-d H:00:00');
    $hourly[] = ['hour' => $hour->format('H:i'), 'count' => $hourMap[$key] ?? 0];
}

$topStmt = $conn->prepare(
    "SELECT l.ip_address, COUNT(*) AS failures,
            IF(MAX(b.blocked_until) > NOW(), 1, 0) AS is_blocked
     FROM activity_log l
     LEFT JOIN ip_blocks b ON b.ip_address = l.ip_address
     WHERE l.event_type = 'LOGIN_FAILED'
       AND l.created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
     GROUP BY l.ip_address ORDER BY failures DESC LIMIT 5"
);
$topStmt->execute();
$topIps = $topStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$topStmt->close();

$flagResult = $conn->query(
    'SELECT pattern_type, target, severity, details, created_at
     FROM security_flags ORDER BY created_at DESC LIMIT 20'
);
$flags = $flagResult->fetch_all(MYSQLI_ASSOC);

$filters = [];
$params = [];
$types = '';
$from = trim((string) ($_GET['from'] ?? ''));
$to = trim((string) ($_GET['to'] ?? ''));
$eventType = trim((string) ($_GET['event_type'] ?? ''));
$username = trim((string) ($_GET['username'] ?? ''));
$ip = trim((string) ($_GET['ip'] ?? ''));
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
    $filters[] = 'created_at >= ?';
    $params[] = $from . ' 00:00:00';
    $types .= 's';
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    $filters[] = 'created_at < DATE_ADD(?, INTERVAL 1 DAY)';
    $params[] = $to;
    $types .= 's';
}
if ($eventType !== '' && preg_match('/^[A-Z0-9_]{2,40}$/', $eventType)) {
    $filters[] = 'event_type = ?';
    $params[] = $eventType;
    $types .= 's';
}
if ($username !== '') {
    $filters[] = 'username_typed LIKE ?';
    $params[] = '%' . substr($username, 0, 100) . '%';
    $types .= 's';
}
if ($ip !== '') {
    $filters[] = 'ip_address = ?';
    $params[] = substr($ip, 0, 45);
    $types .= 's';
}
$where = $filters ? 'WHERE ' . implode(' AND ', $filters) : '';
$eventsStmt = $conn->prepare(
    'SELECT id, event_type, username_typed, user_id, ip_address, user_agent, details, created_at
     FROM activity_log ' . $where . ' ORDER BY id DESC LIMIT 50'
);
bind_params($eventsStmt, $types, $params);
$eventsStmt->execute();
$events = $eventsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$eventsStmt->close();

echo json_encode([
    'summary' => $summary,
    'hourly' => $hourly,
    'top_ips' => $topIps,
    'flags' => $flags,
    'events' => $events,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
