<?php

declare(strict_types=1);

date_default_timezone_set('Asia/Manila');
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/db_connect.php';
ini_set('error_log', (string) $appConfig['log_file']);

$sessionSettings = $appConfig['session'] ?? [];
$idleTimeout = filter_var(
    $sessionSettings['idle_timeout_seconds'] ?? 30 * 60,
    FILTER_VALIDATE_INT
);
$absoluteTimeout = filter_var(
    $sessionSettings['absolute_timeout_seconds'] ?? 10,
    FILTER_VALIDATE_INT
);
$absoluteWarning = filter_var(
    $sessionSettings['absolute_warning_seconds'] ?? 5,
    FILTER_VALIDATE_INT
);
if (
    $idleTimeout === false || $idleTimeout < 60 ||
    $absoluteTimeout === false || $absoluteTimeout < 1 ||
    $absoluteWarning === false || $absoluteWarning < 1 || $absoluteWarning >= $absoluteTimeout
) {
    throw new RuntimeException('Session timeout configuration is invalid.');
}
define('IDLE_SESSION_TIMEOUT_SECONDS', $idleTimeout);
define('ABSOLUTE_SESSION_TIMEOUT_SECONDS', $absoluteTimeout);
define('ABSOLUTE_SESSION_WARNING_SECONDS', $absoluteWarning);
define('OTP_RESEND_COOLDOWN_SECONDS', 30);

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cache-Control: no-store, private');

$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_name('LIBRARYHUBSESSID');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => '',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$now = time();
$script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$expirationReason = null;
if (isset($_SESSION['user_id'])) {
    if (!isset($_SESSION['absolute_expires_at'])) {
        $_SESSION['absolute_expires_at'] = $now + ABSOLUTE_SESSION_TIMEOUT_SECONDS;
    }
    $absoluteRemaining = max(0, (int) $_SESSION['absolute_expires_at'] - $now);
    if ($absoluteRemaining <= 0) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['absolute_expired'] = true;
        $expirationReason = 'absolute';
    }
}

$lastActivity = (int) ($_SESSION['last_activity'] ?? $now);
$idleRemaining = isset($_SESSION['user_id'])
    ? max(0, IDLE_SESSION_TIMEOUT_SECONDS - ($now - $lastActivity))
    : IDLE_SESSION_TIMEOUT_SECONDS;
