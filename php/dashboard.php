<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';
require_login();

$userId = (int) $_SESSION['user_id'];
$stmt = $conn->prepare(
    'SELECT fullname, username, email, role, course_program, library_branch,
            mobile_encrypted
     FROM users WHERE id = ? LIMIT 1'
);
$stmt->bind_param('i', $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$user) {
    $_SESSION = [];
    session_destroy();
    redirect('login.php');
}

$mobile = 'Not provided';
if ($user['mobile_encrypted'] !== null && $user['mobile_encrypted'] !== '') {
    try {
        $mobile = decrypt_sensitive((string) $user['mobile_encrypted']);
    } catch (Throwable $e) {
        error_log('LibraryHub encrypted profile field could not be opened for user ' . $userId . ': ' . $e->getMessage());
        $mobile = 'Temporarily unavailable';
    }
}
$requestStmt = $conn->prepare(
    "SELECT COUNT(*) AS total FROM borrowing_requests
     WHERE user_id = ? AND status IN ('pending', 'approved', 'borrowed', 'overdue')"
);
$requestStmt->bind_param('i', $userId);
$requestStmt->execute();
$openRequests = (int) $requestStmt->get_result()->fetch_assoc()['total'];
$requestStmt->close();

$isAdmin = $user['role'] === 'admin';
$todayLabel = date('l, F j, Y');

$memberSummary = [
    'borrowed' => 0,
    'overdue' => 0,
    'available_resources' => 0,
];
$recentRequests = [];
if (!$isAdmin) {
    $summaryStmt = $conn->prepare(
        "SELECT
            COUNT(*) AS open_requests,
            SUM(status = 'borrowed') AS borrowed,
            SUM(status = 'overdue') AS overdue
         FROM borrowing_requests
         WHERE user_id = ? AND status IN ('pending', 'approved', 'borrowed', 'overdue')"
    );
    $summaryStmt->bind_param('i', $userId);
    $summaryStmt->execute();
    $memberStatus = $summaryStmt->get_result()->fetch_assoc();
    $summaryStmt->close();
    $openRequests = (int) ($memberStatus['open_requests'] ?? $openRequests);
    $memberSummary['borrowed'] = (int) ($memberStatus['borrowed'] ?? 0);
    $memberSummary['overdue'] = (int) ($memberStatus['overdue'] ?? 0);

    $availabilityResult = $conn->query(
        "SELECT
            (SELECT COALESCE(SUM(available_copies), 0) FROM books WHERE is_active = 1) +
            (SELECT COALESCE(SUM(available_units), 0) FROM equipment WHERE is_active = 1) AS available_resources"
    );
    $memberSummary['available_resources'] = (int) $availabilityResult->fetch_assoc()['available_resources'];

    $recentStmt = $conn->prepare(
        "SELECT r.id, r.resource_type, r.status, r.requested_at, r.due_at,
                CASE WHEN r.resource_type = 'book' THEN b.title ELSE e.name END AS item_name
         FROM borrowing_requests r
         LEFT JOIN books b ON r.resource_type = 'book' AND r.resource_id = b.id
         LEFT JOIN equipment e ON r.resource_type = 'equipment' AND r.resource_id = e.id
         WHERE r.user_id = ?
         ORDER BY r.requested_at DESC
         LIMIT 4"
    );
    $recentStmt->bind_param('i', $userId);
    $recentStmt->execute();
    $recentRequests = $recentStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $recentStmt->close();
}

$activeLoans = [];
if (!$isAdmin) {
    $loanStmt = $conn->prepare(
        "SELECT r.id, r.resource_type, r.status, r.due_at,
                CASE WHEN r.resource_type = 'book' THEN b.title ELSE e.name END AS item_name
         FROM borrowing_requests r
         LEFT JOIN books b ON r.resource_type = 'book' AND r.resource_id = b.id
         LEFT JOIN equipment e ON r.resource_type = 'equipment' AND r.resource_id = e.id
         WHERE r.user_id = ? AND r.status IN ('borrowed', 'overdue')
         ORDER BY r.due_at ASC
         LIMIT 5"
    );
    $loanStmt->bind_param('i', $userId);
    $loanStmt->execute();
    $activeLoans = $loanStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $loanStmt->close();
}

