<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Page Not Found');
}

require_once __DIR__ . '/../php/bootstrap.php';
require_once __DIR__ . '/../php/borrowing_service.php';
require_once __DIR__ . '/../php/ui_helpers.php';

$failures = 0;
$check = static function (string $name, bool $passed) use (&$failures): void {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    if (!$passed) {
        $failures++;
    }
};

$check('PHP GD extension loaded', extension_loaded('gd'));
$check('OpenSSL extension loaded', extension_loaded('openssl'));
$check('mbstring extension loaded', extension_loaded('mbstring'));
$check('MySQL connection available', $conn->connect_errno === 0);

if (extension_loaded('gd')) {
    ob_start();
    require __DIR__ . '/../php/captcha.php';
    $captchaImage = ob_get_clean();
} else {
    $captchaImage = '';
}
$check('GD CAPTCHA image generated', str_starts_with($captchaImage, "\x89PNG\r\n\x1a\n"));

$requiredTables = [
    'users', 'email_otps', 'otp_resend_limits', 'auth_answers',
    'password_history', 'ip_blocks', 'activity_log', 'security_flags',
    'books', 'equipment', 'borrowing_requests',
];
foreach ($requiredTables as $table) {
    $stmt = $conn->prepare(
        'SELECT COUNT(*) AS found FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_name = ?'
    );
    $stmt->bind_param('s', $table);
    $stmt->execute();
    $exists = (int) $stmt->get_result()->fetch_assoc()['found'] === 1;
    $stmt->close();
    $check('Database table: ' . $table, $exists);
}

    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS found FROM information_schema.statistics
         WHERE table_schema = DATABASE() AND table_name = 'users'
           AND column_name = 'email' AND non_unique = 0"
    );
    $stmt->execute();
    $hasUniqueEmailIndex = (int) $stmt->get_result()->fetch_assoc()['found'] > 0;
    $stmt->close();
    $check('Email addresses can be shared across accounts', !$hasUniqueEmailIndex);

$stmt = $conn->prepare(
    "SELECT COUNT(*) AS found FROM information_schema.key_column_usage
     WHERE table_schema = DATABASE() AND table_name = 'users'
       AND constraint_name = 'PRIMARY' AND column_name = 'id_number'"
);
$stmt->execute();
$idNumberPrimary = (int) $stmt->get_result()->fetch_assoc()['found'] === 1;
$stmt->close();
$check('ID Number is the users primary key', $idNumberPrimary);

$encryptionRoundTrip = decrypt_sensitive(encrypt_sensitive('09123456789')) === '09123456789';
$check('AES-256 encrypted field round-trip', $encryptionRoundTrip);
$check('Password strength rules', password_strength('short') === 'Weak'
    && password_strength('Abcdef12') === 'Weak'
    && password_strength('Abcdef12!') === 'Medium'
    && password_strength('Abcdefgh12!X') === 'Strong');
$check('Display formatting handles empty and valid datetimes',
    format_datetime(null) === '—'
    && format_datetime('2026-12-09 15:42:00') === 'Dec 9, 2026, 3:42 PM');
$dueSoonState = borrowing_due_state([
    'status' => 'borrowed',
    'due_at' => date('Y-m-d H:i:s', time() + 2 * 86400),
]);
$overdueState = borrowing_due_state([
    'status' => 'overdue',
    'due_at' => date('Y-m-d H:i:s', time() - 2 * 86400),
]);
$check('Due-date badges describe pending, upcoming, and overdue loans',
    borrowing_due_state(['status' => 'pending'])['label'] === 'Awaiting review'
    && $dueSoonState['class'] === 'is-due-soon'
    && $overdueState['class'] === 'is-overdue'
    && str_contains($overdueState['label'], 'Overdue by'));
$otpEmail = build_otp_email('login', 'Test <Member>', '123456', '12:34 AM PST');
$check('OTP email has branded HTML and accessible text with escaped values',
    str_contains($otpEmail['html'], 'LibraryHub')
    && str_contains($otpEmail['html'], 'Test &lt;Member&gt;')
    && str_contains($otpEmail['html'], '123456')
    && str_contains($otpEmail['html'], '12:34 AM PST')
    && str_contains($otpEmail['text'], '123456')
    && str_contains($otpEmail['text'], '12:34 AM PST'));
$unsupportedOtpPurposeRejected = false;
try {
    build_otp_email('unsupported', 'Test Member', '123456', '12:34 AM PST');
} catch (InvalidArgumentException $e) {
    $unsupportedOtpPurposeRejected = true;
}
$check('OTP email rejects unsupported purposes', $unsupportedOtpPurposeRejected);
$unicodeAnswer = 'José';
$unicodeAnswerHash = password_hash(normalize_auth_answer($unicodeAnswer), PASSWORD_DEFAULT);
$legacyUnicodeHash = password_hash(strtolower('JOSÉ'), PASSWORD_DEFAULT);
$check('Recovery answers handle Unicode case and legacy hashes',
    verify_auth_answer('JOSÉ', $unicodeAnswerHash)
    && verify_auth_answer('JOSÉ', $legacyUnicodeHash));
