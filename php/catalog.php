<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';
require_login();

$flash = flash_take('catalog');
$message = (string) ($flash['message'] ?? '');
$messageType = (string) ($flash['type'] ?? 'success');
$error = '';
$search = trim((string) ($_GET['search'] ?? ($_POST['return_search'] ?? '')));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $type = (string) ($_POST['resource_type'] ?? '');
    $resourceId = filter_var($_POST['resource_id'] ?? null, FILTER_VALIDATE_INT);
    $returnSearch = trim((string) ($_POST['return_search'] ?? ''));
    if (!in_array($type, ['book', 'equipment'], true) || !$resourceId) {
        $error = 'Choose a valid catalog item.';
    } elseif (($_SESSION['role'] ?? '') === 'admin') {
        $error = 'Administrator accounts cannot submit borrowing requests.';
    } else {
        $table = $type === 'book' ? 'books' : 'equipment';
        $stmt = $conn->prepare(
            "SELECT id, available_" . ($type === 'book' ? 'copies' : 'units') .
            " AS available FROM " . $table . " WHERE id = ? AND is_active = 1"
        );
        $stmt->bind_param('i', $resourceId);
        $stmt->execute();
        $resource = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$resource || (int) $resource['available'] < 1) {
            $error = 'This catalog item is not available.';
        } else {
            $userId = (int) $_SESSION['user_id'];
            $check = $conn->prepare(
                "SELECT id FROM borrowing_requests
                 WHERE user_id = ? AND resource_type = ? AND resource_id = ?
                   AND status IN ('pending', 'approved', 'borrowed', 'overdue')
                 LIMIT 1"
            );
            $check->bind_param('isi', $userId, $type, $resourceId);
            $check->execute();
            $hasOpenRequest = $check->get_result()->fetch_assoc();
            $check->close();
            if ($hasOpenRequest) {
                $error = 'You already have an open request for this item.';
            } else {
                $insert = $conn->prepare(
                    "INSERT INTO borrowing_requests (user_id, resource_type, resource_id)
                     VALUES (?, ?, ?)"
                );
                $insert->bind_param('isi', $userId, $type, $resourceId);
                $insert->execute();
                $insert->close();
                log_event('BORROW_REQUESTED', (string) $_SESSION['username'], $userId, $type . ':' . $resourceId);
                flash_set('catalog', 'success', 'Your borrowing request was submitted for administrator approval.');
                $redirect = 'catalog.php';
                if ($returnSearch !== '') {
                    $redirect .= '?search=' . rawurlencode($returnSearch);
                }
                redirect($redirect . '#my-requests');
            }
        }
    }
}

$term = '%' . $search . '%';
$bookStmt = $conn->prepare(
    'SELECT id, isbn, title, author, category, available_copies
     FROM books WHERE is_active = 1
       AND (title LIKE ? OR author LIKE ? OR category LIKE ? OR isbn LIKE ?)
     ORDER BY title LIMIT 100'
);
$bookStmt->bind_param('ssss', $term, $term, $term, $term);
$bookStmt->execute();
$books = $bookStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$bookStmt->close();

$equipmentStmt = $conn->prepare(
    'SELECT id, asset_tag, name, description, available_units
     FROM equipment WHERE is_active = 1
       AND (name LIKE ? OR description LIKE ? OR asset_tag LIKE ?)
     ORDER BY name LIMIT 100'
);
$equipmentStmt->bind_param('sss', $term, $term, $term);
$equipmentStmt->execute();
$equipment = $equipmentStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$equipmentStmt->close();

$userId = (int) $_SESSION['user_id'];
$requests = $conn->prepare(
    'SELECT r.id, r.resource_type, r.resource_id, r.status, r.requested_at,
            r.due_at, r.returned_at, r.admin_note,
            CASE WHEN r.resource_type = "book" THEN b.title ELSE e.name END AS item_name
     FROM borrowing_requests r
     LEFT JOIN books b ON r.resource_type = "book" AND r.resource_id = b.id
     LEFT JOIN equipment e ON r.resource_type = "equipment" AND r.resource_id = e.id
     WHERE r.user_id = ? ORDER BY r.requested_at DESC LIMIT 50'
);
$requests->bind_param('i', $userId);
$requests->execute();
$myRequests = $requests->get_result()->fetch_all(MYSQLI_ASSOC);
$requests->close();

