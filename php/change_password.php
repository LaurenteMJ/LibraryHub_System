<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';

$userId = (int) ($_SESSION['reset_user_id'] ?? 0);
$authorizedAt = (int) ($_SESSION['reset_authorized_at'] ?? 0);
if ($userId <= 0 || $authorizedAt <= 0 || time() - $authorizedAt > 10 * 60) {
    unset($_SESSION['reset_user_id'], $_SESSION['reset_authorized_at']);
    redirect('forgot_password.php?recovery=expired');
}

$error = '';
$success = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');
    if (strlen($password) < 8 || strlen($password) > 64) {
        $error = 'Password must be 8–64 characters.';
    } elseif (password_strength($password) === 'Weak') {
        $error = 'Password must include a lowercase letter, uppercase letter, number, and symbol.';
    } elseif ($password !== $confirm) {
        $error = 'Mismatch Password';
    } else {
        $transactionOpen = false;
        try {
            $conn->begin_transaction();
            $transactionOpen = true;
            $stmt = $conn->prepare('SELECT password_hash, fullname, email FROM users WHERE id = ? FOR UPDATE');
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$user) {
                throw new RuntimeException('Reset account is unavailable.');
            }
            $recent = [];
            if (password_verify($password, $user['password_hash'])) {
                $recent[] = $user['password_hash'];
            }
            $history = $conn->prepare(
                'SELECT password_hash FROM password_history WHERE user_id = ? ORDER BY id DESC LIMIT 2'
            );
            $history->bind_param('i', $userId);
            $history->execute();
            $historyResult = $history->get_result();
            while ($row = $historyResult->fetch_assoc()) {
                $recent[] = $row['password_hash'];
            }
            $history->close();
            foreach ($recent as $hash) {
                if (password_verify($password, $hash)) {
                    throw new DomainException('You cannot reuse a recent password.');
                }
            }

            $oldHash = $user['password_hash'];
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $saveHistory = $conn->prepare(
                'INSERT INTO password_history (user_id, password_hash) VALUES (?, ?)'
            );
            $saveHistory->bind_param('is', $userId, $oldHash);
            $saveHistory->execute();
            $saveHistory->close();
            $trim = $conn->prepare(
                'DELETE FROM password_history
                 WHERE user_id = ? AND id NOT IN (
                    SELECT id FROM (
                        SELECT id FROM password_history WHERE user_id = ? ORDER BY id DESC LIMIT 3
                    ) AS recent_history
                 )'
            );
            $trim->bind_param('ii', $userId, $userId);
            $trim->execute();
            $trim->close();

            $update = $conn->prepare(
                'UPDATE users SET password_hash = ?, failed_attempts = 0,
                    lockout_tier = 0, locked_until = NULL WHERE id = ?'
            );
            $update->bind_param('si', $newHash, $userId);
            $update->execute();
            $update->close();

            $when = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d H:i:s T');
            $html = '<h2>Your password was changed</h2><p>Your LibraryHub password was changed at ' .
                h($when) . ' Philippine time. If this was not you, contact the library administrator immediately.</p>';
            $text = 'Your LibraryHub password was changed at ' . $when .
                ' Philippine time. If this was not you, contact the library administrator immediately.';
            send_mail($user['email'], $user['fullname'], 'Your password was changed', $html, $text);
            log_event('PASSWORD_CHANGED', null, $userId);
            log_event('ALERT_EMAIL_SENT', null, $userId, 'password changed');
            $conn->commit();
            $transactionOpen = false;
            unset($_SESSION['reset_user_id'], $_SESSION['reset_authorized_at']);
            $success = true;
        } catch (DomainException $e) {
            if ($transactionOpen) $conn->rollback();
            $error = $e->getMessage();
        } catch (Throwable $e) {
            if ($transactionOpen) $conn->rollback();
            error_log('LibraryHub password reset failed: ' . $e->getMessage());
            $error = 'Password could not be changed. Please restart password recovery.';
        }
    }
}

page_start('Change Password');
?>
<section class="card narrow auth-card">
    <span class="auth-icon" aria-hidden="true"><?= lh_icon('lock') ?></span>
    <p class="eyebrow">ACCOUNT SECURITY</p>
    <h1>Change Password</h1>
    <?php if ($error !== ''): ?><p class="message error"><?= h($error) ?></p><?php endif; ?>
    <?php if ($success): ?>
        <p class="message success">Your password was changed successfully.</p>
        <p><a class="button" href="login.php"><?= lh_icon('arrow-right') ?>Go to log in</a></p>
    <?php else: ?>
        <p class="page-intro">Choose a new password that you have not used recently.</p>
        <form action="change_password.php" method="post">
            <?= csrf_field() ?>
            <div class="form-group">
                <label for="password">Enter Password <span class="required">*</span></label>
                <div class="password-input-wrap">
                    <input id="password" type="password" name="password" minlength="8" maxlength="64"
                        data-password-meter="password-strength" required autocomplete="new-password">
                    <button class="password-eye" type="button" data-password-toggle="password" aria-label="Show password" aria-pressed="false">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                    </button>
                </div>
                <p class="help">Strength: <span id="password-strength" class="meter">Weak</span>.</p>
                <p class="help">Use 8–64 characters, including a lowercase letter, uppercase letter, number, and symbol.</p>
            </div>
            <div class="form-group">
                <label for="confirm-password">Re-enter Password <span class="required">*</span></label>
                <div class="password-input-wrap">
                    <input id="confirm-password" type="password" name="confirm_password" minlength="8" maxlength="64" required autocomplete="new-password">
                    <button class="password-eye" type="button" data-password-toggle="confirm-password" aria-label="Show password" aria-pressed="false">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                    </button>
                </div>
            </div>
            <button class="button-block" type="submit">Change Password</button>
        </form>
    <?php endif; ?>
</section>
<?php page_end(); ?>
