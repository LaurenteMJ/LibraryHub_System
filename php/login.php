<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';

$message = '';
$usernameInput = '';
$loginFlash = null;
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (isset($_SESSION['login_flash']) && is_array($_SESSION['login_flash'])) {
        $loginFlash = $_SESSION['login_flash'];
        unset($_SESSION['login_flash']);
    } else {
        unset($_SESSION['login_failure_count'], $_SESSION['login_locked_until']);
    }
}
$lockedSeconds = max(0, (int) ($_SESSION['login_locked_until'] ?? 0) - time());
if ($lockedSeconds === 0) {
    unset($_SESSION['login_locked_until']);
}
$attemptsRemaining = 3 - ((int) ($_SESSION['login_failure_count'] ?? 0) % 3);
if ($lockedSeconds > 0) {
    $attemptsRemaining = 0;
}
if ($loginFlash !== null) {
    $message = (string) ($loginFlash['message'] ?? '');
    $usernameInput = (string) ($loginFlash['username'] ?? '');
    $attemptsRemaining = (int) ($loginFlash['attempts_remaining'] ?? $attemptsRemaining);
}
unset($_SESSION['last_login_username']);
if (!empty($_SESSION['idle_expired'])) {
    $message = 'Your session expired after ' . (int) (IDLE_SESSION_TIMEOUT_SECONDS / 60)
        . ' minutes of inactivity. Please log in again.';
    unset($_SESSION['idle_expired']);
}
if (!empty($_SESSION['absolute_expired']) || isset($_GET['absolute'])) {
    $message = 'Your session reached its maximum lifetime and ended. Please log in again.';
    unset($_SESSION['absolute_expired']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $invalidatePendingLoginOtp = static function (): void {
        global $conn;

        $pendingUserId = (int) ($_SESSION['otp_user_id'] ?? 0);
        if (($_SESSION['otp_purpose'] ?? '') === 'login' && $pendingUserId > 0) {
            $invalidate = $conn->prepare(
                "UPDATE email_otps SET is_used = 1
                 WHERE user_id = ? AND purpose = 'login' AND is_used = 0"
            );
            $invalidate->bind_param('i', $pendingUserId);
            $invalidate->execute();
            $invalidate->close();
            unset($_SESSION['otp_user_id'], $_SESSION['otp_purpose'], $_SESSION['otp_delivery_pending']);
        }
    };

    if (($_POST['cancel_login_otp'] ?? '') === '1') {
        $invalidatePendingLoginOtp();
        redirect('login.php');
    }

    $invalidatePendingLoginOtp();
    $usernameTyped = is_string($_POST['username'] ?? null) ? $_POST['username'] : '';
    $usernameInput = $usernameTyped;
    $username = trim($usernameTyped);
    $clientFailures = (int) ($_SESSION['login_failure_count'] ?? 0);

    if ($lockedSeconds > 0) {
        $message = 'Please wait until the cooldown ends before trying again.';
    } elseif (!verify_captcha((string) ($_POST['captcha'] ?? ''))) {
        $message = 'Please enter the characters shown in the CAPTCHA.';
    } else {
        $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
        $block = $conn->prepare(
            'SELECT blocked_until FROM ip_blocks WHERE ip_address = ? AND blocked_until > NOW() LIMIT 1'
        );
        $block->bind_param('s', $ip);
        $block->execute();
        $ipBlocked = $block->get_result()->fetch_assoc();
        $block->close();

        if ($ipBlocked) {
            $message = 'Invalid username or password.';
        } else {
            try {
                $password = (string) ($_POST['password'] ?? '');
                $emailCredentialMatched = false;
                $ambiguousEmailLogin = false;
                if (filter_var($username, FILTER_VALIDATE_EMAIL)) {
                    $stmt = $conn->prepare(
                        'SELECT id, username, fullname, email, password_hash, email_verified,
                                account_status, role, failed_attempts, lockout_tier, locked_until,
                                profile_complete
                         FROM users WHERE LOWER(email) = LOWER(?)'
                    );
                    $stmt->bind_param('s', $username);
                    $stmt->execute();
                    $emailUsers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                    $stmt->close();

                    $matchingUsers = users_matching_password($emailUsers, $password);
                    if (count($matchingUsers) === 1) {
                        $user = $matchingUsers[0];
                        $emailCredentialMatched = true;
                    } elseif (count($matchingUsers) > 1) {
                        $user = null;
                        $ambiguousEmailLogin = true;
                    } else {
                        $user = count($emailUsers) === 1 ? $emailUsers[0] : null;
                    }
                } else {
                    $stmt = $conn->prepare(
                        'SELECT id, username, fullname, email, password_hash, email_verified,
                                account_status, role, failed_attempts, lockout_tier, locked_until,
                                profile_complete
                         FROM users WHERE username = ? LIMIT 1'
                    );
                    $stmt->bind_param('s', $username);
                    $stmt->execute();
                    $user = $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                }

                $validCredentials = $user && (
                    $emailCredentialMatched || password_verify($password, $user['password_hash'])
                );
                $currentlyLocked = $user && $user['locked_until'] !== null
                    && strtotime($user['locked_until']) > time();

                if ($ambiguousEmailLogin) {
                    $message = 'More than one account matches this email. Please log in using your username.';
                } elseif (
                    $user &&
                    $validCredentials &&
                    !$currentlyLocked &&
                    $user['account_status'] === 'locked'
                ) {
                    $unlock = $conn->prepare(
                        "UPDATE users SET account_status = 'active' WHERE id = ? AND account_status = 'locked'"
                    );
                    $userId = (int) $user['id'];
                    $unlock->bind_param('i', $userId);
                    $unlock->execute();
                    $unlock->close();
                    $user['account_status'] = 'active';
                }

                if (!$validCredentials || $currentlyLocked) {
                    $failure = record_failed_authentication(
                        $usernameTyped,
                        $user ?: null,
                        (bool) $currentlyLocked
                    );
                    $lockedSeconds = $failure['locked_seconds'];
                    if ($currentlyLocked) {
                        $lockedSeconds = max(0, strtotime($user['locked_until']) - time());
                    }
                    if (!$currentlyLocked) {
                        $clientFailures++;
                        if (!$user) {
                            $lockedSeconds = authentication_cooldown_seconds($clientFailures);
                        }
                    }
                    $_SESSION['login_failure_count'] = $clientFailures;
                    if ($lockedSeconds > 0) {
                        $_SESSION['login_locked_until'] = time() + $lockedSeconds;
                    }
                    $attemptsRemaining = $lockedSeconds > 0
                        ? 0
                        : 3 - ($clientFailures % 3);
                    $message = 'Invalid username or password.';
                } elseif (
                    (int) $user['email_verified'] !== 1 ||
                    $user['account_status'] !== 'active' ||
                    (int) $user['profile_complete'] !== 1
                ) {
                    $clientFailures++;
                    $_SESSION['login_failure_count'] = $clientFailures;
                    $attemptsRemaining = 3 - ($clientFailures % 3);
                    $message = 'Invalid username or password.';
                    log_event('LOGIN_FAILED', $usernameTyped, (int) $user['id']);
                    enforce_ip_failure_block($ip);
                } else {
                    $otp = (string) random_int(100000, 999999);
                    $otpHash = password_hash($otp, PASSWORD_DEFAULT);
                    $userId = (int) $user['id'];
                    $conn->begin_transaction();
                    $invalidate = $conn->prepare(
                        "UPDATE email_otps SET is_used = 1
                         WHERE user_id = ? AND purpose = 'login' AND is_used = 0"
                    );
                    $invalidate->bind_param('i', $userId);
                    $invalidate->execute();
                    $invalidate->close();
                    $otpInsert = $conn->prepare(
                        "INSERT INTO email_otps
                            (user_id, otp_hash, purpose, expires_at, is_used, attempts)
                         VALUES (?, ?, 'login', DATE_ADD(NOW(), INTERVAL 5 MINUTE), 0, 0)"
                    );
                    $otpInsert->bind_param('is', $userId, $otpHash);
                    $otpInsert->execute();
                    $otpInsert->close();

                    $limit = $conn->prepare(
                        'INSERT INTO otp_resend_limits (user_id, window_started_at, resend_count, last_sent_at)
                         VALUES (?, NOW(), 0, NOW())
                         ON DUPLICATE KEY UPDATE
                            resend_count = IF(TIMESTAMPDIFF(SECOND, window_started_at, NOW()) >= 900, 0, resend_count),
                            window_started_at = IF(TIMESTAMPDIFF(SECOND, window_started_at, NOW()) >= 900, NOW(), window_started_at),
                            last_sent_at = NOW()'
                    );
                    $limit->bind_param('i', $userId);
                    $limit->execute();
                    $limit->close();

                    $expiry = (new DateTimeImmutable('+5 minutes'))->format('g:i A T');
                    $otpEmail = build_otp_email('login', (string) $user['fullname'], $otp, $expiry);
                    try {
                        send_mail(
                            $user['email'],
                            $user['fullname'],
                            'Your LibraryHub log-in code',
                            $otpEmail['html'],
                            $otpEmail['text']
                        );
                    } catch (Throwable $mailError) {
                        throw new RuntimeException('MAIL_SEND_FAILED: ' . $mailError->getMessage(), 0, $mailError);
                    }
                    log_event('OTP_SENT', (string) $user['username'], $userId, 'purpose=login');
                    $conn->commit();

                    session_regenerate_id(true);
                    $_SESSION['otp_user_id'] = $userId;
                    $_SESSION['otp_purpose'] = 'login';
                    redirect('verify_otp.php');
                }
            } catch (Throwable $e) {
                if ($conn->in_transaction) {
                    $conn->rollback();
                }
                error_log('LibraryHub login failure: ' . $e->getMessage());
                $message = str_starts_with($e->getMessage(), 'MAIL_SEND_FAILED:')
                    ? 'We could not send your log-in verification code right now. Check your internet connection and try again.'
                    : 'Sign-in could not be completed. Please try again.';
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $_SESSION['login_flash'] = [
        'message' => $message,
        'username' => $usernameInput,
        'attempts_remaining' => $attemptsRemaining,
    ];
    redirect('login.php');
}

$showForgot = (int) ($_SESSION['login_failure_count'] ?? 0) >= 2;
page_start('Log-in');
?>
<section class="card narrow auth-card">
    <span class="auth-icon" aria-hidden="true"><?= lh_icon('lock') ?></span>
    <p class="eyebrow">WELCOME BACK</p>
    <h1>Log in to LibraryHub</h1>
    <p class="page-intro">Sign in to manage your account and library requests.</p>
    <?php if (isset($_GET['verified'])): ?><p class="message success">Email verified successfully. You can now log in.</p><?php endif; ?>
    <?php if (isset($_GET['logged_out'])): ?><p class="message success">You have been logged out.</p><?php endif; ?>
    <?php if ($message !== ''): ?><p class="message error"><?= h($message) ?></p><?php endif; ?>
    <p class="help" id="login-attempts" role="status" aria-live="polite" <?= $attemptsRemaining === 0 ? 'hidden' : '' ?>>
        You have <?= $attemptsRemaining > 0 ? $attemptsRemaining : 3 ?> login attempts remaining.
    </p>
    <form action="login.php" method="post" autocomplete="off"
        data-login-form data-preserve-username="<?= $usernameInput !== '' ? 'true' : 'false' ?>">
        <?= csrf_field() ?>
        <div class="form-group">
            <label for="username">Username or Email <span class="required">*</span></label>
            <input id="username" name="username" type="text" minlength="6" maxlength="100" value="<?= h($usernameInput) ?>"
                required autocomplete="off" autocapitalize="none" spellcheck="false" readonly
                onfocus="this.readOnly = false"
                placeholder="Enter your username or email">
            <p class="help">If multiple accounts share an email, sign in with your username.</p>
        </div>
        <div class="form-group">
            <label for="password">Password <span class="required">*</span></label>
            <input id="password" type="password" name="password" maxlength="64" required autocomplete="new-password" readonly
                onfocus="this.readOnly = false">
            <label><input type="checkbox" data-password-toggle="password"> Show Password</label>
        </div>
        <div class="form-group">
            <label for="captcha">CAPTCHA <span class="required">*</span></label>
            <div class="captcha-box">
                <img id="captcha-image" src="captcha.php" alt="Five uppercase CAPTCHA characters">
                <button type="button" data-captcha-refresh="captcha-image">Refresh image</button>
            </div>
            <p class="help">Type the 5 uppercase characters. I, O, 0, and 1 are not used; letter case does not matter.</p>
            <input id="captcha" name="captcha" maxlength="5" minlength="5" required autocomplete="off" autocapitalize="characters" spellcheck="false">
        </div>
        <?php if ($lockedSeconds > 0): ?>
            <p class="message error" role="alert" data-lockout-countdown="<?= $lockedSeconds ?>">You can't log in for the next <?= $lockedSeconds ?> seconds.</p>
        <?php endif; ?>
        <button class="button-block" type="submit" <?= $lockedSeconds > 0 ? 'disabled' : '' ?>>Log in</button>
        <?php if ($showForgot): ?>
            <p class="forgot-password-prompt"><a href="forgot_password.php">Forgot Password? Reset Here</a></p>
        <?php endif; ?>
        <p class="auth-switch">New to LibraryHub? <a href="register.php">Please register here</a></p>
    </form>
</section>
<?php page_end(); ?>