if (isset($_SESSION['user_id']) && $idleRemaining <= 0) {
    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['idle_expired'] = true;
    $expirationReason = 'idle';
    $idleRemaining = IDLE_SESSION_TIMEOUT_SECONDS;
} elseif (isset($_SESSION['user_id'])) {
    $passiveScripts = ['monitor_data.php', 'captcha.php', 'username_available.php'];
    if (!in_array($script, $passiveScripts, true)) {
        $_SESSION['last_activity'] = $now;
        $idleRemaining = IDLE_SESSION_TIMEOUT_SECONDS;
    }
}
if (!isset($_SESSION['user_id'])) {
    $_SESSION['last_activity'] = $now;
}
if (isset($_SESSION['user_id'])) {
    $_SESSION['idle_remaining'] = $idleRemaining;
} else {
    unset($_SESSION['idle_remaining']);
}
if (
    $expirationReason !== null &&
    ($script !== 'login.php' || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET')
) {
    header('Location: login.php?' . $expirationReason . '=1');
    exit;
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function password_strength(string $password): string
{
    $meetsRequirements = strlen($password) >= 8
        && strlen($password) <= 64
        && preg_match('/[a-z]/', $password)
        && preg_match('/[A-Z]/', $password)
        && preg_match('/[0-9]/', $password)
        && preg_match('/[^\p{L}\p{N}\s]/u', $password);
    if (!$meetsRequirements) {
        return 'Weak';
    }
    if (strlen($password) >= 12) {
        return 'Strong';
    }
    return 'Medium';
}

function redirect(string $location): never
{
    header('Location: ' . $location);
    exit;
}

/**
 * Store a one-time message so a redirected page can show it once.
 */
function flash_set(string $key, string $type, string $message): void
{
    if (!isset($_SESSION['_flash']) || !is_array($_SESSION['_flash'])) {
        $_SESSION['_flash'] = [];
    }
    $_SESSION['_flash'][$key] = [
        'type' => $type === 'error' ? 'error' : 'success',
        'message' => $message,
    ];
}

/**
 * Read and clear a one-time message.
 *
 * @return array{type: string, message: string}|null
 */
function flash_take(string $key): ?array
{
    if (!isset($_SESSION['_flash'][$key]) || !is_array($_SESSION['_flash'][$key])) {
        return null;
    }

    $flash = $_SESSION['_flash'][$key];
    unset($_SESSION['_flash'][$key]);
    if (isset($_SESSION['_flash']) && $_SESSION['_flash'] === []) {
        unset($_SESSION['_flash']);
    }

    return [
        'type' => ($flash['type'] ?? 'success') === 'error' ? 'error' : 'success',
        'message' => (string) ($flash['message'] ?? ''),
    ];
}

function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' .
        h(csrf_token()) . '">';
}

function log_event(
    string $eventType,
    ?string $usernameTyped = null,
    ?int $userId = null,
    string $details = ''
): void {
    global $conn;

    $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
    $agent = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'), 0, 500);
    $details = substr($details, 0, 1000);

    $stmt = $conn->prepare(
        'INSERT INTO activity_log
            (event_type, username_typed, user_id, ip_address, user_agent, details)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param(
        'ssisss',
        $eventType,
        $usernameTyped,
        $userId,
        $ip,
        $agent,
        $details
    );
    $stmt->execute();
    $stmt->close();
}

function bind_params(mysqli_stmt $stmt, string $types, array &$values): void
{
    $references = [];
    foreach ($values as $key => &$value) {
        $references[$key] = &$value;
    }
    unset($value);
    if ($types !== '') {
        $stmt->bind_param($types, ...$references);
    }
}

function users_matching_password(array $users, string $password): array
{
    $matches = [];
    foreach ($users as $user) {
        if (isset($user['password_hash']) && password_verify($password, (string) $user['password_hash'])) {
            $matches[] = $user;
        }
    }

    return $matches;
}

function normalize_auth_answer(string $answer): string
{
    return mb_strtolower(trim($answer), 'UTF-8');
}

function verify_auth_answer(string $answer, string $storedHash): bool
{
    $normalizedAnswer = normalize_auth_answer($answer);
    if (password_verify($normalizedAnswer, $storedHash)) {
        return true;
    }

    $legacyAnswer = strtolower(trim($answer));
    return $legacyAnswer !== $normalizedAnswer && password_verify($legacyAnswer, $storedHash);
}

function authentication_cooldown_seconds(int $failedAttempts): int
{
    if ($failedAttempts < 3 || $failedAttempts % 3 !== 0) {
        return 0;
    }

    $tier = min(3, intdiv($failedAttempts, 3));
    return [0, 15, 30, 60][$tier];
}

function enforce_ip_failure_block(string $ip): void
{
    global $conn;

    $countStmt = $conn->prepare(
        "SELECT COUNT(*) AS failures FROM activity_log
         WHERE event_type = 'LOGIN_FAILED' AND ip_address = ?
           AND created_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)"
    );
    $countStmt->bind_param('s', $ip);
    $countStmt->execute();
    $ipFailures = (int) $countStmt->get_result()->fetch_assoc()['failures'];
    $countStmt->close();
    if ($ipFailures < 10) {
        return;
    }

    $blockedUntil = date('Y-m-d H:i:s', time() + 600);
    $block = $conn->prepare(
        'INSERT INTO ip_blocks (ip_address, blocked_until, failure_count)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE blocked_until = VALUES(blocked_until),
                                 failure_count = VALUES(failure_count)'
    );
    $block->bind_param('ssi', $ip, $blockedUntil, $ipFailures);
    $block->execute();
    $block->close();
    log_event('IP_BLOCKED', null, null, $ipFailures . ' failures in 10 minutes');
}

function record_failed_authentication(string $username, ?array $user, bool $alreadyLocked = false): array
{
    global $conn, $appConfig;

    $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
    $attempts = 0;
    $tier = 0;
    $previousTier = 0;
    $userId = null;
    $newLockSeconds = 0;

    if ($user !== null && !$alreadyLocked) {
        $userId = (int) $user['id'];
        $attempts = (int) $user['failed_attempts'] + 1;
        $previousTier = (int) $user['lockout_tier'];
        $tier = min(3, intdiv($attempts, 3));
        $lockSeconds = authentication_cooldown_seconds($attempts);
        $lockedUntil = $lockSeconds > 0 ? date('Y-m-d H:i:s', time() + $lockSeconds) : null;

        $conn->begin_transaction();
        $update = $conn->prepare(
            'UPDATE users
             SET failed_attempts = ?, lockout_tier = ?, locked_until = ?,
                 account_status = IF(account_status = "locked", "active", account_status)
             WHERE id = ?'
        );
        $update->bind_param('iisi', $attempts, $tier, $lockedUntil, $userId);
        $update->execute();
        $update->close();
        log_event('LOGIN_FAILED', $username, $userId);
        if ($tier > $previousTier) {
            log_event('LOCKOUT_TIER_' . $tier, $username, $userId);
        }
        $conn->commit();

        if ($lockSeconds > 0) {
            $newLockSeconds = $lockSeconds;
        }
        if ($tier > $previousTier) {
            $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));
            $when = $now->format('Y-m-d H:i:s T');
            $agentText = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'), 0, 250);
            $forgotUrl = rtrim((string) $appConfig['base_url'], '/') . '/php/forgot_password.php';
            $html = '<h2>LibraryHub security alert</h2><p>Your account reached lockout tier ' .
                $tier . ' after ' . $attempts . ' failed sign-in attempts.</p><p>Time: ' .
                h($when) . ' Philippine time<br>IP: ' . h($ip) . '<br>Device: ' .
                h($agentText) . '</p><p>If this was not you, reset your password now: <a href="' .
                h($forgotUrl) . '">Forgot Password</a>.</p>';
            $text = 'Your account reached lockout tier ' . $tier . ' after ' . $attempts .
                ' failed sign-in attempts. Time: ' . $when . ' Philippine time. IP: ' . $ip .
                '. Device: ' . $agentText . '. If this was not you, reset your password now: ' . $forgotUrl;
            try {
                send_mail($user['email'], $user['fullname'], 'Failed sign-in attempts on your account', $html, $text);
                log_event('ALERT_EMAIL_SENT', $username, $userId, 'lockout tier ' . $tier);
            } catch (Throwable $mailError) {
                error_log('LibraryHub lockout alert email failed: ' . $mailError->getMessage());
            }
        }
    } else {
        log_event('LOGIN_FAILED', $username, $user === null ? null : (int) $user['id']);
    }

    enforce_ip_failure_block($ip);

    return [
        'attempts' => $attempts,
        'tier' => $tier,
        'locked_seconds' => $newLockSeconds,
    ];
}