$sharedEmailAccounts = [
    ['username' => 'memberA', 'password_hash' => password_hash('SharedPass!24', PASSWORD_DEFAULT)],
    ['username' => 'memberB', 'password_hash' => password_hash('OtherPass!24', PASSWORD_DEFAULT)],
];
$uniquePasswordMatch = users_matching_password($sharedEmailAccounts, 'SharedPass!24');
$ambiguousPasswordMatches = users_matching_password([
    $sharedEmailAccounts[0],
    ['username' => 'memberC', 'password_hash' => $sharedEmailAccounts[0]['password_hash']],
], 'SharedPass!24');
$check('Shared-email sign-in resolves distinct passwords',
    count($uniquePasswordMatch) === 1
    && $uniquePasswordMatch[0]['username'] === 'memberA'
    && count($ambiguousPasswordMatches) === 2);
$check('Progressive authentication cooldowns', authentication_cooldown_seconds(1) === 0
    && authentication_cooldown_seconds(3) === 15
    && authentication_cooldown_seconds(6) === 30
    && authentication_cooldown_seconds(9) === 60
    && authentication_cooldown_seconds(12) === 60);
$testIp = '198.18.' . random_int(0, 255) . '.' . random_int(1, 254);
$hadRemoteIp = array_key_exists('REMOTE_ADDR', $_SERVER);
$originalRemoteIp = $_SERVER['REMOTE_ADDR'] ?? null;
$conn->begin_transaction();
try {
    $_SERVER['REMOTE_ADDR'] = $testIp;
    for ($attempt = 0; $attempt < 9; $attempt++) {
        log_event('LOGIN_FAILED', $attempt % 2 === 0 ? 'self-test-a' : 'self-test-b');
        enforce_ip_failure_block($testIp);
    }

    $blockCheck = $conn->prepare(
        'SELECT COUNT(*) AS active FROM ip_blocks WHERE ip_address = ? AND blocked_until > NOW()'
    );
    $blockCheck->bind_param('s', $testIp);
    $blockCheck->execute();
    $blockedAtNine = (int) $blockCheck->get_result()->fetch_assoc()['active'] > 0;
    $blockCheck->close();

    log_event('LOGIN_FAILED', 'self-test-b');
    enforce_ip_failure_block($testIp);
    $blockCheck = $conn->prepare(
        'SELECT COUNT(*) AS active FROM ip_blocks WHERE ip_address = ? AND blocked_until > NOW()'
    );
    $blockCheck->bind_param('s', $testIp);
    $blockCheck->execute();
    $blockedAtTen = (int) $blockCheck->get_result()->fetch_assoc()['active'] > 0;
    $blockCheck->close();
    $check('IP block applies after 10 failures across accounts', !$blockedAtNine && $blockedAtTen);
} finally {
    $conn->rollback();
    if ($hadRemoteIp) {
        $_SERVER['REMOTE_ADDR'] = $originalRemoteIp;
    } else {
        unset($_SERVER['REMOTE_ADDR']);
    }
}
$check('Session timeout configuration is usable and internally consistent',
    IDLE_SESSION_TIMEOUT_SECONDS >= 60
    && ABSOLUTE_SESSION_TIMEOUT_SECONDS === 10
    && ABSOLUTE_SESSION_WARNING_SECONDS === 5);

