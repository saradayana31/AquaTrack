<?php
session_start();

// Check whether the user is already logged in
if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {

    // Redirect based on user role
    if ($_SESSION['role'] === 'admin') {
        header("Location: admin/admin-dashboard.php");
        exit();
    } elseif ($_SESSION['role'] === 'customer') {
        header("Location: customer/customer-dashboard.php");
        exit();
    }
}

// If user is not logged in, go to login page
header("Location: login.php");
exit();