function require_csrf(): void
{
    $submitted = (string) ($_POST['csrf_token'] ?? '');
    $expected = (string) ($_SESSION['csrf_token'] ?? '');

    if ($expected === '' || !hash_equals($expected, $submitted)) {
        log_event('CSRF_REJECTED', null, isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null);
        http_response_code(400);
        exit('Request could not be verified.');
    }
}

function verify_captcha(string $submitted): bool
{
    $expected = (string) ($_SESSION['captcha_answer'] ?? '');
    unset($_SESSION['captcha_answer']);

    $valid = $expected !== '' && hash_equals(
        strtolower($expected),
        strtolower(trim($submitted))
    );
    if (!$valid) {
        log_event(
            'CAPTCHA_FAILED',
            isset($_POST['username']) ? (string) $_POST['username'] : null,
            isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null
        );
    }

    return $valid;
}

function require_login(): void
{
    if (!isset($_SESSION['user_id'])) {
        redirect('login.php');
    }
}

function require_admin(): void
{
    if (!isset($_SESSION['user_id'])) {
        redirect('login.php');
    }

    if (($_SESSION['role'] ?? '') !== 'admin') {
        log_event('ADMIN_ACCESS_DENIED', (string) ($_SESSION['username'] ?? ''), (int) $_SESSION['user_id']);
        http_response_code(403);
        exit('Access denied.');
    }
}

function encrypt_sensitive(string $plaintext): string
{
    global $appConfig;

    $key = hash('sha256', (string) $appConfig['encryption_key'], true);
    $iv = random_bytes(16);
    $ciphertext = openssl_encrypt(
        $plaintext,
        'aes-256-cbc',
        $key,
        OPENSSL_RAW_DATA,
        $iv
    );

    if ($ciphertext === false) {
        throw new RuntimeException('Sensitive data encryption failed.');
    }

    return base64_encode($iv . $ciphertext);
}

