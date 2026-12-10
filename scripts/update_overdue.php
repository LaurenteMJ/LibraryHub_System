<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Page Not Found');
}

require_once __DIR__ . '/../php/db_connect.php';
require_once __DIR__ . '/../php/borrowing_service.php';

try {
    $updated = mark_overdue_borrowings($conn);
    echo 'Overdue borrowing records updated: ' . $updated . PHP_EOL;
    $conn->close();
} catch (Throwable $e) {
    error_log('LibraryHub overdue update failed: ' . $e->getMessage());
    fwrite(STDERR, 'Overdue borrowing update failed. See the private application error log.' . PHP_EOL);
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
    exit(1);
}
