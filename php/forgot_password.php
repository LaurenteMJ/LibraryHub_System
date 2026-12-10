<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';

$questions = [
    1 => 'What was the name of your first pet?',
    2 => 'Who was your best friend in elementary school?',
    3 => 'Who was your favorite teacher in high school?',
    4 => 'What is your mother’s maiden first name?',
    5 => 'What street did you live on in Grade 1?',
    6 => 'What was the first song you learned by heart?',
    7 => 'What was the name of your elementary school?',
    8 => 'What dish did you cook for the first time?',
];
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    unset(
        $_SESSION['forgot_question_ids'],
        $_SESSION['forgot_candidate_user_id'],
        $_SESSION['forgot_candidate_username']
    );
}
$step = isset($_SESSION['forgot_question_ids']) ? 'answer' : 'identify';
$message = '';
$error = '';
$recoveryNotice = '';
if (($_GET['recovery'] ?? '') === 'restart') {
    $recoveryNotice = 'Your password-reset session ended before verification was complete. Start recovery again.';
} elseif (($_GET['recovery'] ?? '') === 'expired') {
    $recoveryNotice = 'Password-reset verification expired. Start recovery again.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    if ($step === 'identify') {
        $captchaValid = verify_captcha((string) ($_POST['captcha'] ?? ''));
        $username = trim((string) ($_POST['username'] ?? ''));
        if (!$captchaValid) {
            $error = 'Please enter the characters shown in the CAPTCHA.';
        } else {
            $user = null;
            if (preg_match('/^[A-Za-z][A-Za-z0-9]{5,19}$/', $username)) {
                $stmt = $conn->prepare(
                    'SELECT id, username, email, fullname, failed_attempts, lockout_tier, locked_until
                     FROM users
                     WHERE username = ? AND email_verified = 1 AND account_status = "active"
                     LIMIT 1'
                );
                $stmt->bind_param('s', $username);
                $stmt->execute();
                $user = $stmt->get_result()->fetch_assoc();
                $stmt->close();
            } elseif (filter_var($username, FILTER_VALIDATE_EMAIL)) {
                $stmt = $conn->prepare(
                    'SELECT id, username, email, fullname, failed_attempts, lockout_tier, locked_until
                     FROM users
                     WHERE LOWER(email) = LOWER(?)
                       AND email_verified = 1 AND account_status = "active"'
                );
                $stmt->bind_param('s', $username);
                $stmt->execute();
                $emailUsers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $stmt->close();
                if (count($emailUsers) === 1) {
                    $user = $emailUsers[0];
                } elseif (count($emailUsers) > 1) {
                    $user = null;
                    $error = 'More than one account uses this email. Enter the account username to continue.';
                }
            }

            if ($error === '' && $user) {
                $userId = (int) $user['id'];
                $stmt = $conn->prepare('SELECT question_id FROM auth_answers WHERE user_id = ? ORDER BY id');
                $stmt->bind_param('i', $userId);
                $stmt->execute();
                $result = $stmt->get_result();
                $questionIds = [];
                while ($row = $result->fetch_assoc()) {
                    $questionIds[] = (int) $row['question_id'];
                }
                $stmt->close();
                if (count($questionIds) !== 3) {
                    $questionIds = array_slice(array_keys($questions), 0, 3);
                    $user = null;
                }
            } elseif ($error === '') {
                $questionIds = [1, 2, 3];
            }

            if ($error === '') {
                $_SESSION['forgot_question_ids'] = $questionIds;
                $_SESSION['forgot_candidate_user_id'] = $user ? (int) $user['id'] : 0;
                $_SESSION['forgot_candidate_username'] = $user['username'] ?? $username;
                if ($user) {
                    log_event('RESET_REQUESTED', $user['username'], (int) $user['id']);
                } else {
                    log_event('RESET_REQUESTED', $username);
                }
                $step = 'answer';
                $message = 'If the information matches an account, answer one of its registered questions to continue.';
            }
        }
    } else {
        $username = (string) ($_SESSION['forgot_candidate_username'] ?? '');
        $questionIds = $_SESSION['forgot_question_ids'] ?? [];
        $questionId = (int) ($_POST['question_id'] ?? 0);
        $answer = trim((string) ($_POST['answer'] ?? ''));
        $answerAgain = trim((string) ($_POST['answer_again'] ?? ''));

        if (!in_array($questionId, $questionIds, true)) {
            $error = 'Choose one of the questions registered to this account.';
        } elseif (normalize_auth_answer($answer) !== normalize_auth_answer($answerAgain)) {
            $error = 'Mismatch Answer.';
        } elseif (
            preg_match_all('/./us', $answer, $characters) < 2 ||
            count($characters[0]) > 50 ||
            !preg_match('/^\p{L}+(?: \p{L}+)*$/u', $answer)
        ) {
            $error = 'Answer must be 2–50 letters and single spaces only.';
        } else {
            $userId = (int) ($_SESSION['forgot_candidate_user_id'] ?? 0);
            $user = null;
            $storedHash = null;
            if ($userId > 0) {
                $stmt = $conn->prepare(
                    'SELECT id, username, fullname, email, failed_attempts, lockout_tier,
                            locked_until, account_status
                     FROM users WHERE id = ? LIMIT 1'
                );
                $stmt->bind_param('i', $userId);
                $stmt->execute();
                $user = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($user) {
                    $answerStmt = $conn->prepare(
                        'SELECT answer_hash FROM auth_answers WHERE user_id = ? AND question_id = ? LIMIT 1'
                    );
                    $answerStmt->bind_param('ii', $userId, $questionId);
                    $answerStmt->execute();
                    $storedHash = $answerStmt->get_result()->fetch_column();
                    $answerStmt->close();
                }
            }

            $answerValid = $user && $storedHash &&
                $user['account_status'] === 'active' &&
                ($user['locked_until'] === null || strtotime($user['locked_until']) <= time()) &&
                verify_auth_answer($answer, $storedHash);

            if (!$answerValid) {
                $locked = $user && $user['locked_until'] !== null && strtotime($user['locked_until']) > time();
                record_failed_authentication($username, $user ?: null, (bool) $locked);
                $error = 'The information could not be verified. Check your answer or try again later.';
            } else {
                $otp = (string) random_int(100000, 999999);
                $otpHash = password_hash($otp, PASSWORD_DEFAULT);
                $conn->begin_transaction();
                $invalidate = $conn->prepare(
                    "UPDATE email_otps SET is_used = 1
                     WHERE user_id = ? AND purpose = 'reset' AND is_used = 0"
                );
                $invalidate->bind_param('i', $userId);
                $invalidate->execute();
                $invalidate->close();
                $insert = $conn->prepare(
                    "INSERT INTO email_otps
                        (user_id, otp_hash, purpose, expires_at, is_used, attempts)
                     VALUES (?, ?, 'reset', DATE_ADD(NOW(), INTERVAL 5 MINUTE), 0, 0)"
                );
                $insert->bind_param('is', $userId, $otpHash);
                $insert->execute();
                $insert->close();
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
                $otpEmail = build_otp_email('reset', (string) $user['fullname'], $otp, $expiry);
                send_mail(
                    $user['email'],
                    $user['fullname'],
                    'Your LibraryHub password reset code',
                    $otpEmail['html'],
                    $otpEmail['text']
                );
                log_event('OTP_SENT', $username, $userId, 'purpose=reset');
                $conn->commit();

                session_regenerate_id(true);
                unset(
                    $_SESSION['forgot_question_ids'],
                    $_SESSION['forgot_candidate_user_id'],
                    $_SESSION['forgot_candidate_username']
                );
                $_SESSION['otp_user_id'] = $userId;
                $_SESSION['otp_purpose'] = 'reset';
                session_write_close();
                redirect('verify_otp.php?purpose=reset');
            }
        }
    }
}