$adminSummary = null;
$adminRecentRequests = [];
if ($isAdmin) {
    $summaryResult = $conn->query(
        "SELECT
            (SELECT COUNT(*) FROM borrowing_requests WHERE status = 'pending') AS pending_requests,
            (SELECT COUNT(*) FROM borrowing_requests
             WHERE status = 'overdue' OR (status = 'borrowed' AND due_at < NOW())) AS overdue_items,
            (SELECT COUNT(*) FROM borrowing_requests WHERE status = 'approved') AS approved_requests,
            (SELECT COUNT(*) FROM borrowing_requests WHERE status = 'borrowed') AS borrowed_items,
            (SELECT COUNT(*) FROM borrowing_requests
             WHERE status = 'returned' AND DATE(returned_at) = CURDATE()) AS returned_today,
            (SELECT COUNT(*) FROM users WHERE role = 'member' AND account_status = 'active') AS active_members,
            (SELECT COUNT(*) FROM books WHERE is_active = 1) AS active_books,
            (SELECT COUNT(*) FROM equipment WHERE is_active = 1) AS active_equipment"
    );
    $adminSummary = $summaryResult->fetch_assoc();

    $recentAdminResult = $conn->query(
        "SELECT r.id, r.resource_type, r.status, r.requested_at,
                u.fullname, u.username,
                CASE WHEN r.resource_type = 'book' THEN b.title ELSE e.name END AS item_name
         FROM borrowing_requests r
         JOIN users u ON u.id = r.user_id
         LEFT JOIN books b ON r.resource_type = 'book' AND r.resource_id = b.id
         LEFT JOIN equipment e ON r.resource_type = 'equipment' AND r.resource_id = e.id
         WHERE r.status = 'pending'
         ORDER BY r.requested_at ASC
         LIMIT 5"
    );
    $adminRecentRequests = $recentAdminResult->fetch_all(MYSQLI_ASSOC);
}
page_start('Dashboard');
?>
<div class="dashboard-layout <?= $isAdmin ? 'is-admin' : 'is-member' ?>">
    <section class="dashboard-hero" aria-labelledby="dashboard-title">
        <img class="dashboard-hero-bg" src="../image/hero-dashboard.svg" alt="">
        <div class="dashboard-hero-copy">
            <p class="eyebrow"><?= $isAdmin ? 'LIBRARY WORKSPACE' : 'YOUR MEMBER SPACE' ?></p>
            <h1 id="dashboard-title">Welcome back, <?= h($user['fullname']) ?>.</h1>
            <p><?= $isAdmin
                ? 'Your overview for keeping resources organized and requests moving.'
                : 'Find a good read, request the resources you need, and keep every loan in view.' ?></p>
            <div class="dashboard-hero-actions">
                <?php if ($isAdmin): ?>
                    <a class="dashboard-hero-primary" href="borrowings.php"><?= lh_icon('clipboard') ?>Review requests</a>
                    <a class="dashboard-hero-secondary" href="manage_catalog.php">Manage catalog <?= lh_icon('arrow-right') ?></a>
                <?php else: ?>
                    <a class="dashboard-hero-primary" href="catalog.php"><?= lh_icon('search') ?>Explore the catalog</a>
                    <a class="dashboard-hero-secondary" href="catalog.php#my-requests">View my requests <?= lh_icon('arrow-right') ?></a>
                <?php endif; ?>
            </div>
        </div>
        <div class="dashboard-hero-stamp" aria-hidden="true">
            <?= lh_icon('book-open') ?>
            <span>
                <strong><?= $isAdmin ? 'LIBRARY WORKSPACE' : 'YOUR LIBRARY' ?></strong>
                <small><?= h($todayLabel) ?></small>
            </span>
        </div>
    </section>

    <div class="dashboard-overview-heading">
        <div>
            <p class="eyebrow"><?= $isAdmin ? 'COLLECTION PULSE' : 'YOUR LIBRARY' ?></p>
            <h2><?= $isAdmin ? 'A clear view of today.' : 'Your library, at a glance.' ?></h2>
        </div>
        <span class="dashboard-overview-note"><?= lh_icon('book-open') ?> Books, equipment, and everything in between</span>
    </div>

    <div class="stat-grid dashboard-stats">
        <?php if ($isAdmin): ?>
            <div class="stat-card">
                <span class="stat-icon is-warm"><?= lh_icon('clipboard') ?></span>
                <div class="stat-body">
                    <span class="stat-label">Pending requests</span>
                    <strong class="stat-value"><?= (int) $adminSummary['pending_requests'] ?></strong>
                    <small class="stat-detail">Waiting for approval</small>
                </div>
            </div>
            <div class="stat-card">
                <span class="stat-icon is-red"><?= lh_icon('alert') ?></span>
                <div class="stat-body">
                    <span class="stat-label">Overdue items</span>
                    <strong class="stat-value"><?= (int) $adminSummary['overdue_items'] ?></strong>
                    <small class="stat-detail"><?= (int) $adminSummary['borrowed_items'] ?> currently borrowed</small>
                </div>
            </div>
            <div class="stat-card">
                <span class="stat-icon is-green"><?= lh_icon('book-open') ?></span>
                <div class="stat-body">
                    <span class="stat-label">Active resources</span>
                    <strong class="stat-value"><?= (int) $adminSummary['active_books'] + (int) $adminSummary['active_equipment'] ?></strong>
                    <small class="stat-detail"><?= (int) $adminSummary['active_books'] ?> books · <?= (int) $adminSummary['active_equipment'] ?> equipment</small>
                </div>
            </div>
            <div class="stat-card">
                <span class="stat-icon"><?= lh_icon('check') ?></span>
                <div class="stat-body">
                    <span class="stat-label">Returned today</span>
                    <strong class="stat-value"><?= (int) $adminSummary['returned_today'] ?></strong>
                    <small class="stat-detail"><?= (int) $adminSummary['active_members'] ?> active members</small>
                </div>
            </div>
        <?php else: ?>
            <div class="stat-card">
                <span class="stat-icon"><?= lh_icon('clipboard') ?></span>
                <div class="stat-body">
                    <span class="stat-label">Open borrowing requests</span>
                    <strong class="stat-value"><?= $openRequests ?></strong>
                    <small class="stat-detail">Pending to overdue</small>
                </div>
            </div>
            <div class="stat-card">
                <span class="stat-icon is-warm"><?= lh_icon('book-open') ?></span>
                <div class="stat-body">
                    <span class="stat-label">Currently borrowed</span>
                    <strong class="stat-value"><?= (int) $memberSummary['borrowed'] ?></strong>
                    <small class="stat-detail"><?= (int) $memberSummary['overdue'] ?> overdue</small>
                </div>
            </div>
            <div class="stat-card">
                <span class="stat-icon is-green"><?= lh_icon('pin') ?></span>
                <div class="stat-body">
                    <span class="stat-label">Preferred branch</span>
                    <strong class="stat-value is-text"><?= h((string) ($user['library_branch'] ?? 'Not set')) ?></strong>
                    <small class="stat-detail"><?= h((string) ($user['course_program'] ?? 'No course set')) ?></small>
                </div>
            </div>
            <div class="stat-card">
                <span class="stat-icon"><?= lh_icon('inbox') ?></span>
                <div class="stat-body">
                    <span class="stat-label">Available now</span>
                    <strong class="stat-value"><?= (int) $memberSummary['available_resources'] ?></strong>
                    <small class="stat-detail">Books and equipment</small>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <?php if (!$isAdmin && $activeLoans): ?>
        <?php
        $overdueLoanCount = 0;
        foreach ($activeLoans as $loan) {
            if (borrowing_due_state($loan)['class'] === 'is-overdue') {
                $overdueLoanCount++;
            }
        }
        ?>
        <section class="dashboard-panel dashboard-loans" aria-labelledby="loans-title">
            <div class="dashboard-panel-heading">
                <div>
                    <p class="eyebrow">DUE DATES</p>
                    <h2 id="loans-title">On loan right now</h2>
                </div>
                <span class="dashboard-status<?= $overdueLoanCount > 0 ? ' is-overdue' : '' ?>">
                    <?= lh_icon($overdueLoanCount > 0 ? 'alert' : 'calendar') ?>
                    <?= $overdueLoanCount > 0
                        ? $overdueLoanCount . ' overdue'
                        : count($activeLoans) . ' active' ?>
                </span>
            </div>
            <ul class="loan-list">
                <?php foreach ($activeLoans as $loan): ?>
                    <?php $loanState = borrowing_due_state($loan); ?>
                    <li class="loan-item<?= $loanState['class'] === 'is-overdue' ? ' is-overdue' : '' ?>">
                        <span class="loan-icon" aria-hidden="true"><?= lh_icon($loan['resource_type'] === 'book' ? 'book' : 'laptop') ?></span>
                        <span class="loan-copy">
                            <strong><?= h((string) ($loan['item_name'] ?? 'Removed item')) ?></strong>
                            <small>Due <?= h(format_datetime($loan['due_at'] ?? null)) ?></small>
                        </span>
                        <?= render_due_badge($loan) ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <section class="dashboard-panel dashboard-activity" aria-labelledby="dashboard-activity-title">
        <div class="dashboard-panel-heading">
            <div>
                <p class="eyebrow"><?= $isAdmin ? 'CIRCULATION QUEUE' : 'RECENT ACTIVITY' ?></p>
                <h2 id="dashboard-activity-title"><?= $isAdmin ? 'Requests awaiting review' : 'Your latest requests' ?></h2>
            </div>
            <a class="dashboard-text-link" href="<?= $isAdmin ? 'borrowings.php' : 'catalog.php#my-requests' ?>">
                <?= $isAdmin ? 'View all requests' : 'View request history' ?> <?= lh_icon('arrow-right') ?>
            </a>
        </div>

        <?php if ($isAdmin): ?>
            <?php if ($adminRecentRequests): ?>
                <div class="dashboard-request-list">
                    <?php foreach ($adminRecentRequests as $request): ?>
                        <a class="dashboard-request-row" href="borrowings.php">
                            <span class="dashboard-request-icon" aria-hidden="true"><?= lh_icon($request['resource_type'] === 'book' ? 'book' : 'laptop') ?></span>
                            <span class="dashboard-request-copy">
                                <strong><?= h((string) ($request['item_name'] ?? 'Removed item')) ?></strong>
                                <small><?= h((string) $request['fullname']) ?> · @<?= h((string) $request['username']) ?></small>
                            </span>
                            <span class="dashboard-request-meta">
                                <span class="status-pill status-pending">Pending</span>
                                <small><?= h(format_datetime((string) $request['requested_at'])) ?></small>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="dashboard-empty"><?= lh_icon('check') ?><span>No pending requests need attention.</span></div>
            <?php endif; ?>
        <?php else: ?>
            <?php if ($recentRequests): ?>
                <div class="dashboard-request-list">
                    <?php foreach ($recentRequests as $request): ?>
                        <a class="dashboard-request-row" href="catalog.php#my-requests">
                            <span class="dashboard-request-icon" aria-hidden="true"><?= lh_icon($request['resource_type'] === 'book' ? 'book' : 'laptop') ?></span>
                            <span class="dashboard-request-copy">
                                <strong><?= h((string) ($request['item_name'] ?? 'Removed item')) ?></strong>
                                <small><?= ucfirst(h((string) $request['resource_type'])) ?> · Requested <?= h(format_datetime((string) $request['requested_at'])) ?></small>
                            </span>
                            <span class="dashboard-request-meta">
                                <?= render_status_pill((string) $request['status']) ?>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="dashboard-empty"><?= lh_icon('clipboard') ?><span>You have not submitted a borrowing request yet.</span></div>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <div class="dashboard-content-grid">
        <section class="dashboard-panel" aria-labelledby="account-overview-title">
            <div class="dashboard-panel-heading">
                <div>
                    <p class="eyebrow"><?= $isAdmin ? 'LIBRARY ADMIN' : 'YOUR MEMBER CARD' ?></p>
                    <h2 id="account-overview-title">Your profile</h2>
                </div>
                <span class="dashboard-status"><?= lh_icon('check') ?>Active account</span>
            </div>
            <div class="dashboard-profile-summary">
                <span class="dashboard-profile-avatar" aria-hidden="true"><?= h(strtoupper(substr((string) $user['username'], 0, 1))) ?></span>
                <span>
                    <strong><?= h((string) $user['fullname']) ?></strong>
                    <small>@<?= h((string) $user['username']) ?></small>
                </span>
            </div>
            <dl class="profile-details">
                <div>
                    <dt><?= lh_icon('mail') ?>Email address</dt>
                    <dd><?= h((string) $user['email']) ?></dd>
                </div>
                <div>
                    <dt><?= lh_icon('pin') ?>Preferred branch</dt>
                    <dd><?= h((string) ($user['library_branch'] ?? 'Not set')) ?></dd>
                </div>
                <div>
                    <dt><?= lh_icon('book') ?>Course / Program</dt>
                    <dd><?= h((string) ($user['course_program'] ?? 'Not set')) ?></dd>
                </div>
                <div>
                    <dt><?= lh_icon('phone') ?>Mobile number</dt>
                    <dd><?= h($mobile) ?></dd>
                </div>
            </dl>
        </section>

        <section class="dashboard-panel dashboard-next-panel" aria-labelledby="dashboard-next-title">
            <div class="dashboard-panel-heading">
                <div>
                    <p class="eyebrow"><?= $isAdmin ? 'QUICK ACCESS' : 'MAKE IT YOURS' ?></p>
                    <h2 id="dashboard-next-title"><?= $isAdmin ? 'Keep things moving' : 'What would you like to do?' ?></h2>
                </div>
            </div>
            <?php if ($isAdmin): ?>
                <a class="dashboard-quick-link" href="borrowings.php">
                    <span class="dashboard-quick-icon is-warm"><?= lh_icon('clipboard') ?></span>
                    <span><strong>Review borrowing requests</strong><small>Approve requests and track returns</small></span>
                    <span class="dashboard-quick-arrow"><?= lh_icon('arrow-right') ?></span>
                </a>
                <a class="dashboard-quick-link" href="manage_catalog.php">
                    <span class="dashboard-quick-icon"><?= lh_icon('book-open') ?></span>
                    <span><strong>Update the catalog</strong><small>Add or update books and equipment</small></span>
                    <span class="dashboard-quick-arrow"><?= lh_icon('arrow-right') ?></span>
                </a>
                <a class="dashboard-quick-link" href="monitor.php">
                    <span class="dashboard-quick-icon is-green"><?= lh_icon('shield') ?></span>
                    <span><strong>Check system security</strong><small>Review recent authentication activity</small></span>
                    <span class="dashboard-quick-arrow"><?= lh_icon('arrow-right') ?></span>
                </a>
                <div class="dashboard-reading-note">
                    <img class="dashboard-note-art" src="../image/hero-manage-catalog.svg" alt="">
                    <span><?= lh_icon('book-open') ?></span>
                    <div class="dashboard-reading-copy">
                        <strong>Keep the collection growing</strong>
                        <p>Add new titles and equipment whenever the shelves need a refresh.</p>
                        <a href="manage_catalog.php">Open catalog tools <?= lh_icon('arrow-right') ?></a>
                    </div>
                </div>
            <?php else: ?>
                <a class="dashboard-quick-link" href="catalog.php">
                    <span class="dashboard-quick-icon is-warm"><?= lh_icon('search') ?></span>
                    <span><strong>Explore books and equipment</strong><small>Browse what's available at your library</small></span>
                    <span class="dashboard-quick-arrow"><?= lh_icon('arrow-right') ?></span>
                </a>
                <a class="dashboard-quick-link" href="catalog.php#my-requests">
                    <span class="dashboard-quick-icon"><?= lh_icon('clipboard') ?></span>
                    <span><strong>Track your requests</strong><small>See updates on your borrowing activity</small></span>
                    <span class="dashboard-quick-arrow"><?= lh_icon('arrow-right') ?></span>
                </a>
                <div class="dashboard-reading-note">
                    <img class="dashboard-note-art" src="../image/hero-catalog.svg" alt="">
                    <span><?= lh_icon('book-open') ?></span>
                    <div class="dashboard-reading-copy">
                        <strong>Your next chapter starts here</strong>
                        <p>Find books, equipment, and something new to explore.</p>
                        <a href="catalog.php">Browse the collection <?= lh_icon('arrow-right') ?></a>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    </div>

</div>
<?php page_end(); ?>
