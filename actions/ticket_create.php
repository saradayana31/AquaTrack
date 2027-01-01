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
$subject    = trim($_POST['subject'] ?? '');
$category   = $_POST['category'] ?? 'delivery';
$priority   = $_POST['priority'] ?? 'medium';
$message    = trim($_POST['message'] ?? '');

$allowedCategories = ['delivery', 'billing', 'water_quality', 'account', 'other'];
$allowedPriorities = ['low', 'medium', 'high'];

if ($subject === '' || $message === '' || !in_array($category, $allowedCategories, true) || !in_array($priority, $allowedPriorities, true)) {
    $_SESSION['flash_error'] = 'Please fill in all required fields.';
    header('Location: ../customer/support.php');
    exit;
}

$code = 'AT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));

$conn->begin_transaction();
try {
    $stmt = $conn->prepare(
        'INSERT INTO support_tickets (ticket_code, customer_id, subject, category, priority) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('sisss', $code, $customerId, $subject, $category, $priority);
    $stmt->execute();
    $ticketId = $conn->insert_id;

    $msg = $conn->prepare(
        'INSERT INTO ticket_messages (ticket_id, sender_role, sender_id, message) VALUES (?, "customer", ?, ?)'
    );
    $msg->bind_param('iis', $ticketId, $customerId, $message);
    $msg->execute();

    $conn->commit();
    $_SESSION['flash_success'] = "Ticket {$code} created.";
    header('Location: ../customer/ticket_view.php?id=' . $ticketId);
    exit;
} catch (Throwable $e) {
    $conn->rollback();
    $_SESSION['flash_error'] = 'Could not create ticket. Please try again.';
    header('Location: ../customer/support.php');
    exit;
}
