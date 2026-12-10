<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/borrowing_service.php';
require_admin();

$flash = flash_take('borrowings');
$message = (string) ($flash['message'] ?? '');
$messageType = (string) ($flash['type'] ?? 'success');
$error = '';

$allowedStatuses = ['pending', 'approved', 'borrowed', 'overdue', 'returned', 'rejected'];
$statusFilter = strtolower(trim((string) ($_GET['status'] ?? '')));
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}
$searchFilter = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($searchFilter) > 100) {
    $searchFilter = mb_substr($searchFilter, 0, 100);
}
$filterParams = [];
if ($statusFilter !== '') {
    $filterParams['status'] = $statusFilter;
}
if ($searchFilter !== '') {
    $filterParams['q'] = $searchFilter;
}
$filterQuery = $filterParams === [] ? '' : '?' . http_build_query($filterParams);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $requestId = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT);
    $action = (string) ($_POST['action'] ?? '');
    if (!$requestId || !in_array($action, ['approve', 'reject', 'checkout', 'return'], true)) {
        $error = 'Choose a valid borrowing request action.';
    } else {
        $transactionOpen = false;
        try {
            $conn->begin_transaction();
            $transactionOpen = true;
            apply_borrowing_action($conn, (int) $requestId, $action);

            log_event('BORROWING_' . strtoupper($action), (string) $_SESSION['username'], (int) $_SESSION['user_id'], 'request=' . $requestId);
            $conn->commit();
            $transactionOpen = false;
            flash_set('borrowings', 'success', 'Borrowing request updated.');
            redirect('borrowings.php' . $filterQuery);
        } catch (DomainException $e) {
            if ($transactionOpen) $conn->rollback();
            $error = $e->getMessage();
        } catch (Throwable $e) {
            if ($transactionOpen) $conn->rollback();
            error_log('LibraryHub borrowing update failed: ' . $e->getMessage());
            $error = 'Borrowing request could not be updated.';
        }
    }
}

$statusCounts = borrowing_status_counts($conn);
$totalRequests = array_sum($statusCounts);

if (($_GET['export'] ?? '') === 'csv') {
    $exportRows = fetch_borrowing_requests($conn, $statusFilter, $searchFilter, 10000);
    $filename = 'libraryhub-requests-' . date('Ymd-His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, private');

    $output = fopen('php://output', 'wb');
    if ($output === false) {
        http_response_code(500);
        exit('Export could not be prepared.');
    }
    fwrite($output, "\xEF\xBB\xBF");
    fputcsv($output, ['Request ID', 'Member', 'Username', 'Type', 'Item', 'Status', 'Requested', 'Due', 'Returned', 'Admin note']);
    $csvSafe = static function (string $value): string {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)) {
            return "'" . $value;
        }

        return $value;
    };
    foreach ($exportRows as $row) {
        fputcsv($output, [
            (string) $row['id'],
            $csvSafe((string) $row['fullname']),
            $csvSafe((string) $row['username']),
            resource_type_label((string) $row['resource_type']),
            $csvSafe((string) ($row['item_name'] ?? 'Removed item')),
            borrowing_status_label((string) $row['status']),
            format_datetime((string) $row['requested_at']),
            format_datetime($row['due_at'] ?? null),
            format_datetime($row['returned_at'] ?? null),
            $csvSafe((string) ($row['admin_note'] ?? '')),
        ]);
    }
    fclose($output);
    log_event('BORROWINGS_EXPORTED', (string) $_SESSION['username'], (int) $_SESSION['user_id'], count($exportRows) . ' rows');
    exit;
}

$requests = fetch_borrowing_requests($conn, $statusFilter, $searchFilter);

