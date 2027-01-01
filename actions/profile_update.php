<?php
session_start();
require_once '../db_connect.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'customer') {
    header('Location: ../login.php');
    exit;
}

if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
    $_SESSION['flash_error'] = 'Invalid security token. Please refresh and try again.';
    header('Location: ../customer/profile.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$action = $_POST['action'] ?? '';

if ($action === 'details') {
    $fullName = trim($_POST['fullname'] ?? '');
    $phoneNo  = trim($_POST['phone_no'] ?? '');
    $address  = trim($_POST['delivery_address'] ?? '');

    if ($fullName === '') {
        $_SESSION['flash_error'] = 'Full name is required.';
    } else {
        $stmt = $conn->prepare(
            'UPDATE customer SET Fullname = ?, PhoneNo = ?, DeliveryAddress = ? WHERE CustomerID = ?'
        );
        $stmt->bind_param('sssi', $fullName, $phoneNo, $address, $userId);
        $stmt->execute();
        $_SESSION['flash_success'] = 'Profile details updated successfully.';
    }
} elseif ($action === 'password') {
    $current = $_POST['current_password'] ?? '';
    $newPass = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    $stmt = $conn->prepare('SELECT Password FROM customer WHERE CustomerID = ?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if (!$row || !password_verify($current, $row['Password'])) {
        $_SESSION['flash_error'] = 'Current password is incorrect.';
    } elseif (strlen($newPass) < 8) {
        $_SESSION['flash_error'] = 'New password must be at least 8 characters.';
    } elseif ($newPass !== $confirm) {
        $_SESSION['flash_error'] = 'New passwords do not match.';
    } else {
        $hash = password_hash($newPass, PASSWORD_DEFAULT);
        $upd  = $conn->prepare('UPDATE customer SET Password = ? WHERE CustomerID = ?');
        $upd->bind_param('si', $hash, $userId);
        $upd->execute();
        $_SESSION['flash_success'] = 'Password updated successfully.';
    }
}

header('Location: ../customer/profile.php');
exit;
