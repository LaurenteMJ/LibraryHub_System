<?php

require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('verify_otp.php');
}
require_csrf();

$userId = (int) ($_SESSION['otp_user_id'] ?? 0);
$purpose = (string) ($_SESSION['otp_purpose'] ?? '');
if ($userId <= 0 || !in_array($purpose, ['register', 'login', 'reset'], true)) {
    redirect('login.php');
}

$transactionOpen = false;
try {
    $conn->begin_transaction();
    $transactionOpen = true;
    $userStmt = $conn->prepare(
        'SELECT fullname, email FROM users WHERE id = ? AND email_verified IN (0, 1) LIMIT 1 FOR UPDATE'
    );
    $userStmt->bind_param('i', $userId);
    $userStmt->execute();
    $user = $userStmt->get_result()->fetch_assoc();
    $userStmt->close();
    if (!$user) {
        throw new RuntimeException('OTP recipient is unavailable.');
    }

    $createLimit = $conn->prepare(
        'INSERT IGNORE INTO otp_resend_limits (user_id, window_started_at, resend_count, last_sent_at)
         VALUES (?, NOW(), 0, NULL)'
    );
    $createLimit->bind_param('i', $userId);
    $createLimit->execute();
    $createLimit->close();

    $limitStmt = $conn->prepare(
        'SELECT window_started_at, resend_count, last_sent_at
         FROM otp_resend_limits WHERE user_id = ? FOR UPDATE'
    );
    $limitStmt->bind_param('i', $userId);
    $limitStmt->execute();
    $limit = $limitStmt->get_result()->fetch_assoc();
    $limitStmt->close();
    if (!$limit) {
        throw new RuntimeException('OTP resend tracking is unavailable.');
    }

    $windowStart = strtotime($limit['window_started_at']);
    $count = (int) $limit['resend_count'];
    if (time() - $windowStart >= 900) {
        $count = 0;
    }
    if ($count >= 3) {
        throw new RuntimeException('You have reached the limit of three resends in 15 minutes.');
    }
    if ($limit['last_sent_at'] !== null && time() - strtotime($limit['last_sent_at']) < OTP_RESEND_COOLDOWN_SECONDS) {
        throw new RuntimeException('Please wait 30 seconds between OTP requests.');
    }

    $otp = (string) random_int(100000, 999999);
    $otpHash = password_hash($otp, PASSWORD_DEFAULT);
    $invalidate = $conn->prepare(
        'UPDATE email_otps SET is_used = 1 WHERE user_id = ? AND purpose = ? AND is_used = 0'
    );
    $invalidate->bind_param('is', $userId, $purpose);
    $invalidate->execute();
    $invalidate->close();
    $insert = $conn->prepare(
        'INSERT INTO email_otps (user_id, otp_hash, purpose, expires_at, is_used, attempts)
         VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 5 MINUTE), 0, 0)'
    );
    $insert->bind_param('iss', $userId, $otpHash, $purpose);
    $insert->execute();
    $insert->close();

    $newCount = $count + 1;
    $updateLimit = $conn->prepare(
        'UPDATE otp_resend_limits
         SET window_started_at = IF(TIMESTAMPDIFF(SECOND, window_started_at, NOW()) >= 900, NOW(), window_started_at),
             resend_count = ?, last_sent_at = NOW()
         WHERE user_id = ?'
    );
    $updateLimit->bind_param('ii', $newCount, $userId);
    $updateLimit->execute();
    $updateLimit->close();

    $subjectLabel = [
        'register' => 'Verify your LibraryHub account',
        'login' => 'Your LibraryHub log-in code',
        'reset' => 'Your LibraryHub password reset code',
    ][$purpose];
    $expiry = (new DateTimeImmutable('+5 minutes'))->format('g:i A T');
    $otpEmail = build_otp_email($purpose, (string) $user['fullname'], $otp, $expiry);
    send_mail($user['email'], $user['fullname'], $subjectLabel, $otpEmail['html'], $otpEmail['text']);
    log_event('OTP_SENT', (string) ($_SESSION['username'] ?? ''), $userId, 'purpose=' . $purpose);
    $conn->commit();
    $transactionOpen = false;
    unset($_SESSION['otp_delivery_pending']);
    $_SESSION['otp_message'] = 'A new verification code was sent.';
    $_SESSION['otp_message_type'] = 'success';
} catch (Throwable $e) {
    if ($transactionOpen) {
        $conn->rollback();
    }
    error_log('LibraryHub OTP resend failed: ' . $e->getMessage());
    $_SESSION['otp_delivery_pending'] = true;
    $_SESSION['otp_message'] = 'Unable to resend OTP. Please wait if necessary and try again.';
    $_SESSION['otp_message_type'] = 'error';
}

redirect('verify_otp.php');