$questionIds = $_SESSION['forgot_question_ids'] ?? [];
page_start('Forgot Password');
?>
<section class="card narrow auth-card recovery-card">
    <span class="auth-icon" aria-hidden="true"><?= lh_icon('key') ?></span>
    <p class="eyebrow">ACCOUNT RECOVERY</p>
    <h1>Forgot Password</h1>
    <p class="page-intro">Verify your account details to securely reset your password.</p>
    <?php if ($recoveryNotice !== ''): ?><p class="message error"><?= h($recoveryNotice) ?></p><?php endif; ?>
    <?php if ($message !== ''): ?><p class="message success"><?= h($message) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="message error"><?= h($error) ?></p><?php endif; ?>
    <?php if ($step === 'identify'): ?>
        <form action="forgot_password.php" method="post" autocomplete="off">
            <?= csrf_field() ?>
            <div class="form-group">
                <label for="username">Username or Email <span class="required">*</span></label>
                <input id="username" name="username" type="text" minlength="6" maxlength="100" required autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="Enter your username or email">
                <p class="help">If multiple accounts share an email, use the account's username.</p>
            </div>
            <div class="form-group">
                <label for="captcha">CAPTCHA <span class="required">*</span></label>
                <div class="captcha-box">
                    <img id="captcha-image" src="captcha.php" alt="CAPTCHA image">
                    <button type="button" data-captcha-refresh="captcha-image">Refresh image</button>
                </div>
                <p class="help">Enter the 5 characters shown. Letter case does not matter.</p>
                <input id="captcha" name="captcha" maxlength="5" required autocomplete="off" autocapitalize="characters" spellcheck="false">
            </div>
            <button class="auth-submit button-block" type="submit">Continue <span aria-hidden="true">→</span></button>
        </form>
    <?php else: ?>
        <p class="recovery-step-note">Answer one of your saved security questions to verify it’s you.</p>
        <form action="forgot_password.php" method="post" autocomplete="off">
            <?= csrf_field() ?>
            <div class="form-group">
                <label for="question-id">Choose the following question <span class="required">*</span></label>
                <select id="question-id" name="question_id" required>
                    <option value="">Choose one</option>
                    <?php foreach ($questionIds as $questionId): ?>
                        <?php if (isset($questions[$questionId])): ?>
                            <option value="<?= (int) $questionId ?>">Q<?= (int) $questionId ?> — <?= h($questions[$questionId]) ?></option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="answer">Your Answer <span class="required">*</span></label>
                <input id="answer" name="answer" maxlength="50" required autocomplete="off">
            </div>
            <div class="form-group">
                <label for="answer-again">Re-enter Answer <span class="required">*</span></label>
                <input id="answer-again" name="answer_again" maxlength="50" required autocomplete="off">
            </div>
            <button class="auth-submit button-block" type="submit">Verify Answer <span aria-hidden="true">→</span></button>
        </form>
    <?php endif; ?>
</section>
<?php page_end(); ?>