$requestCounts = [
    'pending' => 0,
    'approved' => 0,
    'borrowed' => 0,
    'overdue' => 0,
    'returned' => 0,
    'rejected' => 0,
];
foreach ($myRequests as $requestRow) {
    $requestStatus = (string) ($requestRow['status'] ?? '');
    if (isset($requestCounts[$requestStatus])) {
        $requestCounts[$requestStatus]++;
    }
}
$openRequestCount = $requestCounts['pending'] + $requestCounts['approved']
    + $requestCounts['borrowed'] + $requestCounts['overdue'];
$totalResults = count($books) + count($equipment);

page_start('Library Catalog');
?>
<section class="card">
    <div class="page-hero">
        <img class="page-hero-art" src="../image/hero-catalog.svg" alt="">
        <div class="page-hero-copy">
            <p class="eyebrow">LIBRARYHUB · DISCOVER</p>
            <h1>Library Catalog</h1>
            <p class="page-hero-lead">Find books and equipment, check availability, and follow your borrowing requests.</p>
        </div>
    </div>
    <?php if ($message !== ''): ?>
        <p class="message <?= $messageType === 'error' ? 'error' : 'success' ?>" role="<?= $messageType === 'error' ? 'alert' : 'status' ?>"><?= h($message) ?></p>
    <?php endif; ?>
    <?php if ($error !== ''): ?><p class="message error" role="alert"><?= h($error) ?></p><?php endif; ?>
    <form method="get" action="catalog.php" class="catalog-search">
        <label for="search">Search the collection</label>
        <div class="search-control">
            <span class="search-icon" aria-hidden="true"><?= lh_icon('search') ?></span>
            <input id="search" name="search" value="<?= h($search) ?>" maxlength="100" placeholder="Title, author, ISBN, category, or equipment">
            <button type="submit">Search</button>
        </div>
        <p class="help">
            Try a title, an author's name, a category, or an equipment asset tag.
            <?php if ($search !== ''): ?>
                Showing <strong><?= $totalResults ?></strong> match<?= $totalResults === 1 ? '' : 'es' ?> for “<?= h($search) ?>”.
                <a href="catalog.php">Clear search</a>.
            <?php endif; ?>
        </p>
    </form>

    <h2 class="section-title"><?= lh_icon('book') ?> Books <span class="section-count"><?= count($books) ?> shown</span></h2>
    <?php if ($books): ?>
        <div class="resource-grid">
            <?php foreach ($books as $book): ?>
                <article class="resource-card">
                    <div class="book-cover cover-<?= (int) $book['id'] % 4 ?>" aria-hidden="true">
                        <span class="book-cover-mark"><?= lh_icon('book-open') ?></span>
                        <span class="book-cover-label">LibraryHub collection</span>
                        <span class="book-cover-lines"></span>
                    </div>
                    <div class="resource-top">
                        <span class="resource-icon" aria-hidden="true"><?= lh_icon('book') ?></span>
                        <div>
                            <h3><?= h($book['title']) ?></h3>
                            <p class="resource-meta">by <?= h($book['author']) ?></p>
                        </div>
                    </div>
                    <div class="resource-tags">
                        <span class="chip"><?= h($book['category']) ?></span>
                        <?php if (!empty($book['isbn'])): ?><span class="chip chip-quiet">ISBN <?= h($book['isbn']) ?></span><?php endif; ?>
                    </div>
                    <div class="resource-footer">
                        <span class="resource-state">
                            <span class="availability <?= (int) $book['available_copies'] > 0 ? 'is-available' : 'is-unavailable' ?>"><?= (int) $book['available_copies'] > 0 ? 'Available' : 'Unavailable' ?></span>
                            <small class="availability-count"><?= (int) $book['available_copies'] ?> <?= (int) $book['available_copies'] === 1 ? 'copy' : 'copies' ?></small>
                        </span>
                        <?php if (($_SESSION['role'] ?? '') !== 'admin' && (int) $book['available_copies'] > 0): ?>
                            <form method="post" action="catalog.php">
                                <?= csrf_field() ?>
                                <input type="hidden" name="resource_type" value="book">
                                <input type="hidden" name="resource_id" value="<?= (int) $book['id'] ?>">
                                <input type="hidden" name="return_search" value="<?= h($search) ?>">
                                <button class="button-sm" type="submit">Request</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="empty-state">
            <?= lh_icon('search') ?>
            <strong>No books found</strong>
            <p><?= $search !== '' ? 'No books match “' . h($search) . '”. Try a different search.' : 'No books are in the catalog yet.' ?></p>
            <?php if ($search !== ''): ?><a class="button button-secondary button-sm" href="catalog.php">Clear search</a><?php endif; ?>
        </div>
    <?php endif; ?>

    <h2 class="section-title"><?= lh_icon('laptop') ?> Equipment <span class="section-count"><?= count($equipment) ?> shown</span></h2>
    <?php if ($equipment): ?>
        <div class="resource-grid">
            <?php foreach ($equipment as $item): ?>
                <article class="resource-card">
                    <div class="resource-top">
                        <span class="resource-icon is-cool" aria-hidden="true"><?= lh_icon('laptop') ?></span>
                        <div>
                            <h3><?= h($item['name']) ?></h3>
                            <p class="resource-meta"><?= !empty($item['description']) ? h($item['description']) : 'Library equipment' ?></p>
                        </div>
                    </div>
                    <div class="resource-tags">
                        <span class="chip chip-quiet">Asset <?= h($item['asset_tag']) ?></span>
                    </div>
                    <div class="resource-footer">
                        <span class="resource-state">
                            <span class="availability <?= (int) $item['available_units'] > 0 ? 'is-available' : 'is-unavailable' ?>"><?= (int) $item['available_units'] > 0 ? 'Available' : 'Unavailable' ?></span>
                            <small class="availability-count"><?= (int) $item['available_units'] ?> <?= (int) $item['available_units'] === 1 ? 'unit' : 'units' ?></small>
                        </span>
                        <?php if (($_SESSION['role'] ?? '') !== 'admin' && (int) $item['available_units'] > 0): ?>
                            <form method="post" action="catalog.php">
                                <?= csrf_field() ?>
                                <input type="hidden" name="resource_type" value="equipment">
                                <input type="hidden" name="resource_id" value="<?= (int) $item['id'] ?>">
                                <input type="hidden" name="return_search" value="<?= h($search) ?>">
                                <button class="button-sm" type="submit">Request</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="empty-state">
            <?= lh_icon('search') ?>
            <strong>No equipment found</strong>
            <p><?= $search !== '' ? 'No equipment matches “' . h($search) . '”. Try a different search.' : 'No equipment is in the catalog yet.' ?></p>
            <?php if ($search !== ''): ?><a class="button button-secondary button-sm" href="catalog.php">Clear search</a><?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
        <div class="button-row mt-lg">
            <a class="button" href="manage_catalog.php"><?= lh_icon('book-open') ?>Manage Catalog</a>
            <a class="button button-secondary" href="borrowings.php"><?= lh_icon('clipboard') ?>Review Borrowing Requests</a>
        </div>
    <?php endif; ?>

    <h2 class="section-title" id="my-requests"><?= lh_icon('clipboard') ?> My Borrowing Requests <span class="section-count"><?= count($myRequests) ?> total</span></h2>
    <?php if (($_SESSION['role'] ?? '') !== 'admin'): ?>
        <div class="mini-stats request-mini-stats">
            <div class="mini-stat is-warm"><span>Pending</span><strong><?= $requestCounts['pending'] ?></strong></div>
            <div class="mini-stat is-blue"><span>Approved</span><strong><?= $requestCounts['approved'] ?></strong></div>
            <div class="mini-stat"><span>Borrowed</span><strong><?= $requestCounts['borrowed'] ?></strong></div>
            <div class="mini-stat is-red"><span>Overdue</span><strong><?= $requestCounts['overdue'] ?></strong></div>
        </div>
        <p class="help request-summary"><?= $openRequestCount ?> open request<?= $openRequestCount === 1 ? '' : 's' ?> · <?= $requestCounts['returned'] ?> returned · <?= $requestCounts['rejected'] ?> not approved</p>
    <?php endif; ?>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Item</th><th>Status</th><th>Requested</th><th>Due</th><th>Timing</th><th>Returned</th></tr></thead>
            <tbody>
            <?php foreach ($myRequests as $request): ?>
                <tr<?= $request['status'] === 'overdue' ? ' class="is-overdue-row"' : '' ?>>
                    <td data-label="Item"><?= h((string) ($request['item_name'] ?? 'Removed item')) ?></td>
                    <td data-label="Status"><?= render_status_pill((string) $request['status']) ?></td>
                    <td data-label="Requested"><?= h(format_datetime((string) $request['requested_at'])) ?></td>
                    <td data-label="Due"><?= h(format_datetime($request['due_at'] ?? null)) ?></td>
                    <td data-label="Timing"><?= render_due_badge($request) ?></td>
                    <td data-label="Returned"><?= h(format_datetime($request['returned_at'] ?? null)) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$myRequests): ?><tr><td class="table-empty" colspan="6">No requests yet. Request a book or piece of equipment to get started.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php page_end(); ?>