function decrypt_sensitive(string $storedValue): string
{
    global $appConfig;

    $payload = base64_decode($storedValue, true);
    if ($payload === false || strlen($payload) <= 16) {
        throw new RuntimeException('Encrypted data is invalid.');
    }

    $key = hash('sha256', (string) $appConfig['encryption_key'], true);
    $plaintext = openssl_decrypt(
        substr($payload, 16),
        'aes-256-cbc',
        $key,
        OPENSSL_RAW_DATA,
        substr($payload, 0, 16)
    );

    if ($plaintext === false) {
        throw new RuntimeException('Sensitive data decryption failed.');
    }

    return $plaintext;
}

function build_otp_email(string $purpose, string $recipientName, string $otp, string $expiry): array
{
    $copy = [
        'register' => [
            'label' => 'ACCOUNT VERIFICATION',
            'title' => 'Verify your LibraryHub account',
            'instruction' => 'Use this one-time code to verify your new LibraryHub account.',
        ],
        'login' => [
            'label' => 'SECURE SIGN-IN',
            'title' => 'Your LibraryHub sign-in code',
            'instruction' => 'Use this one-time code to finish signing in to your account.',
        ],
        'reset' => [
            'label' => 'PASSWORD RESET',
            'title' => 'Reset your LibraryHub password',
            'instruction' => 'Use this one-time code to continue with your password reset.',
        ],
    ];
    if (!isset($copy[$purpose])) {
        throw new InvalidArgumentException('Unsupported OTP email purpose.');
    }

    $plainName = trim($recipientName);
    if ($plainName === '') {
        $plainName = 'there';
    }
    $safeName = h($plainName);
    $safeTitle = h($copy[$purpose]['title']);
    $safeLabel = h($copy[$purpose]['label']);
    $safeInstruction = h($copy[$purpose]['instruction']);
    $safeOtp = h($otp);
    $safeExpiry = h($expiry);
    $preheader = h('Your LibraryHub one-time code is ' . $otp . '. It expires in 5 minutes.');

    $template = <<<'HTML'
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{TITLE}}</title>
</head>
<body style="margin:0;padding:0;background-color:#f4f1e9;font-family:Arial,Helvetica,sans-serif;color:#14212e;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;">{{PREHEADER}}</div>
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#f4f1e9;">
<tr><td align="center" style="padding:32px 14px;">
<table role="presentation" width="540" cellspacing="0" cellpadding="0" border="0" style="width:100%;max-width:540px;">
<tr><td style="padding:0 2px 11px;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
<tr>
<td width="42" height="42" align="center" valign="middle" style="width:42px;height:42px;border-radius:12px;background-color:#123a5c;color:#f0c37f;font-size:14px;font-weight:bold;letter-spacing:1px;">LH</td>
<td style="padding-left:12px;color:#123a5c;">
<strong style="font-family:Georgia,'Times New Roman',serif;font-size:19px;letter-spacing:-.4px;">LibraryHub</strong><br>
<span style="color:#687789;font-size:9px;font-weight:bold;letter-spacing:1.4px;">YOUR LIBRARY, THOUGHTFULLY CONNECTED</span>
</td>
<td align="right" valign="middle" style="color:#8a6a3c;font-size:9px;font-weight:bold;letter-spacing:1.2px;">SECURE<br>MESSAGE</td>
</tr>
</table>
</td></tr>
<tr><td style="overflow:hidden;border:1px solid #e7e1d5;border-radius:18px;background-color:#ffffff;box-shadow:0 18px 44px -30px rgba(18,58,92,.42);">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
<tr><td style="height:5px;background-color:#c98a3c;font-size:0;line-height:0;">&nbsp;</td></tr>
<tr><td style="padding:27px 30px 9px;">
<span style="display:inline-block;padding:6px 9px;border-radius:999px;background-color:#eaf1f7;color:#1d5a86;font-size:9px;font-weight:bold;letter-spacing:1.1px;">{{LABEL}}</span>
<h1 style="margin:14px 0 10px;color:#14212e;font-family:Georgia,'Times New Roman',serif;font-size:25px;font-weight:normal;line-height:1.2;letter-spacing:-.4px;">{{TITLE}}</h1>
<p style="margin:0 0 7px;color:#2b3d4f;font-size:14px;line-height:1.55;">Hello {{NAME}},</p>
<p style="margin:0;color:#5c6d7d;font-size:14px;line-height:1.6;">{{INSTRUCTION}}</p>
</td></tr>
<tr><td style="padding:12px 30px 8px;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border:1px solid #eadcc3;border-radius:13px;background-color:#fbf7ee;">
<tr><td align="center" style="padding:16px 14px 5px;color:#8a6a3c;font-size:9px;font-weight:bold;letter-spacing:1.8px;">YOUR SIX-DIGIT CODE</td></tr>
<tr><td align="center" style="padding:0 10px 13px;color:#123a5c;font-family:Arial,Helvetica,sans-serif;font-size:32px;font-weight:bold;letter-spacing:9px;line-height:1.3;">{{CODE}}</td></tr>
</table>
</td></tr>
<tr><td style="padding:11px 30px 2px;">
<p style="margin:0;color:#2b3d4f;font-size:13px;line-height:1.6;">This code expires in <strong>5 minutes</strong>, at <strong>{{EXPIRY}}</strong> Philippine time.</p>
</td></tr>
<tr><td style="padding:14px 30px 22px;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border-left:3px solid #c98a3c;">
<tr><td style="padding:1px 0 1px 13px;">
<p style="margin:0 0 4px;color:#2b3d4f;font-size:12px;font-weight:bold;line-height:1.5;">Keep this code private.</p>
<p style="margin:0;color:#687789;font-size:11px;line-height:1.6;">LibraryHub staff will never ask you to share it. If you did not request this code, you can ignore this email.</p>
</td></tr>
</table>
</td></tr>
<tr><td style="padding:14px 30px;border-top:1px solid #eee8dd;background-color:#fdfbf7;color:#687789;font-size:10px;line-height:1.55;">
Made for curious minds and the people who help them learn.<br>
<span style="color:#9a8b76;">LibraryHub · Library book and equipment borrowing</span>
</td></tr>
</table>
</td></tr>
<tr><td align="center" style="padding:12px 8px 0;color:#8a8b88;font-size:10px;line-height:1.55;">This is an automated security email. Please do not reply.</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
HTML;

    $html = strtr($template, [
        '{{PREHEADER}}' => $preheader,
        '{{LABEL}}' => $safeLabel,
        '{{TITLE}}' => $safeTitle,
        '{{NAME}}' => $safeName,
        '{{INSTRUCTION}}' => $safeInstruction,
        '{{CODE}}' => $safeOtp,
        '{{EXPIRY}}' => $safeExpiry,
    ]);
    $text = $copy[$purpose]['title'] . PHP_EOL . PHP_EOL
        . 'Hello ' . $plainName . ',' . PHP_EOL
        . $copy[$purpose]['instruction'] . PHP_EOL . PHP_EOL
        . 'Your six-digit code is: ' . $otp . PHP_EOL
        . 'This code expires in 5 minutes, at ' . $expiry . ' Philippine time.' . PHP_EOL . PHP_EOL
        . 'Keep this code private. LibraryHub staff will never ask you to share it. '
        . 'If you did not request this code, you can ignore this email.';

    return ['html' => $html, 'text' => $text];
}

