<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';
require_admin();

$flash = flash_take('catalog_admin');
$message = (string) ($flash['message'] ?? '');
$messageType = (string) ($flash['type'] ?? 'success');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'add_book') {
            $isbn = trim((string) ($_POST['isbn'] ?? ''));
            $title = trim((string) ($_POST['title'] ?? ''));
            $author = trim((string) ($_POST['author'] ?? ''));
            $category = trim((string) ($_POST['category'] ?? ''));
            $copies = filter_var($_POST['copies'] ?? null, FILTER_VALIDATE_INT);
            if ($title === '' || strlen($title) > 200 || $author === '' ||
                strlen($author) > 150 || $category === '' || strlen($category) > 100 ||
                !$copies || $copies < 1 || $copies > 500) {
                throw new DomainException('Enter a title, author, category, and 1–500 copies.');
            }
            $isbnValue = $isbn === '' ? null : $isbn;
            $stmt = $conn->prepare(
                'INSERT INTO books (isbn, title, author, category, total_copies, available_copies)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->bind_param('ssssii', $isbnValue, $title, $author, $category, $copies, $copies);
            $stmt->execute();
            $stmt->close();
            log_event('CATALOG_BOOK_ADDED', (string) $_SESSION['username'], (int) $_SESSION['user_id'], $title);
            flash_set('catalog_admin', 'success', 'Book added to the catalog.');
            redirect('manage_catalog.php');
        } elseif ($action === 'add_equipment') {
            $assetTag = trim((string) ($_POST['asset_tag'] ?? ''));
            $name = trim((string) ($_POST['name'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            $units = filter_var($_POST['units'] ?? null, FILTER_VALIDATE_INT);
            if (!preg_match('/^[A-Za-z0-9-]{2,40}$/', $assetTag) ||
                $name === '' || strlen($name) > 150 || strlen($description) > 500 ||
                !$units || $units < 1 || $units > 500) {
                throw new DomainException('Enter a valid asset tag, name, and 1–500 units.');
            }
            $stmt = $conn->prepare(
                'INSERT INTO equipment (asset_tag, name, description, total_units, available_units)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->bind_param('sssii', $assetTag, $name, $description, $units, $units);
            $stmt->execute();
            $stmt->close();
            log_event('CATALOG_EQUIPMENT_ADDED', (string) $_SESSION['username'], (int) $_SESSION['user_id'], $name);
            flash_set('catalog_admin', 'success', 'Equipment added to the catalog.');
            redirect('manage_catalog.php');
        } elseif ($action === 'deactivate') {
            $type = (string) ($_POST['resource_type'] ?? '');
            $resourceId = filter_var($_POST['resource_id'] ?? null, FILTER_VALIDATE_INT);
            if (!in_array($type, ['book', 'equipment'], true) || !$resourceId) {
                throw new DomainException('Choose a valid catalog item.');
            }
            $table = $type === 'book' ? 'books' : 'equipment';
            $stmt = $conn->prepare("UPDATE {$table} SET is_active = 0 WHERE id = ?");
            $stmt->bind_param('i', $resourceId);
            $stmt->execute();
            $stmt->close();
            log_event('CATALOG_ITEM_DEACTIVATED', (string) $_SESSION['username'], (int) $_SESSION['user_id'], $type . ':' . $resourceId);
            flash_set('catalog_admin', 'success', 'Catalog item deactivated.');
            redirect('manage_catalog.php');
        } else {
            throw new DomainException('Unknown catalog action.');
        }
    } catch (DomainException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('LibraryHub catalog update failed: ' . $e->getMessage());
        $error = 'Catalog update failed. Check the fields and try again.';
    }
}

$books = $conn->query('SELECT id, title, author, total_copies, available_copies FROM books WHERE is_active = 1 ORDER BY title');
$equipment = $conn->query('SELECT id, name, asset_tag, total_units, available_units FROM equipment WHERE is_active = 1 ORDER BY name');
$activeBookCount = $books->num_rows;
$activeEquipmentCount = $equipment->num_rows;
page_start('Manage Catalog');
?>
<section class="card">
    <div class="page-hero">
        <img class="page-hero-art" src="../image/hero-manage-catalog.svg" alt="">
        <div class="page-hero-copy">
            <p class="eyebrow">LIBRARYHUB · COLLECTIONS</p>
            <h1>Manage Library Catalog</h1>
            <p class="page-hero-lead">Add books and equipment, update availability, and keep the collection current.</p>
        </div>
    </div>
    <?php if ($message !== ''): ?>
        <p class="message <?= $messageType === 'error' ? 'error' : 'success' ?>" role="<?= $messageType === 'error' ? 'alert' : 'status' ?>"><?= h($message) ?></p>
    <?php endif; ?>
    <?php if ($error !== ''): ?><p class="message error" role="alert"><?= h($error) ?></p><?php endif; ?>

    <div class="split-panels">
        <form method="post" action="manage_catalog.php" class="form-panel">
            <?= csrf_field() ?><input type="hidden" name="action" value="add_book">
            <div class="panel-head">
                <span class="resource-icon" aria-hidden="true"><?= lh_icon('book') ?></span>
                <div><h2>Add a book</h2><p>Register a new title in the collection.</p></div>
            </div>
            <div class="form-group"><label for="isbn">ISBN <span class="optional">optional</span></label><input id="isbn" name="isbn" maxlength="20" placeholder="978-…"></div>
            <div class="form-group"><label for="title">Title <span class="required">*</span></label><input id="title" name="title" maxlength="200" required></div>
            <div class="form-group"><label for="author">Author <span class="required">*</span></label><input id="author" name="author" maxlength="150" required></div>
            <div class="form-group"><label for="category">Category <span class="required">*</span></label><input id="category" name="category" maxlength="100" required></div>
            <div class="form-group"><label for="copies">Copies <span class="required">*</span></label><input id="copies" name="copies" type="number" min="1" max="500" required></div>
            <button type="submit"><?= lh_icon('plus') ?>Add book</button>
        </form>
        <form method="post" action="manage_catalog.php" class="form-panel">
            <?= csrf_field() ?><input type="hidden" name="action" value="add_equipment">
            <div class="panel-head">
                <span class="resource-icon is-cool" aria-hidden="true"><?= lh_icon('laptop') ?></span>
                <div><h2>Add equipment</h2><p>Record a device available for borrowing.</p></div>
            </div>
            <div class="form-group"><label for="asset-tag">Asset tag <span class="required">*</span></label><input id="asset-tag" name="asset_tag" maxlength="40" required></div>
            <div class="form-group"><label for="equipment-name">Name <span class="required">*</span></label><input id="equipment-name" name="name" maxlength="150" required></div>
            <div class="form-group"><label for="description">Description</label><textarea id="description" name="description" maxlength="500"></textarea></div>
            <div class="form-group"><label for="units">Units <span class="required">*</span></label><input id="units" name="units" type="number" min="1" max="500" required></div>
            <button type="submit"><?= lh_icon('plus') ?>Add equipment</button>
        </form>
    </div>

    <h2 class="section-title"><?= lh_icon('book-open') ?> Active Items <span class="section-count"><?= $activeBookCount + $activeEquipmentCount ?> total</span></h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Type</th><th>Item</th><th>Available</th><th>Action</th></tr></thead>
            <tbody>
            <?php $hasActiveItems = false; ?>
            <?php while ($book = $books->fetch_assoc()): ?>
                <?php $hasActiveItems = true; ?>
                <tr>
                    <td data-label="Type"><span class="type-pill">Book</span></td>
                    <td data-label="Item"><span class="item-name"><?= h($book['title']) ?></span><span class="item-sub"><?= h($book['author']) ?></span></td>
                    <td data-label="Available"><span class="availability <?= (int) $book['available_copies'] > 0 ? 'is-available' : 'is-unavailable' ?>"><?= (int) $book['available_copies'] ?> of <?= (int) $book['total_copies'] ?> <?= (int) $book['total_copies'] === 1 ? 'copy' : 'copies' ?> available</span></td>
                    <td data-label="Action">
                        <form method="post" action="manage_catalog.php" data-confirm="Deactivate this book? It will be hidden from the catalog."><?= csrf_field() ?><input type="hidden" name="action" value="deactivate"><input type="hidden" name="resource_type" value="book"><input type="hidden" name="resource_id" value="<?= (int) $book['id'] ?>"><button class="button-danger" type="submit">Deactivate</button></form>
                    </td>
                </tr>
            <?php endwhile; ?>
            <?php while ($item = $equipment->fetch_assoc()): ?>
                <?php $hasActiveItems = true; ?>
                <tr>
                    <td data-label="Type"><span class="type-pill is-equipment">Equipment</span></td>
                    <td data-label="Item"><span class="item-name"><?= h($item['name']) ?></span><span class="item-sub">Asset <?= h($item['asset_tag']) ?></span></td>
                    <td data-label="Available"><span class="availability <?= (int) $item['available_units'] > 0 ? 'is-available' : 'is-unavailable' ?>"><?= (int) $item['available_units'] ?> of <?= (int) $item['total_units'] ?> <?= (int) $item['total_units'] === 1 ? 'unit' : 'units' ?> available</span></td>
                    <td data-label="Action">
                        <form method="post" action="manage_catalog.php" data-confirm="Deactivate this equipment? It will be hidden from the catalog."><?= csrf_field() ?><input type="hidden" name="action" value="deactivate"><input type="hidden" name="resource_type" value="equipment"><input type="hidden" name="resource_id" value="<?= (int) $item['id'] ?>"><button class="button-danger" type="submit">Deactivate</button></form>
                    </td>
                </tr>
            <?php endwhile; ?>
            <?php if (!$hasActiveItems): ?>
                <tr><td class="table-empty" colspan="4">No active items yet. Add a book or piece of equipment above to build the collection.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php page_end(); ?>
