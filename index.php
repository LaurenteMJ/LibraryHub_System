<?php
require_once __DIR__ . '/php/bootstrap.php';

$loggedIn = isset($_SESSION['user_id']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#123a5c">
    <meta name="description" content="LibraryHub is a modern library book and equipment borrowing system for members and librarians.">
    <title>LibraryHub | Your library, made simple</title>
    <link rel="icon" type="image/svg+xml" href="image/favicon.svg">
    <link rel="stylesheet" href="css/style.css?v=20261203">
    <script>document.documentElement.classList.add('has-js');</script>
</head>
<body data-idle-remaining="<?= $loggedIn ? (int) ($_SESSION['idle_remaining'] ?? IDLE_SESSION_TIMEOUT_SECONDS) : 0 ?>"
      data-idle-login-url="php/login.php">
<a class="skip-link" href="#main-content">Skip to content</a>

<header class="site-header" data-site-header>
    <a class="brand" href="index.php">
        <span class="brand-mark" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/></svg>
        </span>LibraryHub
    </a>
    <button class="nav-toggle" type="button" data-nav-toggle aria-expanded="false" aria-controls="site-nav">
        <span></span><span></span><span></span>
        <span class="sr-only">Toggle navigation</span>
    </button>
    <nav class="site-nav" id="site-nav" aria-label="Main navigation">
        <a class="nav-link" href="#about">About</a>
        <a class="nav-link" href="#features">Features</a>
        <?php if ($loggedIn): ?>
            <a class="nav-link" href="php/dashboard.php">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg>
                Dashboard
            </a>
            <div class="nav-actions">
                <form action="php/logout.php" method="post">
                    <?= csrf_field() ?>
                    <button class="btn btn-logout" type="submit">Log out</button>
                </form>
            </div>
        <?php else: ?>
            <div class="nav-actions">
                <a class="btn btn-ghost" href="php/login.php">Log in</a>
                <a class="btn btn-primary" href="php/register.php">Register</a>
            </div>
        <?php endif; ?>
    </nav>
</header>

<main id="main-content">
    <section class="hero">
        <div class="hero-content">
            <p class="kicker">Welcome to LibraryHub</p>
            <h1>Your library,<br><em>made simple.</em></h1>
            <p class="lead">
                A calm, organized home for books and equipment borrowing.
                Discover resources, request what you need, and keep every
                loan in view — all in one place.
            </p>
            <div class="hero-actions">
                <?php if ($loggedIn): ?>
                    <a class="btn btn-primary" href="php/dashboard.php">
                        Open dashboard
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
                    </a>
                    <a class="btn btn-secondary" href="php/catalog.php">Browse the catalog</a>
                <?php else: ?>
                    <a class="btn btn-primary" href="php/register.php">
                        Get started
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
                    </a>
                    <a class="btn btn-secondary" href="#about">Learn more</a>
                <?php endif; ?>
            </div>
            <ul class="hero-points">
                <li>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m4 12 5 5L20 6"/></svg>
                    Secure, verified accounts
                </li>
                <li>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m4 12 5 5L20 6"/></svg>
                    Books and equipment together
                </li>
                <li>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m4 12 5 5L20 6"/></svg>
                    Track every request
                </li>
            </ul>
        </div>

        <div class="hero-visual" aria-hidden="true">
            <div class="visual-card">
                <img class="visual-art" src="image/hero-catalog.svg" alt="">
                <div class="visual-head"><span class="visual-dot"></span>LibraryHub catalog</div>
                <div class="visual-search">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.4-3.4"/></svg>
                    Search the collection…
                </div>
                <div class="visual-list">
                    <div class="visual-book">
                        <span class="visual-spine s1"></span>
                        <div><strong>Introduction to Computing</strong><small>Computer Science</small></div>
                        <span class="visual-badge">Available</span>
                    </div>
                    <div class="visual-book">
                        <span class="visual-spine s2"></span>
                        <div><strong>Research Methods</strong><small>Academic Writing</small></div>
                        <span class="visual-badge">Available</span>
                    </div>
                    <div class="visual-book">
                        <span class="visual-spine s3"></span>
                        <div><strong>Portable Projector</strong><small>Equipment · Asset AV-014</small></div>
                        <span class="visual-badge">Available</span>
                    </div>
                </div>
                <div class="visual-foot">
                    <span>3 of 128 resources</span>
                    <span class="visual-pill">Requests in review</span>
                </div>
            </div>
            <div class="floating-note">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg>
                Secure member access
            </div>
        </div>
    </section>

    <section class="marquee" aria-label="LibraryHub highlights">
        <div class="marquee-inner">
            <div class="marquee-item">
                <span class="marquee-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
                </span>
                <span><strong>Curated collection</strong><span>Books and media, ready to browse.</span></span>
            </div>
            <div class="marquee-item">
                <span class="marquee-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="5" width="16" height="11" rx="2"/><path d="M2 20h20"/></svg>
                </span>
                <span><strong>Equipment loans</strong><span>Borrow the tools you need to learn.</span></span>
            </div>
            <div class="marquee-item">
                <span class="marquee-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg>
                </span>
                <span><strong>Privacy first</strong><span>Hashed codes, encrypted contact data.</span></span>
            </div>
        </div>
    </section>

    <section class="about" id="about">
        <div class="about-inner">
            <div class="about-copy">
                <p class="kicker">About LibraryHub</p>
                <h2>A calmer way to use the library.</h2>
                <p>
                    LibraryHub is a web-based library book and equipment borrowing
                    system built to make library transactions easier, faster, and
                    more organized. From your first request to the final return,
                    everything stays clear and accounted for.
                </p>
            </div>
            <ul class="about-list">
                <li>
                    <span class="tick">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m4 12 5 5L20 6"/></svg>
                    </span>
                    <div><strong>Simple membership</strong><p>Register once, verify your email, and start borrowing in minutes.</p></div>
                </li>
                <li>
                    <span class="tick">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m4 12 5 5L20 6"/></svg>
                    </span>
                    <div><strong>One shared catalog</strong><p>Books and equipment live side by side, with live availability.</p></div>
                </li>
                <li>
                    <span class="tick">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m4 12 5 5L20 6"/></svg>
                    </span>
                    <div><strong>Clear status, always</strong><p>Follow every request from review to approval to return.</p></div>
                </li>
            </ul>
        </div>
    </section>

    <section class="features" id="features">
        <div class="section-head">
            <p class="kicker">What's inside</p>
            <h2>Designed for readers and librarians.</h2>
        </div>
        <div class="feature-grid">
            <article class="feature-card">
                <span class="feature-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/></svg>
                </span>
                <h3>Book management</h3>
                <p>Organize titles by author, category, and ISBN, and see exactly how many copies are on the shelf.</p>
            </article>
            <article class="feature-card">
                <span class="feature-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="5" width="16" height="11" rx="2"/><path d="M2 20h20"/></svg>
                </span>
                <h3>Equipment borrowing</h3>
                <p>Manage requests for projectors, laptops, and other library equipment with the same simple flow.</p>
            </article>
            <article class="feature-card">
                <span class="feature-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg>
                </span>
                <h3>Secure accounts</h3>
                <p>Email verification, one-time codes, CAPTCHA, and privacy-minded storage protect every member.</p>
            </article>
        </div>
    </section>

    <section class="cta">
        <div class="cta-inner">
            <div class="cta-copy">
                <p class="kicker">Start today</p>
                <h2><?= $loggedIn ? 'Ready to pick up where you left off?' : 'Ready to borrow your next book?' ?></h2>
                <p><?= $loggedIn
                    ? 'Your dashboard has your requests, account details, and the full catalog waiting.'
                    : 'Create your LibraryHub account and discover everything the library has to offer.' ?></p>
            </div>
            <div class="cta-actions">
                <?php if ($loggedIn): ?>
                    <a class="btn btn-light" href="php/dashboard.php">Go to dashboard</a>
                    <a class="btn btn-outline-light" href="php/catalog.php">Browse catalog</a>
                <?php else: ?>
                    <a class="btn btn-light" href="php/register.php">Create an account</a>
                    <a class="btn btn-outline-light" href="php/login.php">Log in</a>
                <?php endif; ?>
            </div>
        </div>
    </section>
</main>

<footer class="site-footer">
    <div class="footer-inner">
        <span class="footer-brand">
            <span class="brand-mark" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/></svg>
            </span>
            LibraryHub
        </span>
        <p class="footer-note">Library book and equipment borrowing, thoughtfully organized.</p>
        <p>&copy; <?= date('Y') ?> LibraryHub. All rights reserved.</p>
    </div>
</footer>

<script src="js/auth.js?v=20261209b" defer></script>
</body>
</html>
