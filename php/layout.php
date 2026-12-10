<?php

require_once __DIR__ . '/ui_helpers.php';

/**
 * Inline SVG icon set used across the interface.
 * Keeping icons inline avoids external requests and keeps the app self-contained.
 */
function lh_icon(string $name, string $class = ''): string
{
    $paths = [
        'book' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/>',
        'book-open' => '<path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/>',
        'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.4-3.4"/>',
        'clipboard' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v1"/><path d="M9 10h6M9 14h6M9 18h4"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
        'arrow-right' => '<path d="M5 12h14"/><path d="m13 6 6 6-6 6"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
        'phone' => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 2 .7 2.8a2 2 0 0 1-.5 2.1L8.1 9.8a16 16 0 0 0 6 6l1.2-1.2a2 2 0 0 1 2.1-.5c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.8 2.1Z"/>',
        'pin' => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
        'lock' => '<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
        'check' => '<path d="m4 12 5 5L20 6"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="m10.8 12.2 8.2-8.2"/><path d="m17 6 2 2"/><path d="m14 9 2 2"/>',
        'laptop' => '<rect x="4" y="5" width="16" height="11" rx="2"/><path d="M2 20h20"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'alert' => '<path d="M12 9v4"/><path d="M12 17h.01"/><path d="M10.3 3.9 2.4 17a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/>',
        'inbox' => '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.5 5.1 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.5-6.9A2 2 0 0 0 16.8 4H7.2a2 2 0 0 0-1.7 1.1Z"/>',
    ];
    $inner = $paths[$name] ?? $paths['book'];
    $classAttribute = $class !== '' ? ' class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '"' : '';

    return '<svg' . $classAttribute . ' viewBox="0 0 24 24" fill="none" stroke="currentColor" '
        . 'stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" '
        . 'focusable="false">' . $inner . '</svg>';
}