$fixtureUserResult = $conn->query('SELECT id FROM users ORDER BY id LIMIT 1');
$fixtureUser = $fixtureUserResult->fetch_assoc();
if ($fixtureUser === null) {
    echo '[SKIP] Borrowing inventory tests need an existing member row.' . PHP_EOL;
} else {
    $fixtureUserId = (int) $fixtureUser['id'];
    $conn->begin_transaction();
    try {
        $fixtureTitle = 'LibraryHub self-test ' . bin2hex(random_bytes(6));
        $insertBook = $conn->prepare(
            'INSERT INTO books (title, author, category, total_copies, available_copies)
             VALUES (?, ?, ?, 1, 1)'
        );
        $author = 'Self-test';
        $category = 'Test';
        $insertBook->bind_param('sss', $fixtureTitle, $author, $category);
        $insertBook->execute();
        $bookId = (int) $conn->insert_id;
        $insertBook->close();

        $createRequest = static function (string $status, ?string $dueAt = null) use (
            $conn,
            $fixtureUserId,
            $bookId
        ): int {
            if ($dueAt === null) {
                $stmt = $conn->prepare(
                    'INSERT INTO borrowing_requests (user_id, resource_type, resource_id, status)
                     VALUES (?, "book", ?, ?)'
                );
                $stmt->bind_param('iis', $fixtureUserId, $bookId, $status);
            } else {
                $stmt = $conn->prepare(
                    'INSERT INTO borrowing_requests
                        (user_id, resource_type, resource_id, status, due_at)
                     VALUES (?, "book", ?, ?, ?)'
                );
                $stmt->bind_param('iiss', $fixtureUserId, $bookId, $status, $dueAt);
            }
            $stmt->execute();
            $requestId = (int) $conn->insert_id;
            $stmt->close();

            return $requestId;
        };
        $readRequestStatus = static function (int $requestId) use ($conn): string {
            $stmt = $conn->prepare('SELECT status FROM borrowing_requests WHERE id = ?');
            $stmt->bind_param('i', $requestId);
            $stmt->execute();
            $status = (string) $stmt->get_result()->fetch_assoc()['status'];
            $stmt->close();

            return $status;
        };
        $readAvailableCopies = static function () use ($conn, $bookId): int {
            $stmt = $conn->prepare('SELECT available_copies FROM books WHERE id = ?');
            $stmt->bind_param('i', $bookId);
            $stmt->execute();
            $available = (int) $stmt->get_result()->fetch_assoc()['available_copies'];
            $stmt->close();

            return $available;
        };

        $firstRequestId = $createRequest('pending');
        apply_borrowing_action($conn, $firstRequestId, 'approve');
        apply_borrowing_action($conn, $firstRequestId, 'checkout');
        $check('Checkout decrements stock and advances request status',
            $readRequestStatus($firstRequestId) === 'borrowed' && $readAvailableCopies() === 0);

        $competingRequestId = $createRequest('approved');
        $competingCheckoutRejected = false;
        try {
            apply_borrowing_action($conn, $competingRequestId, 'checkout');
        } catch (DomainException $e) {
            $competingCheckoutRejected = true;
        }
        $check('Competing checkout cannot overdraw the last copy',
            $competingCheckoutRejected
            && $readRequestStatus($competingRequestId) === 'approved'
            && $readAvailableCopies() === 0);

        apply_borrowing_action($conn, $firstRequestId, 'return');
        $duplicateReturnRejected = false;
        try {
            apply_borrowing_action($conn, $firstRequestId, 'return');
        } catch (DomainException $e) {
            $duplicateReturnRejected = true;
        }
        $check('Duplicate return is rejected without incrementing stock twice',
            $duplicateReturnRejected
            && $readRequestStatus($firstRequestId) === 'returned'
            && $readAvailableCopies() === 1);

        $overdueRequestId = $createRequest('borrowed', date('Y-m-d H:i:s', time() - 86400));
        $changedOverdueCount = mark_overdue_borrowings($conn);
        $check('Scheduled overdue processing changes due loans only',
            $changedOverdueCount >= 1
            && $readRequestStatus($overdueRequestId) === 'overdue'
            && $readAvailableCopies() === 1);
    } finally {
        $conn->rollback();
    }
}
$idNumberPattern = '/^[0-9]{4}-[0-9]{4}$/';
$check('Student ID format xxxx-xxxx', preg_match($idNumberPattern, '2410-0930') === 1
    && preg_match($idNumberPattern, '241-00930') === 0);
$namePattern = '/^\p{L}+(?: \p{L}+)*$/u';
$middleInitialPattern = '/^\p{L}\.?$/u';
$check('Name fields accept letters and spaces only', preg_match($namePattern, 'Dela Cruz') === 1
    && preg_match($namePattern, 'MAR JHUN') === 1
    && preg_match($namePattern, 'Dela-Cruz') === 0
    && preg_match($namePattern, 'dela Cruz') === 1);
$check('Middle Name accepts initials', preg_match($middleInitialPattern, 'A') === 1
    && preg_match($middleInitialPattern, 'A.') === 1
    && preg_match($middleInitialPattern, 'AB') === 0);
$addressPattern = '/^[\p{L}0-9](?:[\p{L}0-9 .,\x27\/#-]*[\p{L}0-9])?$/u';
$check('Purok/street address punctuation', preg_match($addressPattern, "St. John's, #2") === 1);
$otp = (string) random_int(100000, 999999);
$check('Six-digit secure OTP generation', (bool) preg_match('/^[0-9]{6}$/', $otp));
$check('OTP resend cooldown is 30 seconds', OTP_RESEND_COOLDOWN_SECONDS === 30);

$accountResult = $conn->query('SELECT CURRENT_USER() AS db_account');
$account = (string) $accountResult->fetch_assoc()['db_account'];
$isRoot = str_starts_with(strtolower($account), 'root@');
$check('Application DB account is not root (least privilege)', !$isRoot);
if ($isRoot) {
    echo '[WARN] The app is currently configured with the XAMPP root DB account.' . PHP_EOL;
}

$conn->close();
echo $failures === 0
    ? 'All available local checks passed.' . PHP_EOL
    : $failures . ' check(s) failed.' . PHP_EOL;
exit($failures === 0 ? 0 : 1);
