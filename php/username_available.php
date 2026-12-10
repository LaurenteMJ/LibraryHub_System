<?php

require_once __DIR__ . '/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
$username = trim((string) ($_GET['username'] ?? ''));
if (!preg_match('/^[A-Za-z][A-Za-z0-9]{5,19}$/', $username)) {
    echo json_encode(['available' => false, 'message' => 'Use 6–20 letters or digits, starting with a letter.']);
    exit;
}

$stmt = $conn->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
$stmt->bind_param('s', $username);
$stmt->execute();
$stmt->store_result();
$available = $stmt->num_rows === 0;
$stmt->close();
echo json_encode([
    'available' => $available,
    'message' => $available ? 'Username is available.' : 'This username is already taken.',
]);
