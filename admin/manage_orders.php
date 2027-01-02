
<?php
session_start();
require_once '../db_connect.php';

/* =====================================
   ADMIN LOGIN VERIFICATION
===================================== */
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'admin'
) {
    header("Location: ../login.php");
    exit();
}

$adminID = (int)$_SESSION['user_id'];
$adminName = $_SESSION['user_name'] ?? 'AquaTrack Admin';

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* =====================================
   UPDATE ORDER STATUS
===================================== */
$successMessage = '';
$errorMessage = '';

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['update_order_status'])
) {
    $orderID = (int)($_POST['order_id'] ?? 0);
    $newStatus = trim($_POST['order_status'] ?? '');

    $allowedStatuses = [
        'Pending',
        'Processing',
        'In Transit',
        'Delivered'
    ];

    if ($orderID <= 0) {
        $errorMessage = "Invalid order ID.";
    } elseif (!in_array($newStatus, $allowedStatuses, true)) {
        $errorMessage = "Invalid order status.";
    } else {
        /* Check whether order exists */
        $checkStmt = $conn->prepare("
            SELECT OrderID
            FROM `order`
            WHERE OrderID = ?
            LIMIT 1
        ");

        if ($checkStmt) {
            $checkStmt->bind_param("i", $orderID);
            $checkStmt->execute();
            $checkResult = $checkStmt->get_result();
            $orderExists = $checkResult->num_rows > 0;
            $checkStmt->close();

            if (!$orderExists) {
                $errorMessage = "Order not found.";
            } else {
                $updateStmt = $conn->prepare("
                    UPDATE `order`
                    SET OrderStatus = ?
                    WHERE OrderID = ?
                ");

                if ($updateStmt) {
                    $updateStmt->bind_param("si", $newStatus, $orderID);

                    if ($updateStmt->execute()) {
                        $successMessage = "Order status successfully updated.";
                    } else {
                        $errorMessage = "Unable to update order status.";
                    }

                    $updateStmt->close();
                } else {
                    $errorMessage = "Database error. Please try again.";
                }
            }
        } else {
            $errorMessage = "Database error. Please try again.";
        }
    }
}

/* =====================================
   GET ALL CUSTOMER ORDERS
===================================== */
$orders = [];

$sql = "
    SELECT
        o.OrderID,
        o.OrderDate,
        o.TotalAmount,
        o.OrderStatus,
        o.DeliveryMethod,
        o.DeliveryCharge,
        c.Fullname,
        c.DeliveryAddress,
        COALESCE(SUM(od.Quantity), 0) AS TotalCartons,

        GROUP_CONCAT(
            CONCAT(p.BottleSize, 'ml x ', od.Quantity)
            ORDER BY p.BottleSize ASC
            SEPARATOR ', '
        ) AS ProductDetails

    FROM `order` o

    LEFT JOIN customer c
        ON o.CustomerID = c.CustomerID

    LEFT JOIN order_details od
        ON o.OrderID = od.OrderID

    LEFT JOIN product p
        ON od.ProductID = p.ProductID

    GROUP BY
        o.OrderID,
        o.OrderDate,
        o.TotalAmount,
        o.OrderStatus,
        o.DeliveryMethod,
        o.DeliveryCharge,
        c.Fullname,
        c.DeliveryAddress

    ORDER BY o.OrderDate DESC
";

$result = $conn->query($sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $orders[] = $row;
    }
}

/* =====================================
   NOTIFICATION DATA
===================================== */
$pendingCount = 0;
$transitCount = 0;
$latestOrder = null;

/* Pending orders */
$pendingResult = $conn->query("
    SELECT COUNT(*) AS total
    FROM `order`
    WHERE LOWER(TRIM(OrderStatus)) = 'pending'
");

if ($pendingResult) {
    $pendingCount = (int)$pendingResult->fetch_assoc()['total'];
}

/* Orders in transit */
$transitResult = $conn->query("
    SELECT COUNT(*) AS total
    FROM `order`
    WHERE LOWER(TRIM(OrderStatus)) IN (
        'in transit',
        'transit',
        'out for delivery',
        'shipped'
    )
");

if ($transitResult) {
    $transitCount = (int)$transitResult->fetch_assoc()['total'];
}

/* Latest customer order */
$latestResult = $conn->query("
    SELECT
        o.OrderID,
        o.OrderDate,
        o.OrderStatus,
        c.Fullname
    FROM `order` o
    LEFT JOIN customer c
        ON o.CustomerID = c.CustomerID
    ORDER BY o.OrderDate DESC, o.OrderID DESC
    LIMIT 1
");

if ($latestResult && $latestResult->num_rows > 0) {
    $latestOrder = $latestResult->fetch_assoc();
}

/* Build notification list */
$notifications = [];

if ($pendingCount > 0) {
    $notifications[] = [
        'id' => 'pending-orders',
        'title' => 'Pending Orders',
        'message' => $pendingCount . ' order(s) are waiting for processing.',
        'link' => 'manage_orders.php',
        'icon' => '📦'
    ];
}

if ($transitCount > 0) {
    $notifications[] = [
        'id' => 'transit-orders',
        'title' => 'Orders In Transit',
        'message' => $transitCount . ' order(s) are currently in transit.',
        'link' => 'delivery_tracking.php',
        'icon' => '🚚'
    ];
}

if ($latestOrder) {
    $customerName = $latestOrder['Fullname'] ?: 'A customer';

    $notifications[] = [
        'id' => 'latest-' . $latestOrder['OrderID'],
        'title' => 'New Customer Order',
        'message' => $customerName . ' placed Order #' . $latestOrder['OrderID'] . '.',
        'link' => 'manage_orders.php',
        'icon' => '🛒'
    ];
}

/* Count notifications */
$notificationCount = count($notifications);

/* =====================================
   ORDER STATUS CLASS
===================================== */
function getStatusClass($status)
{
    $status = strtolower(trim((string)$status));

    if ($status === 'pending') {
        return 'pending';
    }

    if ($status === 'processing') {
        return 'processing';
    }

    if (
        $status === 'in transit' ||
        $status === 'transit' ||
        $status === 'out for delivery' ||
        $status === 'shipped'
    ) {
        return 'transit';
    }

    if ($status === 'delivered') {
        return 'delivered';
    }

    return 'processing';
}

$notificationKey = 'aquatrack_notifications_admin_' . $adminID;
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AquaTrack | Order Management</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, Helvetica, sans-serif;
        }

        body {
            background: #f3f8fb;
            color: #173e56;
        }

        a {
            text-decoration: none;
        }

        button, input, select {
            font-family: inherit;
        }

        .dashboard {
            display: flex;
            min-height: 100vh;
        }

        /* SIDEBAR */
        .sidebar {
            width: 205px;
            min-width: 205px;
            min-height: 100vh;
            background: #073451;
            color: white;
            padding: 22px 15px;
            display: flex;
            flex-direction: column;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 9px;
            margin-bottom: 42px;
        }

        .logo-icon {
            width: 38px;
            height: 38px;
            background: #078dcc;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 21px;
            flex-shrink: 0;
        }

        .logo-text h2 {
            font-size: 11px;
            letter-spacing: 1px;
            color: white;
        }

        .logo-text h2 span {
            color: #38bdf0;
        }

        .logo-text p {
            font-size: 6px;
            letter-spacing: 1.2px;
            color: #b6d8e8;
            margin-top: 4px;
        }

        .sidebar-label {
            color: #8bb9ce;
            font-size: 8px;
            letter-spacing: 1px;
            margin: 0 0 13px 5px;
        }

        .sidebar nav {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .sidebar nav a {
            color: #d0e2eb;
            padding: 11px 10px;
            border-radius: 7px;
            font-size: 11px;
            display: flex;
            align-items: center;
            gap: 10px;
            transition: 0.2s;
        }

        .sidebar nav a:hover,
        .sidebar nav a.active {
            background: #124d70;
            color: white;
        }

        .sidebar nav a.active {
            border-left: 3px solid #18b9eb;
        }

        .nav-icon {
            width: 15px;
            text-align: center;
            font-size: 14px;
            flex-shrink: 0;
        }
.sidebar-bottom {
    margin-top: auto;
    width: 100%;
    transform: translateY(-15px);
    padding-top: 0;
    padding-bottom: 20px;
}

.logout-link {
    display: flex;
    align-items: center;
    gap: 6px;
    color: #c8dce6;
    font-size: 12px;
    padding: 8px 6px;
}

.logout-icon {
    font-size: 18px;
    line-height: 1;
    display: inline-block;
}

.logout-link:hover {
    color: white;
}

        /* MAIN CONTENT */
        .main-content {
            flex: 1;
            min-width: 0;
        }

        /* TOPBAR */
        .topbar {
            height: 60px;
            background: white;
            border-bottom: 1px solid #e7eef2;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 25px;
            position: relative;
            z-index: 50;
        }

        .topbar-search {
            display: flex;
            align-items: center;
            gap: 10px;
            color: #91a4af;
            position: relative;
        }

        .topbar-search > span {
            font-size: 17px;
        }

        .topbar-search input {
            width: 200px;
            border: none;
            outline: none;
            font-size: 10px;
            background: transparent;
            color: #35546a;
        }

        .search-suggestions {
            display: none;
            position: absolute;
            top: 35px;
            left: 20px;
            width: 230px;
            background: white;
            border: 1px solid #e4edf1;
            border-radius: 9px;
            box-shadow: 0 8px 25px rgba(20, 55, 75, 0.12);
            padding: 6px;
            z-index: 100;
        }

        .search-suggestions.show {
            display: block;
        }

        .search-suggestions a {
            display: block;
            color: #35546a;
            padding: 10px;
            border-radius: 6px;
            font-size: 10px;
        }

        .search-suggestions a:hover,
        .search-suggestions a.selected {
            background: #edf7fb;
            color: #078dcc;
        }

        .topbar-right {
            display: flex;
            align-items: center;
            gap: 17px;
        }

        .notification-wrapper {
            position: relative;
        }

        .notification-button {
            width: 32px;
            height: 32px;
            border: none;
            background: transparent;
            color: #8299a7;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
        }

        .notification-button svg {
            width: 20px;
            height: 20px;
        }

        .notification-dot {
            display: none;
            position: absolute;
            top: 3px;
            right: 3px;
            width: 8px;
            height: 8px;
            background: #ef5350;
            border: 1px solid white;
            border-radius: 50%;
        }

        .notification-dot.show {
            display: block;
        }

        .notification-dropdown {
            display: none;
            position: absolute;
            top: 43px;
            right: -10px;
            width: 380px;
            max-width: calc(100vw - 30px);
            background: white;
            border: 1px solid #e4edf1;
            border-radius: 11px;
            box-shadow: 0 10px 30px rgba(20, 55, 75, 0.14);
            overflow: hidden;
            z-index: 200;
        }

        .notification-dropdown.show {
            display: block;
        }

        .notification-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 14px;
            border-bottom: 1px solid #edf2f5;
        }

        .notification-header strong {
            font-size: 11px;
            color: #173e56;
        }

        .notification-header span {
            font-size: 9px;
            color: #8299a7;
        }

        .mark-all-read {
            border: none;
            background: transparent;
            color: #078dcc;
            font-size: 9px;
            cursor: pointer;
        }

        .notification-list {
            max-height: 300px;
            overflow-y: auto;
        }

        .notification-item {
            display: flex;
            gap: 10px;
            padding: 12px 14px;
            border-bottom: 1px solid #f0f3f5;
            color: #35546a;
            transition: background 0.2s;
        }

        .notification-item:hover {
            background: #f7fbfd;
        }

        .notification-item.unread {
            background: #f0f9fd;
        }

      /* NOTIFICATION CIRCLE */
.notification-circle {
    width: 38px;
    height: 38px;
    min-width: 38px;
    background: #e8f5fa;
    border-radius: 50%;
    display: grid;
    place-items: center;
    font-size: 16px;
    flex-shrink: 0;
}

/* NOTIFICATION CONTENT */
.notification-content {
    flex: 1;
    min-width: 0;
}

.notification-content strong {
    display: block;
    font-size: 11px;
    margin-bottom: 5px;
    color: #173e56;
}

.notification-content p {
    font-size: 10px;
    color: #8299a7;
    line-height: 1.5;
}
 .notification-empty strong {
    display: block;
    font-size: 12px;
    margin-bottom: 5px;
}

.notification-empty p {
    font-size: 10px;
}

.notification-footer {
    padding: 12px;
    text-align: center;
    font-size: 9px;
    color: #91a4af;
    background: #fafcfd;
}
        .notification-empty {
            padding: 25px 15px;
            text-align: center;
            color: #91a4af;
            font-size: 10px;
        }

        .admin-profile {
            display: flex;
            align-items: center;
            gap: 9px;
        }

        .admin-avatar {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: #e2f5fa;
            color: #078bc4;
            border: 1px solid #c7e3ec;
            display: grid;
            place-items: center;
            font-size: 12px;
            font-weight: bold;
        }

        .admin-details strong {
            display: block;
            font-size: 10px;
            color: #35546a;
        }

        .admin-details span {
            font-size: 8px;
            color: #91a4af;
        }

        /* PAGE CONTENT */
        .content {
            padding: 25px 28px;
            max-width: 1500px;
            margin: auto;
        }

        .page-header {
            margin-bottom: 22px;
        }

        .eyebrow {
            color: #078dcc;
            font-size: 9px;
            font-weight: bold;
            letter-spacing: 1.5px;
            margin-bottom: 10px;
        }

        .page-header h1 {
            font-size: 20px;
            font-weight: 500;
            color: #173e56;
            margin-bottom: 7px;
        }

        .page-header p {
            font-size: 10px;
            color: #8299a7;
        }

        /* MESSAGE */
        .message {
            padding: 11px 14px;
            border-radius: 7px;
            margin-bottom: 15px;
            font-size: 10px;
        }

        .success-message {
            background: #e7f8ef;
            color: #258451;
        }

        .error-message {
            background: #fff0ee;
            color: #bd5147;
        }

        /* ORDER PANEL */
        .order-panel {
            background: white;
            border: 1px solid #e4edf1;
            border-radius: 13px;
            padding: 18px;
            width: 100%;
        }

        .order-tools {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 17px;
        }

        .search-box {
            flex: 1;
            position: relative;
        }

        .search-box span {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #91a4af;
            font-size: 13px;
        }

        .search-box input {
            width: 100%;
            height: 36px;
            border: 1px solid #edf1f3;
            background: #fafcfd;
            border-radius: 6px;
            outline: none;
            padding: 0 12px 0 32px;
            font-size: 10px;
            color: #35546a;
        }

        .search-box input:focus,
        .status-filter:focus {
            border-color: #078dcc;
        }

        .status-filter {
            width: 155px;
            height: 36px;
            border: 1px solid #edf1f3;
            background: white;
            border-radius: 6px;
            outline: none;
            padding: 0 10px;
            font-size: 10px;
            color: #35546a;
        }

        /* TABLE */
        .table-container {
            width: 100%;
            overflow-x: auto;
        }

        .orders-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 950px;
        }

        .orders-table th {
            text-align: left;
            color: #91a4af;
            font-size: 8px;
            font-weight: bold;
            padding: 12px 8px;
            border-bottom: 1px solid #edf2f5;
            white-space: nowrap;
        }

        .orders-table td {
            color: #35546a;
            font-size: 9px;
            padding: 15px 8px;
            border-bottom: 1px solid #f0f3f5;
            vertical-align: middle;
        }

        .orders-table tbody tr:hover {
            background: #fbfdfe;
        }

        .order-code {
            font-weight: bold;
            color: #35546a;
            white-space: nowrap;
        }

        .customer-name {
            font-weight: bold;
            white-space: nowrap;
        }

        .product-details {
            min-width: 100px;
            line-height: 1.5;
        }

        .delivery-address {
            min-width: 120px;
            max-width: 170px;
            line-height: 1.5;
        }

        .total-price {
            font-weight: bold;
            white-space: nowrap;
        }

        .status-badge {
            display: inline-block;
            padding: 6px 9px;
            border-radius: 15px;
            font-size: 8px;
            font-weight: bold;
            white-space: nowrap;
        }

        .status-badge.pending {
            background: #fff5df;
            color: #b77b12;
        }

        .status-badge.processing {
            background: #eaf2ff;
            color: #4779bc;
        }

        .status-badge.transit {
            background: #e5f6fb;
            color: #0784b9;
        }

        .status-badge.delivered {
            background: #e7f8ef;
            color: #258451;
        }

        .manage-button {
            border: none;
            background: transparent;
            color: #078dcc;
            font-size: 9px;
            font-weight: bold;
            cursor: pointer;
            white-space: nowrap;
        }

        .manage-button:hover {
            color: #056f9f;
            text-decoration: underline;
        }

        .empty-orders {
            text-align: center;
            padding: 35px 15px !important;
            color: #91a4af !important;
            font-size: 11px !important;
        }

        /* MODAL */
        .modal {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(4, 35, 55, .45);
            z-index: 1000;
            align-items: center;
            justify-content: center;
            padding: 15px;
        }

        .modal.show {
            display: flex;
        }

        .modal-content {
            background: white;
            border-radius: 12px;
            width: 100%;
            max-width: 380px;
            padding: 22px;
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 18px;
        }

        .modal-header h2 {
            color: #173e56;
            font-size: 16px;
        }

        .close-modal {
            border: none;
            background: transparent;
            color: #8299a7;
            font-size: 23px;
            cursor: pointer;
        }

        .modal-content label {
            display: block;
            color: #587486;
            font-size: 10px;
            margin-bottom: 7px;
        }

        .modal-content input,
        .modal-content select {
            width: 100%;
            padding: 10px;
            border: 1px solid #dce8ee;
            border-radius: 6px;
            outline: none;
            margin-bottom: 15px;
            font-size: 11px;
        }

        .modal-submit {
            width: 100%;
            background: #078dcc;
            color: white;
            border: none;
            padding: 11px;
            border-radius: 7px;
            font-size: 11px;
            font-weight: bold;
            cursor: pointer;
        }

        .modal-submit:hover {
            background: #056f9f;
        }

        /* RESPONSIVE */
        @media (max-width: 700px) {
            .sidebar {
                width: 65px;
                min-width: 65px;
                padding: 15px 8px;
            }

            .logo {
                justify-content: center;
            }

            .logo-text,
            .sidebar-label,
            .sidebar nav a span:not(.nav-icon),
            .logout-link span:not(.logout-icon) {
    display: none;
}

.logout-link {
    padding: 12px 5px;
    justify-content: center;
}

            .sidebar nav a {
                justify-content: center;
                padding: 12px 5px;
            }

            .topbar {
                padding: 0 12px;
            }

            .topbar-search input {
                width: 100px;
            }

            .admin-details {
                display: none;
            }

            .content {
                padding: 18px 13px;
            }

            .order-tools {
                align-items: stretch;
                flex-direction: column;
            }

            .status-filter {
                width: 100%;
            }

            .order-panel {
                padding: 12px;
            }

            .notification-dropdown {
                right: -55px;
                width: min(310px, calc(100vw - 85px));
            }
        }
    </style>
</head>

<body>

<div class="dashboard">

    <!-- SIDEBAR -->
    <aside class="sidebar">

        <div class="logo">
            <div class="logo-icon">💧</div>

            <div class="logo-text">
                <h2><span>AQUA</span>TRACK</h2>
                <p>SUPPLY & DELIVERY</p>
            </div>
        </div>

        <p class="sidebar-label">ADMIN PORTAL</p>

        <nav>
            <a href="admin_dashboard.php">
                <span class="nav-icon">▦</span>
                <span>Dashboard</span>
            </a>

            <a href="manage_stock.php">
                <span class="nav-icon">▣</span>
                <span>Manage Stock</span>
            </a>

            <a href="manage_orders.php" class="active">
                <span class="nav-icon">⬡</span>
                <span>Order Management</span>
            </a>

            <a href="delivery_tracking.php">
                <span class="nav-icon">♧</span>
                <span>Delivery Tracking</span>
            </a>

            <a href="reports.php">
                <span class="nav-icon">▤</span>
                <span>Reports & Export</span>
            </a>

            <a href="top_customers.php">
                <span class="nav-icon">♙</span>
                <span>Top Customers</span>
            </a>

            <a href="customer_feedback.php">
    <span class="nav-icon">✉</span>
    <span>Customer Feedback</span>
</a>
      </nav>

<div class="sidebar-bottom">
    <a href="../logout.php"
       class="logout-link"
       onclick="return confirm('Are you sure you want to log out?')">
        <span class="logout-icon">↪</span>
        <span>Logout</span>
    </a>
</div>

    </aside>

    <!-- MAIN CONTENT -->
    <main class="main-content">

        <!-- TOPBAR -->
        <header class="topbar">

            <div class="topbar-search">
                <span>⌕</span>

                <input
                    type="text"
                    id="pageSearch"
                    placeholder="Search page..."
                    autocomplete="off"
                >

                <div class="search-suggestions" id="searchSuggestions">
                    <a href="admin_dashboard.php">Dashboard</a>
                    <a href="manage_stock.php">Manage Stock</a>
                    <a href="manage_orders.php">Order Management</a>
                    <a href="delivery_tracking.php">Delivery Tracking</a>
                    <a href="reports.php">Reports & Export</a>
                    <a href="top_customers.php">Top Customers</a>
                </div>
            </div>

            <div class="topbar-right">

               <!-- NOTIFICATION BUTTON -->
<div class="notification-wrapper">

    <button type="button"
            class="notification-button"
            id="notificationButton"
            title="Notifications"
            aria-label="Notifications">

        <svg viewBox="0 0 24 24"
             fill="none"
             stroke="currentColor"
             stroke-width="1.8"
             stroke-linecap="round"
             stroke-linejoin="round">

            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"></path>
            <path d="M10 21h4"></path>
        </svg>

        <?php if ($notificationCount > 0): ?>
            <span class="notification-dot" id="notificationDot"></span>
        <?php endif; ?>

    </button>

    <!-- NOTIFICATION DROPDOWN -->
    <div class="notification-dropdown" id="notificationDropdown">

        <div class="notification-header">
            <strong id="notificationCountLabel">
                Notifications (<?= $notificationCount ?>)
            </strong>

            <button type="button" id="markAllRead">
                Mark all as read
            </button>
        </div>

        <div id="notificationList">

            <?php if (!empty($notifications)): ?>

                <?php foreach ($notifications as $notification): ?>

                    <a class="notification-item"
                       data-notification-id="<?= e($notification['id']) ?>"
                       href="<?= e($notification['link']) ?>">

                        <div class="notification-circle">
                            <?= e($notification['icon']) ?>
                        </div>

                        <div class="notification-content">
                            <strong><?= e($notification['title']) ?></strong>
                            <p><?= e($notification['message']) ?></p>
                        </div>

                    </a>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="notification-empty">
                    <strong>You're all caught up!</strong>
                    <p>There are no new order updates.</p>
                </div>

            <?php endif; ?>

        </div>

        <div class="notification-footer">
            AquaTrack Admin Portal
        </div>

    </div>
</div>

                <!-- ADMIN PROFILE -->
                <div class="admin-profile">
                    <div class="admin-avatar">
                        <?= e(strtoupper(substr($adminName, 0, 2))) ?>
                    </div>

                    <div class="admin-details">
                        <strong><?= e($adminName) ?></strong>
                        <span>System Administrator</span>
                    </div>
                </div>

            </div>
        </header>

        <!-- PAGE CONTENT -->
        <div class="content">

            <div class="page-header">
                <p class="eyebrow">FULFILMENT OPERATIONS</p>

                <h1>Order Management</h1>

                <p>
                    Review incoming orders and manage each delivery through fulfilment.
                </p>
            </div>

            <?php if ($successMessage): ?>
                <div class="message success-message">
                    <?= e($successMessage) ?>
                </div>
            <?php endif; ?>

            <?php if ($errorMessage): ?>
                <div class="message error-message">
                    <?= e($errorMessage) ?>
                </div>
            <?php endif; ?>

            <!-- ORDER MANAGEMENT PANEL -->
            <section class="order-panel">

                <div class="order-tools">

                    <div class="search-box">
                        <span>⌕</span>

                        <input
                            type="text"
                            id="orderSearch"
                            placeholder="Search Order ID or customer name..."
                            oninput="filterOrders()"
                        >
                    </div>

                    <select
                        id="statusFilter"
                        class="status-filter"
                        onchange="filterOrders()"
                    >
                        <option value="all">All Status</option>
                        <option value="pending">Pending</option>
                        <option value="processing">Processing</option>
                        <option value="in transit">In Transit</option>
                        <option value="delivered">Delivered</option>
                    </select>

                </div>

                <!-- ORDERS TABLE -->
                <div class="table-container">

                    <table class="orders-table" id="ordersTable">

                        <thead>
                            <tr>
                                <th>ORDER ID</th>
                                <th>CUSTOMER</th>
                                <th>ORDER DATE</th>
                                <th>PRODUCT DETAILS</th>
                                <th>CARTONS</th>
                                <th>TOTAL PRICE</th>
                                <th>DELIVERY ADDRESS</th>
                                <th>STATUS</th>
                                <th>ACTIONS</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (!empty($orders)): ?>

                                <?php foreach ($orders as $order): ?>

                                    <tr>

                                        <td class="order-code">
                                            <?= e($order['OrderID']) ?>
                                        </td>

                                        <td class="customer-name">
                                            <?= e($order['Fullname'] ?? 'Customer') ?>
                                        </td>

                                        <td>
                                            <?= !empty($order['OrderDate'])
                                                ? date('d M Y', strtotime($order['OrderDate']))
                                                : '-' ?>
                                        </td>

                                        <td class="product-details">
                                            <?= e($order['ProductDetails'] ?? '-') ?>
                                        </td>

                                        <td>
                                            <?= number_format((int)$order['TotalCartons']) ?>
                                        </td>

                                        <td class="total-price">
                                            RM <?= number_format((float)$order['TotalAmount'], 2) ?>
                                        </td>

                                        <td class="delivery-address">
                                            <?= e($order['DeliveryAddress'] ?? '-') ?>
                                        </td>

                                        <td>
                                            <span class="status-badge <?= e(getStatusClass($order['OrderStatus'])) ?>">
                                                <?= e($order['OrderStatus']) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <button
                                                type="button"
                                                class="manage-button"
                                                onclick='openManageModal(
                                                    <?= (int)$order['OrderID'] ?>,
                                                    <?= json_encode(
                                                        $order['OrderStatus'],
                                                        JSON_HEX_TAG |
                                                        JSON_HEX_APOS |
                                                        JSON_HEX_QUOT |
                                                        JSON_HEX_AMP
                                                    ) ?>
                                                )'
                                            >
                                                ✎ Manage
                                            </button>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>
                                    <td colspan="9" class="empty-orders">
                                        No customer orders available.
                                    </td>
                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </section>

        </div>

    </main>

</div>

<!-- MANAGE ORDER MODAL -->
<div class="modal" id="manageOrderModal">

    <div class="modal-content">

        <div class="modal-header">
            <h2>Manage Order</h2>

            <button
                type="button"
                class="close-modal"
                onclick="closeManageModal()"
            >
                &times;
            </button>
        </div>

        <form method="POST">

            <input type="hidden" name="update_order_status" value="1">

            <input
                type="hidden"
                name="order_id"
                id="manageOrderID"
            >

            <label>Order ID</label>

            <input
                type="text"
                id="displayOrderID"
                readonly
            >

            <label>Order Status</label>

            <select
                name="order_status"
                id="manageOrderStatus"
                required
            >
                <option value="Pending">Pending</option>
                <option value="Processing">Processing</option>
                <option value="In Transit">In Transit</option>
                <option value="Delivered">Delivered</option>
            </select>

            <button type="submit" class="modal-submit">
                Update Order Status
            </button>

        </form>

    </div>

</div>

<script>
/* =====================================
   MANAGE ORDER MODAL
===================================== */
function openManageModal(orderID, currentStatus) {

    document.getElementById('manageOrderID').value = orderID;

    document.getElementById('displayOrderID').value =
        'Order #' + orderID;

    const statusSelect =
        document.getElementById('manageOrderStatus');

    const normalizedStatus =
        String(currentStatus).toLowerCase().trim();

    if (
        normalizedStatus === 'out for delivery' ||
        normalizedStatus === 'transit' ||
        normalizedStatus === 'shipped'
    ) {
        statusSelect.value = 'In Transit';
    } else {
        statusSelect.value = currentStatus;
    }

    document
        .getElementById('manageOrderModal')
        .classList.add('show');
}

function closeManageModal() {
    document
        .getElementById('manageOrderModal')
        .classList.remove('show');
}

/* =====================================
   SEARCH AND FILTER ORDERS
===================================== */
function filterOrders() {

    const searchValue = document
        .getElementById('orderSearch')
        .value.toLowerCase()
        .trim();

    const statusValue = document
        .getElementById('statusFilter')
        .value.toLowerCase();

    const rows = document.querySelectorAll(
        '#ordersTable tbody tr'
    );

    rows.forEach(function(row) {

        const rowText = row.textContent.toLowerCase();
        const statusCell = row.cells[7];

        const rowStatus = statusCell
            ? statusCell.textContent.toLowerCase().trim()
            : '';

        let matchesStatus = statusValue === 'all';

        if (statusValue === 'in transit') {
            matchesStatus =
                rowStatus === 'in transit' ||
                rowStatus === 'transit' ||
                rowStatus === 'out for delivery' ||
                rowStatus === 'shipped';
        } else if (statusValue !== 'all') {
            matchesStatus = rowStatus === statusValue;
        }

        const matchesSearch = rowText.includes(searchValue);

        row.style.display =
            matchesSearch && matchesStatus ? '' : 'none';
    });
}

/* =====================================
   TOPBAR PAGE SEARCH
===================================== */
const pageSearch = document.getElementById('pageSearch');
const searchSuggestions = document.getElementById('searchSuggestions');

const pageLinks = Array.from(
    searchSuggestions.querySelectorAll('a')
);

let selectedSuggestion = -1;

function showPageSuggestions() {

    const value = pageSearch.value.toLowerCase().trim();

    let visibleCount = 0;

    pageLinks.forEach(function(link) {

        const matches = link.textContent.toLowerCase().includes(value);

        link.style.display = matches ? 'block' : 'none';

        if (matches) {
            visibleCount++;
        }

        link.classList.remove('selected');
    });

    selectedSuggestion = -1;

    if (visibleCount > 0) {
        searchSuggestions.classList.add('show');
    } else {
        searchSuggestions.classList.remove('show');
    }
}

pageSearch.addEventListener('input', showPageSuggestions);

pageSearch.addEventListener('focus', showPageSuggestions);

pageSearch.addEventListener('keydown', function(event) {

    const visibleLinks = pageLinks.filter(function(link) {
        return link.style.display !== 'none';
    });

    if (event.key === 'ArrowDown') {
        event.preventDefault();

        if (visibleLinks.length === 0) return;

        selectedSuggestion =
            (selectedSuggestion + 1) % visibleLinks.length;

        updateSelectedSuggestion(visibleLinks);
    }

    if (event.key === 'ArrowUp') {
        event.preventDefault();

        if (visibleLinks.length === 0) return;

        selectedSuggestion =
            selectedSuggestion <= 0
                ? visibleLinks.length - 1
                : selectedSuggestion - 1;

        updateSelectedSuggestion(visibleLinks);
    }

    if (event.key === 'Enter') {
        event.preventDefault();

        if (
            selectedSuggestion >= 0 &&
            visibleLinks[selectedSuggestion]
        ) {
            window.location.href =
                visibleLinks[selectedSuggestion].href;
        } else if (visibleLinks.length === 1) {
            window.location.href = visibleLinks[0].href;
        }
    }

    if (event.key === 'Escape') {
        searchSuggestions.classList.remove('show');
        pageSearch.blur();
    }
});

function updateSelectedSuggestion(visibleLinks) {

    pageLinks.forEach(function(link) {
        link.classList.remove('selected');
    });

    const selected = visibleLinks[selectedSuggestion];

    if (selected) {
        selected.classList.add('selected');
        selected.scrollIntoView({ block: 'nearest' });
    }
}

/* =====================================
   NOTIFICATION SYSTEM
===================================== */
const notificationButton =
    document.getElementById('notificationButton');

const notificationDropdown =
    document.getElementById('notificationDropdown');

const notificationDot =
    document.getElementById('notificationDot');

const notificationList =
    document.getElementById('notificationList');

const notificationCountLabel =
    document.getElementById('notificationCountLabel');

const markAllReadButton =
    document.getElementById('markAllRead');

const notificationStorageKey =
    <?= json_encode($notificationKey) ?>;

let readNotifications = [];

try {
    readNotifications = JSON.parse(
        localStorage.getItem(notificationStorageKey) || '[]'
    );

    if (!Array.isArray(readNotifications)) {
        readNotifications = [];
    }
} catch (error) {
    readNotifications = [];
}

function updateNotifications() {

    const notificationItems = Array.from(
        notificationList.querySelectorAll('.notification-item')
    );

    let unreadCount = 0;

    notificationItems.forEach(function(item) {

        const notificationID =
            item.dataset.notificationId;

        const isRead =
            readNotifications.includes(notificationID);

        if (isRead) {
            item.classList.remove('unread');
            item.classList.add('is-read');
        } else {
            item.classList.remove('is-read');
            item.classList.add('unread');
            unreadCount++;
        }

    }); // Tutup forEach

    notificationCountLabel.textContent =
        'Notifications (' + unreadCount + ')';

    if (notificationDot) {
        if (unreadCount > 0) {
            notificationDot.classList.add('show');
        } else {
            notificationDot.classList.remove('show');
        }
    }

    if (markAllReadButton) {
        markAllReadButton.style.display =
            unreadCount > 0 ? 'inline' : 'none';
    }

    localStorage.setItem(
        notificationStorageKey,
        JSON.stringify(readNotifications)
    );
}

/* Open and close notification dropdown */
notificationButton.addEventListener('click', function(event) {

    event.stopPropagation();

    notificationDropdown.classList.toggle('show');
});

/* Mark one notification as read */
notificationList.addEventListener('click', function(event) {

    const item = event.target.closest('.notification-item');

    if (!item) return;

    const notificationID = item.dataset.notificationId;

    if (!readNotifications.includes(notificationID)) {
        readNotifications.push(notificationID);
    }

    localStorage.setItem(
        notificationStorageKey,
        JSON.stringify(readNotifications)
    );

    updateNotifications();
});

/* Mark all notifications as read */
markAllReadButton.addEventListener('click', function() {

    const notificationItems = notificationList.querySelectorAll(
        '.notification-item'
    );

    notificationItems.forEach(function(item)  {

        const notificationID =
            item.dataset.notificationId;

        if (!readNotifications.includes(notificationID)) {
            readNotifications.push(notificationID);
        }
    });

    updateNotifications();
});

/* Close dropdown when clicking outside */
document.addEventListener('click', function(event) {

    if (!event.target.closest('.notification-wrapper')) {
        notificationDropdown.classList.remove('show');
    }

    if (!event.target.closest('.topbar-search')) {
        searchSuggestions.classList.remove('show');
    }
});

/* Initial notification state */
updateNotifications();

/* =====================================
   CLOSE MODAL WHEN CLICKING OUTSIDE
===================================== */
window.addEventListener('click', function(event) {

    const modal = document.getElementById('manageOrderModal');

    if (event.target === modal) {
        closeManageModal();
    }
});
</script>

</body>
</html>
