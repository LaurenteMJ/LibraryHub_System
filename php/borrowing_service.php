<?php

declare(strict_types=1);

function apply_borrowing_action(mysqli $conn, int $requestId, string $action): void
{
    if (!in_array($action, ['approve', 'reject', 'checkout', 'return'], true)) {
        throw new DomainException('Choose a valid borrowing request action.');
    }

    $stmt = $conn->prepare(
        'SELECT resource_type, resource_id, status FROM borrowing_requests WHERE id = ? FOR UPDATE'
    );
    $stmt->bind_param('i', $requestId);
    $stmt->execute();
    $request = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$request) {
        throw new DomainException('Borrowing request was not found.');
    }

    $resource = match ($request['resource_type']) {
        'book' => ['table' => 'books', 'available' => 'available_copies', 'total' => 'total_copies'],
        'equipment' => ['table' => 'equipment', 'available' => 'available_units', 'total' => 'total_units'],
        default => throw new DomainException('The requested resource type is invalid.'),
    };

    if ($action === 'approve' && $request['status'] === 'pending') {
        $update = $conn->prepare(
            "UPDATE borrowing_requests SET status = 'approved', decided_at = NOW()
             WHERE id = ? AND status = 'pending'"
        );
    } elseif ($action === 'reject' && $request['status'] === 'pending') {
        $update = $conn->prepare(
            "UPDATE borrowing_requests SET status = 'rejected', decided_at = NOW()
             WHERE id = ? AND status = 'pending'"
        );
    } elseif ($action === 'checkout' && $request['status'] === 'approved') {
        $resourceId = (int) $request['resource_id'];
        $stock = $conn->prepare(
            "UPDATE {$resource['table']}
             SET {$resource['available']} = {$resource['available']} - 1
             WHERE id = ? AND {$resource['available']} > 0 AND is_active = 1"
        );
        $stock->bind_param('i', $resourceId);
        $stock->execute();
        $stockUpdated = $stock->affected_rows === 1;
        $stock->close();
        if (!$stockUpdated) {
            throw new DomainException('No units are currently available to check out.');
        }

        $update = $conn->prepare(
            "UPDATE borrowing_requests SET status = 'borrowed',
                due_at = DATE_ADD(NOW(), INTERVAL 14 DAY) WHERE id = ? AND status = 'approved'"
        );
    } elseif (
        $action === 'return' &&
        in_array($request['status'], ['borrowed', 'overdue'], true)
    ) {
        $resourceId = (int) $request['resource_id'];
        $stock = $conn->prepare(
            "UPDATE {$resource['table']}
             SET {$resource['available']} = LEAST({$resource['available']} + 1, {$resource['total']})
             WHERE id = ?"
        );
        $stock->bind_param('i', $resourceId);
        $stock->execute();
        $stockUpdated = $stock->affected_rows === 1;
        $stock->close();
        if (!$stockUpdated) {
            throw new DomainException('The requested catalog item could not be updated.');
        }

        $update = $conn->prepare(
            "UPDATE borrowing_requests SET status = 'returned', returned_at = NOW()
             WHERE id = ? AND status IN ('borrowed', 'overdue')"
        );
    } else {
        throw new DomainException('That action is not available for the current request status.');
    }

    $update->bind_param('i', $requestId);
    $update->execute();
    $updated = $update->affected_rows === 1;
    $update->close();
    if (!$updated) {
        throw new DomainException('That action is not available for the current request status.');
    }
}

/**
 * Build the WHERE clause shared by the request list and the CSV export.
 *
 * @return array{0: string, 1: array<int, string>, 2: string}
 */
function borrowing_request_filters(string $status, string $search): array
{
    $conditions = [];
    $params = [];
    $types = '';

    if (in_array($status, ['pending', 'approved', 'borrowed', 'overdue', 'returned', 'rejected'], true)) {
        $conditions[] = 'r.status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $search = trim($search);
    if ($search !== '') {
        $conditions[] = '(u.username LIKE ? OR u.fullname LIKE ? OR b.title LIKE ? OR e.name LIKE ?)';
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like);
        $types .= 'ssss';
    }

    return [
        $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions),
        $params,
        $types,
    ];
}

/**
 * Fetch borrowing requests for the staff queue.
 *
 * @return array<int, array<string, mixed>>
 */
function fetch_borrowing_requests(mysqli $conn, string $status = '', string $search = '', int $limit = 250): array
{
    [$where, $params, $types] = borrowing_request_filters($status, $search);
    $limit = max(1, min($limit, 10000));

    $sql = 'SELECT r.id, r.resource_type, r.status, r.requested_at, r.due_at,
                   r.returned_at, r.admin_note,
                   u.username, u.fullname,
                   CASE WHEN r.resource_type = "book" THEN b.title ELSE e.name END AS item_name
            FROM borrowing_requests r
            JOIN users u ON u.id = r.user_id
            LEFT JOIN books b ON r.resource_type = "book" AND r.resource_id = b.id
            LEFT JOIN equipment e ON r.resource_type = "equipment" AND r.resource_id = e.id
            ' . $where . '
            ORDER BY FIELD(r.status, "pending", "approved", "borrowed", "overdue", "returned", "rejected"),
                     r.requested_at DESC
            LIMIT ?';

    $stmt = $conn->prepare($sql);
    $params[] = $limit;
    $types .= 'i';
    bind_params($stmt, $types, $params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $rows;
}

/**
 * Count requests per status for the summary cards.
 *
 * @return array<string, int>
 */
function borrowing_status_counts(mysqli $conn): array
{
    $counts = [
        'pending' => 0,
        'approved' => 0,
        'borrowed' => 0,
        'overdue' => 0,
        'returned' => 0,
        'rejected' => 0,
    ];
    $result = $conn->query('SELECT status, COUNT(*) AS total FROM borrowing_requests GROUP BY status');
    while ($row = $result->fetch_assoc()) {
        $status = (string) $row['status'];
        if (isset($counts[$status])) {
            $counts[$status] = (int) $row['total'];
        }
    }

    return $counts;
}

function mark_overdue_borrowings(mysqli $conn): int
{
    $stmt = $conn->prepare(
        "UPDATE borrowing_requests SET status = 'overdue'
         WHERE status = 'borrowed' AND due_at < NOW()"
    );
    $stmt->execute();
    $updated = $stmt->affected_rows;
    $stmt->close();

    return $updated;
}