page_start('Borrowing Requests');
?>
<section class="card">
    <div class="page-hero">
        <img class="page-hero-art" src="../image/hero-borrowings.svg" alt="">
        <div class="page-hero-copy">
            <p class="eyebrow">LIBRARYHUB · CIRCULATION</p>
            <h1>Borrowing Requests</h1>
            <p class="page-hero-lead">Review member requests and record checkouts and returns.</p>
        </div>
    </div>
    <?php if ($message !== ''): ?>
        <p class="message <?= $messageType === 'error' ? 'error' : 'success' ?>" role="<?= $messageType === 'error' ? 'alert' : 'status' ?>"><?= h($message) ?></p>
    <?php endif; ?>
    <?php if ($error !== ''): ?><p class="message error" role="alert"><?= h($error) ?></p><?php endif; ?>

    <div class="borrowing-note" role="note">
        <span class="borrowing-note-icon" aria-hidden="true"><?= lh_icon('calendar') ?></span>
        <p><strong>Overdue processing uses a scheduled task.</strong> Once configured, it updates past-due loans; opening this page does not change loan records.</p>
    </div>

    <form class="filter-panel" method="get" action="borrowings.php">
        <div class="form-grid">
            <div class="form-group">
                <label for="filter-status">Status</label>
                <select id="filter-status" name="status">
                    <option value="">All statuses</option>
                    <?php foreach ($allowedStatuses as $statusOption): ?>
                        <option value="<?= h($statusOption) ?>" <?= $statusFilter === $statusOption ? 'selected' : '' ?>><?= h(borrowing_status_label($statusOption)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="filter-q">Member or item</label>
                <input id="filter-q" name="q" value="<?= h($searchFilter) ?>" maxlength="100" placeholder="Name, username, title, or equipment">
            </div>
            <div class="form-group filter-actions">
                <label class="sr-only" for="filter-submit">Apply filters</label>
                <div class="button-row">
                    <button id="filter-submit" type="submit"><?= lh_icon('search') ?>Filter</button>
                    <?php if ($statusFilter !== '' || $searchFilter !== ''): ?>
                        <a class="button button-secondary" href="borrowings.php">Reset</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </form>

    <div class="mini-stats">
        <div class="mini-stat is-warm"><span>Pending</span><strong><?= $statusCounts['pending'] ?></strong></div>
        <div class="mini-stat is-blue"><span>Approved</span><strong><?= $statusCounts['approved'] ?></strong></div>
        <div class="mini-stat"><span>Borrowed</span><strong><?= $statusCounts['borrowed'] ?></strong></div>
        <div class="mini-stat is-red"><span>Overdue</span><strong><?= $statusCounts['overdue'] ?></strong></div>
    </div>

    <div class="table-toolbar">
        <p class="help">Showing <strong><?= count($requests) ?></strong> of <strong><?= $totalRequests ?></strong> request<?= $totalRequests === 1 ? '' : 's' ?><?= $statusFilter !== '' || $searchFilter !== '' ? ' (filtered)' : '' ?>.</p>
        <a class="button button-secondary" href="borrowings.php?<?= h(http_build_query(array_merge($filterParams, ['export' => 'csv']))) ?>"><?= lh_icon('clipboard') ?>Export CSV</a>
    </div>

    <div class="table-wrap">
        <table>
            <thead><tr><th>Member</th><th>Item</th><th>Status</th><th>Requested</th><th>Due</th><th>Action</th></tr></thead>
            <tbody>
            <?php foreach ($requests as $request): ?>
                <?php
                $initial = strtoupper(substr(trim((string) $request['fullname']) !== '' ? trim((string) $request['fullname']) : 'U', 0, 1));
                $actionClasses = ['approve' => '', 'reject' => 'button-danger', 'checkout' => '', 'return' => 'button-secondary'];
                $isOverdueRow = $request['status'] === 'overdue';
                ?>
                <tr<?= $isOverdueRow ? ' class="is-overdue-row"' : '' ?>>
                    <td data-label="Member">
                        <span class="person">
                            <span class="person-avatar" aria-hidden="true"><?= h($initial) ?></span>
                            <span>
                                <span class="person-name"><?= h($request['fullname']) ?></span>
                                <span class="person-handle">@<?= h($request['username']) ?></span>
                            </span>
                        </span>
                    </td>
                    <td data-label="Item"><?= h((string) ($request['item_name'] ?? 'Removed item')) ?></td>
                    <td data-label="Status"><?= render_status_pill((string) $request['status']) ?></td>
                    <td data-label="Requested"><?= h(format_datetime((string) $request['requested_at'])) ?></td>
                    <td data-label="Due">
                        <span class="due-cell">
                            <span><?= h(format_datetime($request['due_at'] ?? null)) ?></span>
                            <?= render_due_badge($request) ?>
                        </span>
                    </td>
                    <td data-label="Action">
                        <span class="action-group">
                        <?php foreach ([
                            'pending' => ['approve', 'reject'],
                            'approved' => ['checkout'],
                            'borrowed' => ['return'],
                            'overdue' => ['return'],
                        ][$request['status']] ?? [] as $action): ?>
                            <form method="post" action="borrowings.php<?= h($filterQuery) ?>"<?= $action === 'reject' ? ' data-confirm="Reject this borrowing request? This cannot be undone."' : '' ?>>
                                <?= csrf_field() ?>
                                <input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
                                <input type="hidden" name="action" value="<?= h($action) ?>">
                                <button class="<?= h($actionClasses[$action] ?? '') ?>" type="submit"><?= h(ucfirst($action)) ?></button>
                            </form>
                        <?php endforeach; ?>
                        </span>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$requests): ?>
                <tr><td class="table-empty" colspan="6"><?= $statusFilter !== '' || $searchFilter !== '' ? 'No requests match these filters. <a href="borrowings.php">Reset filters</a>.' : 'No borrowing requests yet. Member requests will appear here for review.' ?></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php page_end(); ?>