function page_start(string $title): void
{
    $loggedIn = isset($_SESSION['user_id']);
    $isAdmin = $loggedIn && (($_SESSION['role'] ?? '') === 'admin');
    $scriptName = basename((string) ($_SERVER['PHP_SELF'] ?? ''));
    $displayName = (string) ($_SESSION['fullname'] ?? $_SESSION['username'] ?? '');
    $initial = strtoupper(substr(trim($displayName) !== '' ? trim($displayName) : 'U', 0, 1));
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#123a5c">
    <title><?= h($title) ?> | LibraryHub</title>
    <link rel="icon" type="image/svg+xml" href="../image/favicon.svg">
    <link rel="stylesheet" href="../css/app.css?v=20261209c">
    <script>document.documentElement.classList.add('has-js');</script>
</head>
<body data-idle-remaining="<?= $loggedIn ? (int) ($_SESSION['idle_remaining'] ?? IDLE_SESSION_TIMEOUT_SECONDS) : 0 ?>"
      data-absolute-remaining="<?= $loggedIn ? max(0, (int) ($_SESSION['absolute_expires_at'] ?? time()) - time()) : 0 ?>"
      data-absolute-warning="<?= ABSOLUTE_SESSION_WARNING_SECONDS ?>"
      data-idle-login-url="login.php">
<a class="skip-link" href="#main-content">Skip to content</a>
<header class="site-header" data-site-header>
    <a class="brand" href="../index.php">
        <span class="brand-mark" aria-hidden="true"><?= lh_icon('book') ?></span>LibraryHub
    </a>
    <button class="nav-toggle" type="button" data-nav-toggle aria-expanded="false" aria-controls="site-nav">
        <span></span><span></span><span></span>
        <span class="sr-only">Toggle navigation</span>
    </button>
    <nav class="site-nav" id="site-nav" aria-label="Main navigation">
        <?php if ($loggedIn): ?>
            <div class="nav-links">
                <a href="dashboard.php" <?= $scriptName === 'dashboard.php' ? 'aria-current="page"' : '' ?>><?= lh_icon('dashboard') ?>Dashboard</a>
                <a href="catalog.php" <?= $scriptName === 'catalog.php' ? 'aria-current="page"' : '' ?>><?= lh_icon('search') ?>Catalog</a>
                <?php if (!$isAdmin): ?>
                    <a href="catalog.php#my-requests"><?= lh_icon('clipboard') ?>My requests</a>
                <?php endif; ?>
                <?php if ($isAdmin): ?>
                    <a href="borrowings.php" <?= $scriptName === 'borrowings.php' ? 'aria-current="page"' : '' ?>><?= lh_icon('clipboard') ?>Requests</a>
                    <a href="manage_catalog.php" <?= $scriptName === 'manage_catalog.php' ? 'aria-current="page"' : '' ?>><?= lh_icon('book-open') ?>Manage Catalog</a>
                    <a href="monitor.php" <?= $scriptName === 'monitor.php' ? 'aria-current="page"' : '' ?>><?= lh_icon('shield') ?>Security</a>
                <?php endif; ?>
            </div>
            <div class="nav-account">
                <span class="nav-avatar" aria-hidden="true"><?= h($initial) ?></span>
                <span class="nav-user">
                    <span class="nav-user-name"><?= h($displayName) ?></span>
                    <span class="nav-user-role"><?= $isAdmin ? 'Administrator' : 'Library member' ?></span>
                </span>
                <form class="nav-form" action="logout.php" method="post">
                    <?= csrf_field() ?>
                    <button class="nav-link nav-logout" type="submit"><?= lh_icon('logout') ?><span>Log out</span></button>
                </form>
            </div>
        <?php elseif ($scriptName === 'login.php'): ?>
            <div class="nav-actions">
                <a href="../index.php">Home</a>
                <a href="register.php">Register</a>
            </div>
        <?php elseif ($scriptName === 'register.php'): ?>
            <div class="nav-actions">
                <a href="../index.php">Home</a>
                <a class="nav-cta" href="login.php">Log in</a>
            </div>
        <?php else: ?>
            <div class="nav-actions">
                <a href="../index.php">Home</a>
                <a href="register.php">Register</a>
                <a class="nav-cta" href="login.php">Log in</a>
            </div>
        <?php endif; ?>
    </nav>
</header>
<main class="page-content" id="main-content">
    <?php if ($loggedIn): ?>
        <aside id="idle-warning" class="message error idle-warning" role="alert" hidden>
            <p>Your session will expire in one minute because of inactivity.</p>
            <button id="stay-active" type="button">Continue session</button>
        </aside>
        <aside id="absolute-session-warning" class="message error idle-warning" role="alert" aria-live="assertive" hidden>
            <p>Your session will expire in <strong id="absolute-session-countdown"><?= min(ABSOLUTE_SESSION_WARNING_SECONDS, max(0, (int) ($_SESSION['absolute_expires_at'] ?? time()) - time())) ?></strong> seconds, even if you remain active. You will be logged out when the countdown ends.</p>
        </aside>
    <?php endif; ?>
    <?php
}

function page_end(): void
{
    ?>
</main>
<footer class="site-footer">
    <div class="footer-inner">
        <span class="footer-brand"><span class="brand-mark" aria-hidden="true"><?= lh_icon('book') ?></span>LibraryHub</span>
        <p class="footer-note">Library book and equipment borrowing, thoughtfully organized.</p>
        <nav class="footer-links" aria-label="Footer">
            <a href="../index.php#about">About</a>
            <a href="privacy_notice.php">Privacy Notice</a>
        </nav>
        <p class="footer-copy">&copy; <?= date('Y') ?> LibraryHub. All rights reserved.</p>
    </div>
</footer>
<?php if (isset($_SESSION['user_id'])): ?>
<form id="idle-keepalive" action="keepalive.php" method="post" hidden><?= csrf_field() ?></form>
<?php endif; ?>
<script src="../js/auth.js?v=20261209b" defer></script>
</body>
</html>
    <?php
}
