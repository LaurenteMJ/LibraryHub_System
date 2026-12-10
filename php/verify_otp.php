<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';

$userId = (int) ($_SESSION['otp_user_id'] ?? $_SESSION['pending_user_id'] ?? 0);
$purpose = (string) ($_SESSION['otp_purpose'] ?? 'register');
if (
    $userId <= 0 ||
    !in_array($purpose, ['register', 'login', 'reset'], true)
) {
    if (($_GET['purpose'] ?? '') === 'reset') {
        redirect('forgot_password.php?recovery=restart');
    }
    redirect('login.php');
}

$message = (string) ($_SESSION['otp_message'] ?? '');
$messageType = (string) ($_SESSION['otp_message_type'] ?? 'error');
$otpDeliveryPending = !empty($_SESSION['otp_delivery_pending']);
unset($_SESSION['otp_message'], $_SESSION['otp_message_type']);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $otp = trim((string) ($_POST['otp'] ?? ''));
    if (!preg_match('/^[0-9]{6}$/', $otp)) {
        log_event('OTP_FAILED', null, $userId, 'purpose=' . $purpose . '; invalid format');
        $error = 'Please enter a valid six-digit OTP.';
    } else {
        $transactionOpen = false;
        try {
            $conn->begin_transaction();
            $transactionOpen = true;
            $stmt = $conn->prepare(
                'SELECT id, otp_hash, attempts
                 FROM email_otps
                 WHERE user_id = ? AND purpose = ? AND is_used = 0 AND expires_at > NOW()
                 ORDER BY id DESC LIMIT 1 FOR UPDATE'
            );
            $stmt->bind_param('is', $userId, $purpose);
            $stmt->execute();
            $record = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$record) {
                log_event('OTP_FAILED', null, $userId, 'purpose=' . $purpose . '; expired or unavailable');
                $conn->commit();
                $transactionOpen = false;
                $error = 'OTP is invalid or expired. Request a new code.';
            } elseif (!password_verify($otp, $record['otp_hash'])) {
                $otpId = (int) $record['id'];
                $update = $conn->prepare(
                    'UPDATE email_otps
                     SET attempts = attempts + 1,
                         is_used = IF(attempts + 1 >= 3, 1, 0)
                     WHERE id = ? AND is_used = 0'
                );
                $update->bind_param('i', $otpId);
                $update->execute();
                $update->close();
                log_event('OTP_FAILED', null, $userId, 'purpose=' . $purpose);
                $triesLeft = max(0, 2 - (int) $record['attempts']);
                $conn->commit();
                $transactionOpen = false;
                $error = $triesLeft > 0
                    ? 'Incorrect OTP. ' . $triesLeft . ' attempt(s) remaining.'
                    : 'Too many incorrect codes. Request a new OTP.';
            } else {
                $otpId = (int) $record['id'];
                $markUsed = $conn->prepare('UPDATE email_otps SET is_used = 1 WHERE id = ? AND is_used = 0');
                $markUsed->bind_param('i', $otpId);
                $markUsed->execute();
                if ($markUsed->affected_rows !== 1) {
                    throw new RuntimeException('OTP has already been used.');
                }
                $markUsed->close();

                if ($purpose === 'register') {
                    $activate = $conn->prepare(
                        "UPDATE users SET email_verified = 1, account_status = 'active'
                         WHERE id = ? AND email_verified = 0 AND account_status = 'pending'"
                    );
                    $activate->bind_param('i', $userId);
                    $activate->execute();
                    if ($activate->affected_rows !== 1) {
                        throw new RuntimeException('Pending account could not be activated.');
                    }
                    $activate->close();
                    log_event('ACCOUNT_VERIFIED', null, $userId);
                    $conn->commit();
                    $transactionOpen = false;
                    unset(
                        $_SESSION['pending_user_id'],
                        $_SESSION['otp_user_id'],
                        $_SESSION['otp_purpose'],
                        $_SESSION['otp_delivery_pending']
                    );
                    redirect('login.php?verified=1');
                }

                $userStmt = $conn->prepare(
                    'SELECT id, username, fullname, email, role, account_status, email_verified, profile_complete
                     FROM users WHERE id = ? LIMIT 1'
                );
                $userStmt->bind_param('i', $userId);
                $userStmt->execute();
                $user = $userStmt->get_result()->fetch_assoc();
                $userStmt->close();
                if (!$user || $user['account_status'] !== 'active' || (int) $user['email_verified'] !== 1) {
                    throw new RuntimeException('Account is not active.');
                }

                if ($purpose === 'login') {
                    $reset = $conn->prepare(
                        "UPDATE users SET failed_attempts = 0, lockout_tier = 0, locked_until = NULL
                         WHERE id = ?"
                    );
                    $reset->bind_param('i', $userId);
                    $reset->execute();
                    $reset->close();
                    log_event('LOGIN_SUCCESS', (string) $user['username'], $userId);
                    $conn->commit();
                    $transactionOpen = false;

                    session_regenerate_id(true);
                    unset(
                        $_SESSION['otp_user_id'],
                        $_SESSION['otp_purpose'],
                        $_SESSION['otp_delivery_pending'],
                        $_SESSION['login_failure_count'],
                        $_SESSION['login_locked_until']
                    );
                    $_SESSION['user_id'] = $userId;
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['fullname'] = $user['fullname'];
                    $_SESSION['email'] = $user['email'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['last_activity'] = time();
                    $_SESSION['absolute_expires_at'] = time() + ABSOLUTE_SESSION_TIMEOUT_SECONDS;
                    redirect('dashboard.php');
                }

                $conn->commit();
                $transactionOpen = false;
                session_regenerate_id(true);
                unset($_SESSION['otp_user_id'], $_SESSION['otp_purpose'], $_SESSION['otp_delivery_pending']);
                $_SESSION['reset_user_id'] = $userId;
                $_SESSION['reset_authorized_at'] = time();
                session_write_close();
                redirect('change_password.php');
            }
        } catch (Throwable $e) {
            if ($transactionOpen) {
                $conn->rollback();
            }
            error_log('LibraryHub OTP verification failed: ' . $e->getMessage());
            $error = 'Verification could not be completed. Request a new code if needed.';
        }
    }
}

