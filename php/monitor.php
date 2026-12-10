<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';
require_admin();
log_event('ADMIN_VIEWED_DASHBOARD', (string) $_SESSION['username'], (int) $_SESSION['user_id']);

page_start('Security Monitoring');
?>
<section class="card">
    <div class="page-hero">
        <img class="page-hero-art" src="../image/hero-security.svg" alt="">
        <div class="page-hero-copy">
            <p class="eyebrow">LIBRARYHUB · SECURITY</p>
            <h1>Security Monitoring</h1>
            <p class="page-hero-lead">Review authentication activity and security signals. Data refreshes every 60 seconds.</p>
        </div>
    </div>
    <noscript><p class="monitor-message">Security monitoring needs JavaScript enabled to load live activity.</p></noscript>
    <div id="monitor-cards" class="stat-grid is-loading" aria-live="polite" aria-busy="true">
        <?php for ($i = 0; $i < 7; $i++): ?><div class="summary-card skeleton" aria-hidden="true"></div><?php endfor; ?>
    </div>

    <h2 class="section-title"><?= lh_icon('alert') ?> Failed log-ins per hour <span class="section-count">last 24 hours</span></h2>
    <div id="hourly-chart" class="hourly-chart" aria-label="Failed log-ins per hour"></div>

    <div class="monitor-columns">
        <section>
            <h2 class="section-title"><?= lh_icon('shield') ?> Top IP Addresses</h2>
            <div id="top-ips" class="table-wrap"></div>
        </section>
        <section>
            <h2 class="section-title"><?= lh_icon('alert') ?> Monitoring Flags</h2>
            <div id="security-flags" class="table-wrap"></div>
        </section>
    </div>

    <h2 class="section-title"><?= lh_icon('clipboard') ?> Recent Events</h2>
    <form id="event-filters" class="filter-panel">
        <div class="form-grid">
            <div class="form-group"><label for="filter-from">From</label><input id="filter-from" name="from" type="date"></div>
            <div class="form-group"><label for="filter-to">To</label><input id="filter-to" name="to" type="date"></div>
            <div class="form-group"><label for="filter-event">Event type</label><input id="filter-event" name="event_type" maxlength="40" placeholder="e.g., LOGIN_FAILED"></div>
            <div class="form-group"><label for="filter-username">Username</label><input id="filter-username" name="username" maxlength="100"></div>
            <div class="form-group"><label for="filter-ip">IP address</label><input id="filter-ip" name="ip" maxlength="45"></div>
            <div class="form-group"><label>&nbsp;</label><button type="submit">Apply filters</button></div>
        </div>
    </form>
    <div id="recent-events" class="table-wrap" aria-live="polite"></div>
</section>
<script src="../js/monitor.js?v=20261204" defer></script>
<?php page_end(); ?>
