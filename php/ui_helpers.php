<?php

declare(strict_types=1);

/**
 * Small presentation helpers shared by the member and staff screens.
 * These functions only format data for display; they never change a record.
 */

/**
 * Format a MySQL datetime for people instead of showing the raw value.
 */
function format_datetime(?string $value, string $fallback = '—'): string
{
    if ($value === null) {
        return $fallback;
    }

    $value = trim($value);
    if ($value === '' || $value === '0000-00-00 00:00:00') {
        return $fallback;
    }

    $timestamp = strtotime($value);
    if ($timestamp === false) {
        return $fallback;
    }

    return date('M j, Y, g:i A', $timestamp);
}

/**
 * Friendly wording for a borrowing status.
 */
function borrowing_status_label(string $status): string
{
    return [
        'pending' => 'Pending',
        'approved' => 'Approved',
        'borrowed' => 'Borrowed',
        'returned' => 'Returned',
        'overdue' => 'Overdue',
        'rejected' => 'Rejected',
    ][$status] ?? ucfirst($status);
}

/**
 * Describe how close a loan is to its due date.
 *
 * @return array{label: string, class: string, days: int|null}
 */
function borrowing_due_state(array $request): array
{
    $status = (string) ($request['status'] ?? '');

    if ($status === 'returned') {
        return ['label' => 'Returned', 'class' => 'is-neutral', 'days' => null];
    }
    if ($status === 'rejected') {
        return ['label' => 'Not approved', 'class' => 'is-neutral', 'days' => null];
    }
    if ($status === 'pending') {
        return ['label' => 'Awaiting review', 'class' => 'is-pending', 'days' => null];
    }
    if ($status === 'approved') {
        return ['label' => 'Ready for pickup', 'class' => 'is-ready', 'days' => null];
    }

    $due = $request['due_at'] ?? null;
    if ($due === null || trim((string) $due) === '') {
        return ['label' => 'Due date pending', 'class' => 'is-neutral', 'days' => null];
    }

    $dueTimestamp = strtotime((string) $due);
    if ($dueTimestamp === false) {
        return ['label' => 'Due date pending', 'class' => 'is-neutral', 'days' => null];
    }

    $today = strtotime('today');
    $dueDay = strtotime(date('Y-m-d', $dueTimestamp));
    $days = (int) floor(($dueDay - $today) / 86400);

    if ($status === 'overdue' || $days < 0) {
        if ($days === 0) {
            return ['label' => 'Overdue today', 'class' => 'is-overdue', 'days' => 0];
        }

        $overdueDays = max(1, abs($days));

        return [
            'label' => 'Overdue by ' . $overdueDays . ' ' . ($overdueDays === 1 ? 'day' : 'days'),
            'class' => 'is-overdue',
            'days' => $days,
        ];
    }
    if ($days === 0) {
        return ['label' => 'Due today', 'class' => 'is-due-soon', 'days' => 0];
    }
    if ($days === 1) {
        return ['label' => 'Due tomorrow', 'class' => 'is-due-soon', 'days' => 1];
    }
    if ($days <= 3) {
        return ['label' => 'Due in ' . $days . ' days', 'class' => 'is-due-soon', 'days' => $days];
    }

    return ['label' => 'Due in ' . $days . ' days', 'class' => 'is-on-track', 'days' => $days];
}

/**
 * Consistent status pill markup for request tables.
 */
function render_status_pill(string $status): string
{
    return '<span class="status-pill status-' . h($status) . '">' .
        h(borrowing_status_label($status)) . '</span>';
}

/**
 * Consistent due-date badge markup for request tables.
 */
function render_due_badge(array $request): string
{
    $state = borrowing_due_state($request);

    return '<span class="due-state ' . h($state['class']) . '">' .
        h($state['label']) . '</span>';
}

/**
 * Human label for a catalog resource type.
 */
function resource_type_label(string $type): string
{
    return $type === 'equipment' ? 'Equipment' : 'Book';
}
