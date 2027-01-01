<?php
session_start();
require_once '../db_connect.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'customer') {
    header('Location: ../login.php');
    exit;
}

if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
    $_SESSION['flash_error'] = 'Invalid security token.';
    header('Location: ../customer/support.php');
    exit;
}

$customerId = (int) $_SESSION['user_id'];
$ticketId   = (int) ($_POST['ticket_id'] ?? 0);
$message    = trim($_POST['message'] ?? '');

if ($ticketId <= 0 || $message === '') {
    $_SESSION['flash_error'] = 'Please enter a reply message.';
    header('Location: ../customer/ticket_view.php?id=' . $ticketId);
    exit;
}

// Verify ownership
$chk = $conn->prepare('SELECT status FROM support_tickets WHERE id = ? AND customer_id = ?');
$chk->bind_param('ii', $ticketId, $customerId);
$chk->execute();
$ticket = $chk->get_result()->fetch_assoc();

if (!$ticket) {
    $_SESSION['flash_error'] = 'Ticket not found.';
    header('Location: ../customer/support.php');
    exit;
}

$stmt = $conn->prepare(
    'INSERT INTO ticket_messages (ticket_id, sender_role, sender_id, message) VALUES (?, "customer", ?, ?)'
);
$stmt->bind_param('iis', $ticketId, $customerId, $message);
$stmt->execute();

// Reopen if customer replies to a resolved/closed ticket
$newStatus = in_array($ticket['status'], ['resolved', 'closed'], true) ? 'open' : $ticket['status'];
$upd = $conn->prepare('UPDATE support_tickets SET status = ?, updated_at = NOW() WHERE id = ?');
$upd->bind_param('si', $newStatus, $ticketId);
$upd->execute();

$_SESSION['flash_success'] = 'Reply sent.';
header('Location: ../customer/ticket_view.php?id=' . $ticketId);
exit;