$expirySeconds = 0;
$stmt = $conn->prepare(
    'SELECT expires_at FROM email_otps
     WHERE user_id = ? AND purpose = ? AND is_used = 0
     ORDER BY id DESC LIMIT 1'
);
$stmt->bind_param('is', $userId, $purpose);
$stmt->execute();
$expiryRecord = $stmt->get_result()->fetch_assoc();
$stmt->close();
if ($expiryRecord) {
    $expirySeconds = max(0, strtotime($expiryRecord['expires_at']) - time());
}
$cooldownSeconds = 0;
$stmt = $conn->prepare('SELECT last_sent_at FROM otp_resend_limits WHERE user_id = ?');
$stmt->bind_param('i', $userId);
$stmt->execute();
$limitRecord = $stmt->get_result()->fetch_assoc();
$stmt->close();
if ($limitRecord && $limitRecord['last_sent_at']) {
    $cooldownSeconds = max(0, OTP_RESEND_COOLDOWN_SECONDS - (time() - strtotime($limitRecord['last_sent_at'])));
}

page_start('Verify OTP');
?>
<section class="card narrow auth-card">
    <span class="auth-icon" aria-hidden="true"><?= lh_icon('mail') ?></span>
    <p class="eyebrow">EMAIL VERIFICATION</p>
    <h1>Verify your email</h1>
    <p class="page-intro"><?= $otpDeliveryPending
        ? 'The verification code has not been sent yet. Use Resend code when it becomes available.'
        : 'A six-digit code was sent to the email address on your account. It is valid for five minutes.' ?></p>
    <?php if ($message !== ''): ?><p class="message <?= $messageType === 'success' ? 'success' : 'error' ?>"><?= h($message) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="message error"><?= h($error) ?></p><?php endif; ?>
    <?php if ($expirySeconds > 0): ?><p class="help" data-otp-expiry="<?= $expirySeconds ?>"></p><?php endif; ?>
    <form action="verify_otp.php" method="post">
        <?= csrf_field() ?>
        <div class="form-group">
            <label for="otp">Verification code <span class="required">*</span></label>
            <input class="otp-input" id="otp" name="otp" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
        </div>
        <button class="button-block" type="submit">Verify code</button>
    </form>
    <form action="resend_otp.php" method="post" class="form-group">
        <?= csrf_field() ?>
        <p id="resend-countdown" class="help" data-otp-countdown="<?= $cooldownSeconds ?>" data-button-id="resend-button"></p>
        <button id="resend-button" class="button-secondary button-block" type="submit" <?= $cooldownSeconds > 0 ? 'disabled' : '' ?>>Resend code</button>
    </form>
    <?php if ($purpose === 'login'): ?>
        <form action="login.php" method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="cancel_login_otp" value="1">
            <button type="submit" class="button-secondary button-block">Return to log in</button>
        </form>
    <?php else: ?>
        <p><a href="login.php">Return to log in</a></p>
    <?php endif; ?>
</section>
<?php page_end(); ?>
