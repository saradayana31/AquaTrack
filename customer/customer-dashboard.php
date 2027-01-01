<?php
session_start();
require_once '../db_connect.php';

// Customer login verification
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'customer'
) {
    header("Location: ../login.php");
    exit();
}

$customerID = (int) $_SESSION['user_id'];
$customerName = $_SESSION['user_name'] ?? 'Customer';

function escapeOutput($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Get order statistics
$counts = [
    'total' => 0,
    'pending' => 0,
    'transit' => 0,
    'delivered' => 0
];

$countQuery = "SELECT
    COUNT(*) AS total,
    SUM(CASE WHEN LOWER(OrderStatus) = 'pending' THEN 1 ELSE 0 END) AS pending,
    SUM(CASE WHEN LOWER(OrderStatus) IN ('in transit', 'transit', 'out for delivery') THEN 1 ELSE 0 END) AS transit,
    SUM(CASE WHEN LOWER(OrderStatus) = 'delivered' THEN 1 ELSE 0 END) AS delivered
    FROM `order`
    WHERE CustomerID = ?";

$countStmt = $conn->prepare($countQuery);

if ($countStmt) {
    $countStmt->bind_param("i", $customerID);
    $countStmt->execute();

    $countResult = $countStmt->get_result();
    $countData = $countResult->fetch_assoc();

    $counts['total'] = (int)($countData['total'] ?? 0);
    $counts['pending'] = (int)($countData['pending'] ?? 0);
    $counts['transit'] = (int)($countData['transit'] ?? 0);
    $counts['delivered'] = (int)($countData['delivered'] ?? 0);

    $countStmt->close();
}

// Get recent orders
$orders = [];

$orderQuery = "SELECT
    o.OrderID,
    o.OrderDate,
    o.TotalAmount,
    o.OrderStatus,
    GROUP_CONCAT(
        DISTINCT CONCAT(p.BottleSize, 'ml x ', od.Quantity)
        SEPARATOR ', '
    ) AS ProductDetails
    FROM `order` o
    LEFT JOIN order_details od ON o.OrderID = od.OrderID
    LEFT JOIN product p ON od.ProductID = p.ProductID
    WHERE o.CustomerID = ?
    GROUP BY o.OrderID, o.OrderDate, o.TotalAmount, o.OrderStatus
    ORDER BY o.OrderDate DESC
    LIMIT 5";

$orderStmt = $conn->prepare($orderQuery);

if ($orderStmt) {
    $orderStmt->bind_param("i", $customerID);
    $orderStmt->execute();

    $orderResult = $orderStmt->get_result();

    while ($row = $orderResult->fetch_assoc()) {
        $orders[] = $row;
    }

    $orderStmt->close();
}

function getStatusClass($status)
{
    $status = strtolower(trim((string)$status));

    if ($status === 'delivered') {
        return 'delivered';
    }

    if (in_array($status, ['in transit', 'transit', 'out for delivery'], true)) {
        return 'transit';
    }

    if ($status === 'pending') {
        return 'pending';
    }

    return 'processing';
}

function displayDate($date)
{
    return $date ? date('d M Y', strtotime($date)) : '-';
}

$initials = strtoupper(substr(trim($customerName), 0, 2));
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>AquaTrack | Customer Dashboard</title>

    <style>
        /* GENERAL */

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            background: #f3f8fb;
            color: #17384e;
        }

        a {
            text-decoration: none;
        }

        /* MAIN LAYOUT */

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
            flex-shrink: 0;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 40px;
        }

        .logo-icon {
            width: 38px;
            height: 38px;
            background: #078dcc;
            border-radius: 11px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 21px;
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
            letter-spacing: 1.3px;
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
        }

        .sidebar-bottom {
            margin-top: auto;
        }

        .support-card {
            background: #104765;
            border-radius: 9px;
            padding: 12px;
            margin-bottom: 15px;
        }

        .support-icon {
            font-size: 14px;
            color: #91def5;
            margin-bottom: 8px;
        }

        .support-card h4 {
            font-size: 9px;
            margin-bottom: 5px;
        }

        .support-card p {
            font-size: 8px;
            color: #b7d1df;
        }

        .support-card a {
            display: inline-block;
            color: #8dddf5;
            font-size: 8px;
            margin-top: 8px;
        }

        .logout-link {
            display: block;
            color: #c8dce6;
            font-size: 10px;
            padding: 6px;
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
        }

        .search {
            display: flex;
            align-items: center;
            gap: 9px;
            color: #91a4af;
        }

        .search span {
            font-size: 17px;
        }

        .search input {
            border: none;
            outline: none;
            font-size: 10px;
            width: 200px;
        }

        /* NOTIFICATION AND PROFILE */

        .user-info {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .notification-button {
            width: 34px;
            height: 34px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: none;
            background: transparent;
            color: #8299a7;
            cursor: pointer;
            border-radius: 50%;
            transition: .2s;
        }

        .notification-button:hover {
            background: #edf7fb;
            color: #078dcc;
        }

        .notification-button svg {
            width: 21px;
            height: 21px;
        }

        .profile-dropdown {
            position: relative;
            display: flex;
            align-items: center;
            gap: 9px;
        }

        .avatar {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            background: #e2f5fa;
            color: #078bc4;
            display: grid;
            place-items: center;
            font-size: 13px;
            font-weight: bold;
            border: none;
            cursor: pointer;
        }

        .profile-details {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .profile-details strong {
            font-size: 12px;
            color: #35546a;
        }

        .profile-details span {
            font-size: 10px;
            color: #9aaab3;
        }

        /* PROFILE DROPDOWN */

        .dropdown-menu {
            display: none;
            position: absolute;
            right: 0;
            top: calc(100% + 9px);
            min-width: 140px;
            background: white;
            border-radius: 8px;
            border: 1px solid #e8eff2;
            box-shadow: 0 8px 24px rgba(21, 54, 76, 0.12);
            z-index: 20;
            overflow: hidden;
        }

        .dropdown-menu.show {
            display: block;
        }

        .dropdown-menu a {
            display: block;
            padding: 11px 13px;
            color: #34556a;
            font-size: 10px;
        }

        .dropdown-menu a:hover {
            background: #f1f8fb;
        }

        /* PAGE CONTENT */

        .content {
            padding: 30px;
            max-width: 1400px;
            margin: auto;
        }

        .welcome {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            margin-bottom: 20px;
        }

        .eyebrow {
            font-size: 8px;
            letter-spacing: 1.4px;
            font-weight: bold;
            color: #2886aa;
            margin-bottom: 8px;
        }

        .welcome h1 {
            font-size: 24px;
            font-weight: 500;
            color: #15384f;
        }

        .welcome p:last-child {
            font-size: 10px;
            color: #91a2ac;
            margin-top: 7px;
        }

        .order-button {
            background: #078dcc;
            color: white;
            border-radius: 8px;
            padding: 11px 15px;
            font-size: 10px;
            font-weight: bold;
        }

        .order-button:hover {
            background: #056e9f;
        }

        /* SUMMARY CARDS */

        .summary-cards {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 12px;
            margin-bottom: 16px;
        }

        .summary-card {
            display: flex;
            align-items: center;
            gap: 12px;
            background: white;
            border: 1px solid #edf2f5;
            border-radius: 11px;
            padding: 13px;
            min-height: 66px;
        }

        .summary-icon {
            width: 34px;
            height: 34px;
            border-radius: 9px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
        }

        .blue {
            background: #e5f6fb;
            color: #2795b9;
        }

        .yellow {
            background: #fff7df;
            color: #bd9a39;
        }

        .orange {
            background: #fff0e1;
            color: #d69a53;
        }

        .green {
            background: #e5f7ef;
            color: #3ca887;
        }

        .summary-card p {
            font-size: 9px;
            color: #8c9da7;
            margin-bottom: 5px;
        }

        .summary-card h2 {
            font-size: 20px;
            color: #183a50;
        }

        /* DASHBOARD COLUMNS */

        .dashboard-columns {
            display: grid;
            grid-template-columns: minmax(0, 1.9fr) minmax(220px, .9fr);
            gap: 15px;
            align-items: start;
        }

        .panel {
            background: white;
            border: 1px solid #edf2f5;
            border-radius: 12px;
            box-shadow: 0 5px 18px rgba(26, 75, 99, 0.05);
        }

        /* RECENT ORDERS */

        .recent-orders {
            padding: 17px;
        }

        .panel-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 14px;
        }

        .panel-heading h2 {
            font-size: 14px;
            font-weight: 600;
            color: #294b60;
            margin-bottom: 5px;
        }

        .panel-heading p {
            font-size: 9px;
            color: #99aab3;
        }

        .panel-heading a {
            font-size: 9px;
            color: #3988a7;
            font-weight: bold;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        .orders-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 570px;
            text-align: left;
        }

        .orders-table th {
            font-size: 7px;
            color: #9aabb4;
            letter-spacing: .4px;
            padding: 10px 7px;
            border-bottom: 1px solid #edf1f3;
        }

        .orders-table td {
            font-size: 8px;
            color: #617c8b;
            padding: 14px 7px;
            border-bottom: 1px solid #f0f3f5;
            white-space: nowrap;
        }

        .orders-table td strong {
            color: #35566b;
        }

        .price {
            font-weight: bold;
        }

        .status {
            display: inline-block;
            padding: 5px 8px;
            border-radius: 14px;
            font-size: 7px;
            font-weight: bold;
        }

        .status.pending {
            background: #fff5dc;
            color: #b08b43;
        }

        .status.transit {
            background: #fff0df;
            color: #c28b4b;
        }

        .status.delivered {
            background: #e5f7ef;
            color: #389879;
        }

        .status.processing {
            background: #e8f4fa;
            color: #397ea2;
        }

        .view-link {
            color: #438eac;
            font-size: 8px;
        }

        .empty-orders {
            text-align: center;
            padding: 35px 10px;
            color: #90a3ad;
        }

        .empty-orders h3 {
            font-size: 12px;
        }

        .empty-orders p {
            font-size: 9px;
            margin-top: 7px;
        }

        .empty-orders a {
            display: inline-block;
            color: #078dcc;
            font-size: 9px;
            font-weight: bold;
            margin-top: 10px;
        }

        /* RIGHT COLUMN */

        .right-column {
            display: grid;
            gap: 13px;
        }

        /* QUICK ACTION */

        .quick-action {
            position: relative;
            overflow: hidden;
            min-height: 165px;
            padding: 17px;
            color: white;
            border-radius: 12px;
            background: linear-gradient(135deg, #0b4265, #078cbd);
        }

        .quick-action-content {
            position: relative;
            z-index: 2;
            max-width: 75%;
        }

        .quick-label {
            font-size: 7px;
            letter-spacing: 1px;
            color: #a8e5f6;
            font-weight: bold;
        }

        .quick-action h2 {
            font-size: 18px;
            line-height: 1.3;
            margin: 11px 0 7px;
        }

        .quick-action p {
            font-size: 8px;
            line-height: 1.5;
            color: #d5edf5;
            margin-bottom: 12px;
        }

        .quick-action a {
            display: inline-block;
            background: white;
            color: #17445e;
            border-radius: 7px;
            padding: 8px 11px;
            font-size: 8px;
            font-weight: bold;
        }

        /* BOTTLE DECORATION */

        .bottles {
            position: absolute;
            right: 10px;
            bottom: 0;
            height: 100px;
            display: flex;
            align-items: end;
            gap: 4px;
            opacity: .7;
        }

        .bottles span {
            width: 17px;
            border: 1px solid #c5effb;
            background: linear-gradient(90deg, #b4e7f5aa, #ffffff22);
            border-radius: 5px 5px 3px 3px;
        }

        .bottles span::before {
            content: "";
            display: block;
            width: 7px;
            height: 7px;
            background: #bdeafa;
            margin: -7px auto 0;
            border-radius: 2px 2px 0 0;
        }

        .bottles span:nth-child(1) {
            height: 48px;
        }

        .bottles span:nth-child(2) {
            height: 76px;
        }

        .bottles span:nth-child(3) {
            height: 60px;
        }

        /* ORDER UPDATES */

        .order-updates {
            padding: 15px;
        }

        .update-count {
            background: #e8f6fb;
            color: #258ab3;
            border-radius: 5px;
            padding: 5px 7px;
            font-size: 8px;
        }

        .update-item {
            display: flex;
            align-items: center;
            gap: 9px;
            margin-top: 14px;
        }

        .update-icon {
            width: 25px;
            height: 25px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
        }

        .update-icon.delivered {
            background: #e5f7ef;
            color: #389879;
        }

        .update-icon.pending,
        .update-icon.transit,
        .update-icon.processing {
            background: #fff1df;
            color: #c28b4b;
        }

        .update-item strong {
            font-size: 9px;
            color: #486578;
        }

        .update-item p {
            font-size: 8px;
            color: #9aabb4;
            margin-top: 5px;
        }

        .no-updates {
            font-size: 9px;
            color: #9aabb4;
            padding: 10px 0;
        }

        /* FLOATING CHAT BUTTON */

        .floating-support {
            position: fixed;
            right: 22px;
            bottom: 20px;
            width: 42px;
            height: 42px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #078dcc;
            color: white;
            box-shadow: 0 5px 15px rgba(7, 141, 204, .25);
            z-index: 10;
            transition: .2s;
        }

        .floating-support:hover {
            background: #056e9f;
        }

        .floating-support svg {
            width: 21px;
            height: 21px;
        }

        /* RESPONSIVE */

        @media (max-width: 850px) {

            .sidebar {
                width: 170px;
                min-width: 170px;
            }

            .content {
                padding: 22px 16px;
            }

            .dashboard-columns {
                grid-template-columns: 1fr;
            }

            .right-column {
                grid-template-columns: 1fr 1fr;
            }
        }

        @media (max-width: 600px) {

            .sidebar {
                width: 62px;
                min-width: 62px;
                padding: 14px 6px;
            }

            .logo-text,
            .sidebar-label,
            .support-card,
            .logout-link {
                display: none;
            }

            .sidebar nav a {
                font-size: 0;
                justify-content: center;
            }

            .summary-cards {
                grid-template-columns: repeat(2, 1fr);
            }

            .welcome {
                align-items: flex-start;
                flex-direction: column;
            }

            .right-column {
                grid-template-columns: 1fr;
            }

            .content {
                padding: 18px 12px;
            }

            .welcome h1 {
                font-size: 20px;
            }

            .profile-details {
                display: none;
            }

            .avatar {
                width: 36px;
                height: 36px;
            }

            .search input {
                width: 120px;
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
                    <p>SUPPLY &amp; DELIVERY</p>
                </div>

            </div>

            <p class="sidebar-label">CUSTOMER PORTAL</p>

            <nav>

                <a href="customer-dashboard.php" class="active">
                    <span class="nav-icon">▦</span>
                    Dashboard
                </a>

                <a href="catalog.php">
                    <span class="nav-icon">▣</span>
                    Product Catalog
                </a>

                <a href="place_order.php">
                    <span class="nav-icon">＋</span>
                    Place Order
                </a>

                <a href="track_order.php">
                    <span class="nav-icon">⌖</span>
                    Track Order
                </a>

                <a href="order_history.php">
                    <span class="nav-icon">◷</span>
                    Order History
                </a>

                <a href="support.php">
                    <span class="nav-icon">☏</span>
                    Customer Support
                </a>

                <a href="profile.php">
                    <span class="nav-icon">♙</span>
                    My Profile
                </a>

            </nav>

            <div class="sidebar-bottom">

                <div class="support-card">
                    <div class="support-icon">☏</div>
                    <h4>Need assistance?</h4>
                    <p>Our support team is here.</p>
                    <a href="support.php">Get help →</a>
                </div>

                <a href="../logout.php"
                    class="logout-link"
                    onclick="return confirm('Are you sure you want to log out?')">
                    ↪ &nbsp; Logout
                </a>

            </div>

        </aside>

        <!-- MAIN CONTENT -->

        <main class="main-content">

            <!-- TOPBAR -->

            <header class="topbar">

                <div class="search">
                    <span>⌕</span>
                    <input type="search" placeholder="Search pages...">
                </div>

                <div class="user-info">

                    <!-- NOTIFICATION BELL -->

                    <button class="notification-button"
                        type="button"
                        aria-label="Notifications"
                        title="Notifications">

                        <svg viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.7"
                            stroke-linecap="round"
                            stroke-linejoin="round">

                            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" />

                            <path d="M10 21h4" />

                        </svg>

                    </button>

                    <!-- CUSTOMER PROFILE -->

                    <div class="profile-dropdown">

                        <button type="button"
                            class="avatar"
                            id="profileAvatar"
                            aria-label="Open profile menu">

                            <?= escapeOutput($initials) ?>

                        </button>

                        <div class="profile-details">

                            <strong><?= escapeOutput($customerName) ?></strong>

                            <span>Customer</span>

                        </div>

                        <div class="dropdown-menu" id="dropdownMenu">

                            <a href="profile.php">My Profile</a>

                            <a href="../logout.php">Logout</a>

                        </div>

                    </div>

                </div>

            </header>

            <!-- DASHBOARD CONTENT -->

            <div class="content">

                <!-- WELCOME -->

                <section class="welcome">

                    <div>

                        <p class="eyebrow">CUSTOMER DASHBOARD</p>

                        <h1>
                            Good morning, <?= escapeOutput($customerName) ?>
                        </h1>

                        <p>
                            Here's what's happening with your water deliveries today.
                        </p>

                    </div>

                    <a href="place_order.php" class="order-button">
                        ＋ &nbsp;Order Water
                    </a>

                </section>

                <!-- SUMMARY CARDS -->

                <section class="summary-cards">

                    <div class="summary-card">

                        <div class="summary-icon blue">▣</div>

                        <div>
                            <p>Total Orders</p>
                            <h2><?= $counts['total'] ?></h2>
                        </div>

                    </div>

                    <div class="summary-card">

                        <div class="summary-icon yellow">◷</div>

                        <div>
                            <p>Pending Orders</p>
                            <h2><?= $counts['pending'] ?></h2>
                        </div>

                    </div>

                    <div class="summary-card">

                        <div class="summary-icon orange">♧</div>

                        <div>
                            <p>In Transit</p>
                            <h2><?= $counts['transit'] ?></h2>
                        </div>

                    </div>

                    <div class="summary-card">

                        <div class="summary-icon green">✓</div>

                        <div>
                            <p>Delivered</p>
                            <h2><?= $counts['delivered'] ?></h2>
                        </div>

                    </div>

                </section>

                <!-- RECENT ORDERS AND RIGHT COLUMN -->

                <section class="dashboard-columns">

                    <!-- RECENT ORDERS -->

                    <div class="panel recent-orders">

                        <div class="panel-heading">

                            <div>
                                <h2>Recent Orders</h2>
                                <p>Your latest carton orders and delivery status.</p>
                            </div>

                            <a href="order_history.php">View all →</a>

                        </div>

                        <?php if (count($orders) > 0): ?>

                            <div class="table-wrapper">

                                <table class="orders-table">

                                    <thead>
                                        <tr>
                                            <th>ORDER ID</th>
                                            <th>ORDER DATE</th>
                                            <th>PRODUCT DETAILS</th>
                                            <th>TOTAL PRICE</th>
                                            <th>STATUS</th>
                                            <th></th>
                                        </tr>
                                    </thead>

                                    <tbody>

                                        <?php foreach ($orders as $order): ?>

                                            <tr>

                                                <td>
                                                    <strong><?= escapeOutput($order['OrderID']) ?></strong>
                                                </td>

                                                <td>
                                                    <?= escapeOutput(displayDate($order['OrderDate'])) ?>
                                                </td>

                                                <td>
                                                    <?= escapeOutput($order['ProductDetails'] ?: 'Order details') ?>
                                                </td>

                                                <td class="price">
                                                    RM <?= number_format((float)$order['TotalAmount'], 2) ?>
                                                </td>

                                                <td>
                                                    <span class="status <?= escapeOutput(getStatusClass($order['OrderStatus'])) ?>">
                                                        <?= escapeOutput($order['OrderStatus']) ?>
                                                    </span>
                                                </td>

                                                <td>
                                                    <a href="track_order.php" class="view-link">
                                                        ◉ View
                                                    </a>
                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                    </tbody>

                                </table>

                            </div>

                        <?php else: ?>

                            <div class="empty-orders">
                                <h3>No orders yet</h3>
                                <p>Your recent orders will appear here.</p>
                                <a href="catalog.php">Browse products</a>
                            </div>

                        <?php endif; ?>

                    </div>

                    <!-- RIGHT COLUMN -->

                    <div class="right-column">

                        <!-- QUICK ACTION -->

                        <div class="quick-action">

                            <div class="quick-action-content">

                                <span class="quick-label">QUICK ACTION</span>

                                <h2>
                                    Running low on<br>
                                    water?
                                </h2>

                                <p>
                                    Place a new order in less than a minute.
                                </p>

                                <a href="place_order.php">
                                    ＋ &nbsp;Order Now
                                </a>

                            </div>

                            <div class="bottles">
                                <span></span>
                                <span></span>
                                <span></span>
                            </div>

                        </div>

                        <!-- ORDER UPDATES -->

                        <div class="panel order-updates">

                            <div class="panel-heading">

                                <div>
                                    <h2>Order Updates</h2>
                                    <p>Latest activity</p>
                                </div>

                                <span class="update-count">
                                    <?= count($orders) ?>
                                </span>

                            </div>

                            <?php if (count($orders) > 0): ?>

                                <?php foreach (array_slice($orders, 0, 2) as $order): ?>

                                    <div class="update-item">

                                        <div class="update-icon <?= escapeOutput(getStatusClass($order['OrderStatus'])) ?>">
                                            <?= strtolower($order['OrderStatus']) === 'delivered' ? '✓' : '◷' ?>
                                        </div>

                                        <div>
                                            <strong>
                                                Order <?= escapeOutput($order['OrderStatus']) ?>
                                            </strong>

                                            <p>
                                                Order #<?= escapeOutput($order['OrderID']) ?>
                                                · <?= escapeOutput(displayDate($order['OrderDate'])) ?>
                                            </p>
                                        </div>

                                    </div>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <p class="no-updates">
                                    No recent updates yet.
                                </p>

                            <?php endif; ?>

                        </div>

                    </div>

                </section>

            </div>

        </main>

    </div>

    <!-- FLOATING CHAT BUTTON -->

    <a href="support.php"
        class="floating-support"
        title="Customer Support"
        aria-label="Customer Support">

        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.8"
            stroke-linecap="round"
            stroke-linejoin="round">

            <path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8
            8.5 8.5 0 0 1-7.6 4.7
            8.4 8.4 0 0 1-3.8-.9L3 21
            l1.9-5.7a8.4 8.4 0 0 1-.9-3.8
            A8.5 8.5 0 0 1 8.7 3.9
            a8.4 8.4 0 0 1 3.8-.9h.5
            a8.5 8.5 0 0 1 8 8v.5z" />

        </svg>

    </a>

    <!-- JAVASCRIPT -->

    <script>
        document.addEventListener("DOMContentLoaded", function() {

            const avatar = document.getElementById("profileAvatar");
            const dropdown = document.getElementById("dropdownMenu");

            // Profile dropdown

            if (avatar && dropdown) {

                avatar.addEventListener("click", function(event) {

                    event.stopPropagation();

                    dropdown.classList.toggle("show");

                });

                document.addEventListener("click", function(event) {

                    if (!event.target.closest(".profile-dropdown")) {
                        dropdown.classList.remove("show");
                    }

                });

            }

        });
    </script>

</body>

</html>