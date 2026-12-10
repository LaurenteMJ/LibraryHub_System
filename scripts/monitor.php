<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Page Not Found');
}

require_once __DIR__ . '/../php/db_connect.php';

$threshold = 10;
$newFlags = 0;
$alreadyFlagged = 0;
$scannedResult = $conn->query(
    'SELECT COUNT(*) AS total FROM activity_log WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)'
);
$scanned = (int) $scannedResult->fetch_assoc()['total'];
$now = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d H:i:s');
$today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');

echo 'IT 107 Monitoring Report - ' . $now . " PHT\n";
echo 'Scanned: ' . number_format($scanned) . " events (last 24 hours)\n";

$writeFlag = static function (string $pattern, string $target, string $severity, string $details) use (
    $conn,
    $today,
    &$newFlags,
    &$alreadyFlagged
): void {
    $stmt = $conn->prepare(
        'INSERT IGNORE INTO security_flags (pattern_type, target, severity, details, flag_date)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('sssss', $pattern, $target, $severity, $details, $today);
    $stmt->execute();
    if ($stmt->affected_rows === 1) {
        $newFlags++;
    } else {
        $alreadyFlagged++;
    }
    $stmt->close();
};

$ipStmt = $conn->prepare(
    "SELECT ip_address, COUNT(*) AS failures, COUNT(DISTINCT username_typed) AS usernames
     FROM activity_log
     WHERE event_type = 'LOGIN_FAILED'
       AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
     GROUP BY ip_address HAVING COUNT(*) >= ?
     ORDER BY failures DESC"
);
$ipStmt->bind_param('i', $threshold);
$ipStmt->execute();
$ipResults = $ipStmt->get_result();
while ($row = $ipResults->fetch_assoc()) {
    $details = (int) $row['failures'] . ' failures, ' . (int) $row['usernames'] . ' usernames';
    $writeFlag('IP_OVER_THRESHOLD', $row['ip_address'], 'HIGH', $details);
    echo '[HIGH] IP over threshold  ' . $row['ip_address'] . '  ' . $details . "\n";
}
$ipStmt->close();

$accountStmt = $conn->prepare(
    "SELECT username_typed, COUNT(*) AS failures, COUNT(DISTINCT ip_address) AS ips
     FROM activity_log
     WHERE event_type = 'LOGIN_FAILED' AND username_typed IS NOT NULL
       AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
     GROUP BY username_typed HAVING COUNT(DISTINCT ip_address) >= 3
     ORDER BY ips DESC"
);
$accountStmt->execute();
$accountResults = $accountStmt->get_result();
while ($row = $accountResults->fetch_assoc()) {
    $details = (int) $row['failures'] . ' failures from ' . (int) $row['ips'] . ' IPs';
    $writeFlag('ACCOUNT_TARGETED', $row['username_typed'], 'MED', $details);
    echo '[MED ] Account targeted  ' . $row['username_typed'] . '  ' . $details . "\n";
}
$accountStmt->close();

$otpStmt = $conn->prepare(
    "SELECT user_id, COUNT(*) AS failures
     FROM activity_log
     WHERE event_type = 'OTP_FAILED' AND user_id IS NOT NULL
       AND created_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
     GROUP BY user_id HAVING COUNT(*) >= 5"
);
$otpStmt->execute();
$otpResults = $otpStmt->get_result();
while ($row = $otpResults->fetch_assoc()) {
    $target = 'user_id:' . (int) $row['user_id'];
    $details = (int) $row['failures'] . ' incorrect OTPs in 10 minutes';
    $writeFlag('OTP_GUESSING', $target, 'MED', $details);
    echo '[MED ] OTP guessing  ' . $target . '  ' . $details . "\n";
}
$otpStmt->close();

$offHoursStmt = $conn->prepare(
    "SELECT id, username_typed, user_id, created_at
     FROM activity_log
     WHERE event_type = 'LOGIN_SUCCESS'
       AND HOUR(created_at) >= 0 AND HOUR(created_at) < 5
       AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
     ORDER BY created_at"
);
$offHoursStmt->execute();
$offHours = $offHoursStmt->get_result();
while ($row = $offHours->fetch_assoc()) {
    $target = $row['username_typed'] ?: 'user_id:' . (int) $row['user_id'];
    $details = 'Off-hours log-in at ' . $row['created_at'] . ' PHT';
    $writeFlag('OFF_HOURS_LOGIN', $target, 'MED', $details);
    echo '[MED ] Off-hours log-in  ' . $target . '  ' . $details . "\n";
}
$offHoursStmt->close();
$conn->close();

echo 'New flags written: ' . $newFlags . '      Already flagged today: ' . $alreadyFlagged . "\n";