function send_mail(string $to, string $name, string $subject, string $html, string $text): void
{
    global $appConfig;

    require_once __DIR__ . '/../vendor/autoload.php';
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    $smtpHost = (string) $appConfig['mail']['smtp_host'];
    $connectHost = $smtpHost;
    if (!filter_var($smtpHost, FILTER_VALIDATE_IP)) {
        $resolvedIp = gethostbyname($smtpHost);
        if ($resolvedIp !== $smtpHost && filter_var($resolvedIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $connectHost = $resolvedIp;
        }
    }

    $mail->isSMTP();
    $mail->Host = $connectHost;
    if ($connectHost !== $smtpHost) {
        $mail->SMTPOptions = [
            'ssl' => [
                'peer_name' => $smtpHost,
            ],
        ];
    }
    $mail->SMTPAuth = true;
    $mail->Username = $appConfig['mail']['smtp_username'];
    $mail->Password = $appConfig['mail']['smtp_password'];
    $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = (int) $appConfig['mail']['smtp_port'];
    $mail->Timeout = 15;
    $mail->Timelimit = 15;
    $mail->CharSet = 'UTF-8';
    $mail->setFrom($appConfig['mail']['smtp_username'], 'LibraryHub');
    $mail->addAddress($to, $name);
    $mail->isHTML(true);
    $mail->Subject = $subject;
    $mail->Body = $html;
    $mail->AltBody = $text;
    $mail->send();
}
