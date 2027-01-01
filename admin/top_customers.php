<?php
session_start();

/* DATABASE CONNECTION */
require_once '../db_connect.php';

/* ADMIN LOGIN CHECK */
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'admin'
) {
    header("Location: ../login.php");
    exit();
}

$adminName = $_SESSION['user_name'] ?? 'AquaTrack Admin';

/* CUSTOMER DATA */
$customers = [
    [
        'name' => 'muhammad aiman',
        'initial' => 'MA',
        'orders' => 2,
        'cartons' => 25,
        'amount' => 850.00
    ],
    [
        'name' => 'Raj Kumar',
        'initial' => 'RK',
        'orders' => 1,
        'cartons' => 32,
        'amount' => 720.00
    ],
    [
        'name' => 'Lim Wei Jian',
        'initial' => 'LW',
        'orders' => 1,
        'cartons' => 24,
        'amount' => 560.00
    ]
];

/* SORT CUSTOMER BY TOTAL ORDERS */
usort($customers, function ($a, $b) {
    return $b['orders'] <=> $a['orders'];
});

/* GET TOP 3 CUSTOMERS */
$customers = array_slice($customers, 0, 3);

/* MAXIMUM ORDERS FOR BAR CHART */
$maxOrders = max(
    array_column($customers, 'orders')
);

$maxOrders = max(1, $maxOrders);

/* TOTAL CUSTOMER STATISTICS */
$totalOrders = array_sum(
    array_column($customers, 'orders')
);

$totalCartons = array_sum(
    array_column($customers, 'cartons')
);

$totalPurchase = array_sum(
    array_column($customers, 'amount')
);

/* RANKING COLOURS */
function getRankClass($rank)
{
    if ($rank == 1) {
        return 'gold';
    }

    if ($rank == 2) {
        return 'silver';
    }

    return 'bronze';
}

/* SAFE OUTPUT */
function e($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>AquaTrack | Top Customers</title>

    <style>
        /* GENERAL */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            background: #f1f7fa;
            color: #173e56;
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
            height: 100vh;
            min-height: 100vh;
            background: #073451;
            color: white;
            padding: 22px 15px;
            display: flex;
            flex-direction: column;
            position: sticky;
            top: 0;
            flex-shrink: 0;
        }

        /* LOGO */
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

        /* SIDEBAR LABEL */
        .sidebar-label {
            color: #8bb9ce;
            font-size: 8px;
            letter-spacing: 1px;
            margin: 0 0 13px 5px;
        }

        /* SIDEBAR NAVIGATION */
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
            transition: .2s;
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

        /* SIDEBAR BOTTOM */
        .sidebar-bottom {
            margin-top: auto;
            padding-top: 14px;
            width: 100%;
        }

        .support-card {
            background: #104765;
            border-radius: 9px;
            padding: 12px;
            margin-bottom: 15px;
        }

        .support-icon {
            color: #91def5;
            font-size: 14px;
            margin-bottom: 8px;
        }

        .support-card h4 {
            font-size: 9px;
            margin-bottom: 5px;
        }

        .support-card p {
            font-size: 8px;
            color: #b7d1df;
            line-height: 1.5;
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
            padding: 8px 6px;
        }

        .logout-link:hover {
            background: #124d70;
            border-radius: 7px;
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

        .topbar-search {
            display: flex;
            align-items: center;
            gap: 9px;
            color: #91a4af;
        }

        .topbar-search input {
            width: 200px;
            border: none;
            outline: none;
            font-size: 10px;
        }

        .topbar-right {
            display: flex;
            align-items: center;
            gap: 17px;
        }

        /* NOTIFICATION */
        .notification-wrapper {
            position: relative;
        }

        .notification-button {
            border: none;
            background: transparent;
            color: #8299a7;
            cursor: pointer;
            position: relative;
            padding: 5px;
        }

        .notification-button svg {
            width: 20px;
            height: 20px;
        }

        .notification-dot {
            position: absolute;
            top: 3px;
            right: 2px;
            width: 8px;
            height: 8px;
            background: #078dcc;
            border-radius: 50%;
            border: 1px solid white;
        }

        .notification-dropdown {
            display: none;
            position: absolute;
            top: 39px;
            right: -15px;
            width: 425px;
            max-width: calc(100vw - 35px);
            background: white;
            border: 1px solid #e7eef2;
            border-radius: 12px;
            box-shadow: 0 8px 30px rgba(30, 60, 80, .12);
            z-index: 999;
            overflow: hidden;
        }

        .notification-dropdown.show {
            display: block;
        }

        .notification-header {
            height: 60px;
            padding: 0 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid #edf1f3;
        }

        .notification-header strong {
            font-size: 16px;
        }

        .notification-header button {
            border: none;
            background: transparent;
            color: #078dcc;
            font-size: 11px;
            cursor: pointer;
        }

        .notification-item {
            min-height: 92px;
            padding: 18px 20px;
            display: flex;
            align-items: flex-start;
            gap: 14px;
            border-bottom: 1px solid #edf1f3;
        }

        .notification-circle {
            width: 46px;
            height: 46px;
            min-width: 46px;
            background: #e5f6fb;
            color: #078dcc;
            border-radius: 50%;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 23px;
        }

        .notification-content {
            flex: 1;
            padding-top: 3px;
        }

        .notification-content strong {
            font-size: 13px;
        }

        .notification-content p {
            font-size: 12px;
            color: #8299a7;
            margin-top: 7px;
        }

        .notification-content small {
            display: block;
            font-size: 10px;
            color: #a0adb4;
            margin-top: 7px;
        }

        .unread-dot {
            width: 7px;
            height: 7px;
            background: #078dcc;
            border-radius: 50%;
            margin-top: 8px;
        }

        .notification-item.read {
            opacity: .65;
        }

        .notification-item.read .unread-dot {
            display: none;
        }

        .notification-footer {
            padding: 13px 20px;
            text-align: center;
            background: #fafcfd;
            color: #91a4af;
            font-size: 10px;
        }

        /* ADMIN PROFILE */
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
            font-size: 21px;
            font-weight: 500;
            margin-bottom: 7px;
        }

        .page-header p {
            font-size: 10px;
            color: #8299a7;
        }

        /* LEADERBOARD CARD */
        .leaderboard-card {
            background: white;
            border: 1px solid #e4edf1;
            border-radius: 14px;
            padding: 22px;
            width: 100%;
            max-width: 750px;
            margin: 0 auto;
            box-shadow: 0 5px 20px rgba(30, 60, 80, .035);
        }

        .leaderboard-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .leaderboard-header h2 {
            font-size: 14px;
            font-weight: 500;
            margin-bottom: 5px;
        }

        .leaderboard-header p {
            font-size: 9px;
            color: #91a4af;
        }

        .top-badge {
            background: #e5f6fb;
            color: #078dcc;
            padding: 7px 12px;
            border-radius: 15px;
            font-size: 8px;
        }

        /* CUSTOMER RANKING */
        .customer-list {
            display: flex;
            flex-direction: column;
            gap: 9px;
            margin-bottom: 22px;
        }

        .customer-rank {
            display: flex;
            align-items: center;
            min-height: 49px;
            padding: 8px 12px;
            border: 1px solid #edf0f2;
            border-radius: 9px;
            gap: 12px;
            background: white;
        }

        .customer-rank.first {
            background: #fffdf3;
            border-color: #eee7c6;
        }

        .rank-number {
            width: 20px;
            height: 20px;
            min-width: 20px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 9px;
            font-weight: bold;
        }

        .gold {
            background: #f8df8c;
            color: #94700b;
        }

        .silver {
            background: #e7ebee;
            color: #667985;
        }

        .bronze {
            background: #eac09b;
            color: #98602d;
        }

        .customer-avatar {
            width: 30px;
            height: 30px;
            min-width: 30px;
            background: #e3f5fa;
            color: #1687a8;
            border-radius: 7px;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 9px;
            font-weight: bold;
        }

        .customer-details {
            flex: 1;
            min-width: 0;
        }

        .customer-details strong {
            display: block;
            font-size: 9px;
            color: #263d4a;
            margin-bottom: 4px;
        }

        .customer-details span {
            display: block;
            font-size: 7px;
            color: #9ba9af;
        }

        .order-count {
            font-size: 9px;
            color: #263d4a;
            white-space: nowrap;
        }

        /* BAR CHART */
        .chart-section {
            margin: 5px 0 24px;
        }

        .bar-row {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 8px;
        }

        .bar-name {
            width: 54px;
            min-width: 54px;
            font-size: 8px;
            color: #8799a2;
        }

        .bar-track {
            flex: 1;
            height: 6px;
            background: #edf0f1;
            border-radius: 10px;
            overflow: hidden;
        }

        .bar-fill {
            height: 100%;
            background: #168eb4;
            border-radius: 10px;
            transition: width .5s ease;
        }

        .bar-number {
            width: 12px;
            text-align: right;
            font-size: 8px;
            color: #607580;
        }

        /* TABLE */
        .customer-table {
            width: 100%;
            border-collapse: collapse;
        }

        .customer-table th {
            text-align: left;
            font-size: 7px;
            color: #8999a0;
            font-weight: 500;
            padding: 13px 7px;
            border-bottom: 1px solid #edf0f2;
            white-space: nowrap;
        }

        .customer-table td {
            padding: 15px 7px;
            font-size: 9px;
            color: #304650;
            border-bottom: 1px solid #edf0f2;
        }

        .customer-table tr:last-child td {
            border-bottom: none;
        }

        .table-rank {
            width: 20px;
            height: 20px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            font-size: 8px;
        }

        .table-name {
            font-weight: bold;
        }

        .table-amount {
            white-space: nowrap;
        }

        /* RESPONSIVE */
        @media (max-width: 900px) {

            .content {
                padding: 20px 15px;
            }

        }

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
            .support-card,
            .logout-link {
                display: none;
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

            .leaderboard-card {
                padding: 15px;
            }

            .notification-dropdown {
                width: min(425px, calc(100vw - 85px));
                right: -65px;
            }

        }

        @media (max-width: 450px) {

            .customer-table th {
                font-size: 6px;
                padding: 10px 4px;
            }

            .customer-table td {
                font-size: 8px;
                padding: 12px 4px;
            }

            .customer-rank {
                gap: 7px;
                padding: 8px;
            }

            .leaderboard-header h2 {
                font-size: 12px;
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

                <a href="manage_orders.php">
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

                <a href="top_customers.php" class="active">
                    <span class="nav-icon">♙</span>
                    <span>Top Customers</span>
                </a>

            </nav>

            <div class="sidebar-bottom">

                <div class="support-card">

                    <div class="support-icon">▣</div>

                    <h4>Need assistance?</h4>

                    <p>Our support team is here.</p>

                    <a href="support.php">Get help →</a>

                </div>

                <a href="../logout.php" class="logout-link"
                    onclick="return confirm('Are you sure you want to log out?')">
                    ↪ &nbsp; Logout
                </a>

            </div>

        </aside>

        <!-- MAIN CONTENT -->
        <main class="main-content">

            <!-- TOPBAR -->
            <header class="topbar">

                <div class="topbar-search">

                    <span>⌕</span>

                    <input type="text"
                        id="searchInput"
                        placeholder="Search page...">

                </div>

                <div class="topbar-right">

                    <!-- NOTIFICATION BELL -->
                    <div class="notification-wrapper">

                        <button type="button"
                            class="notification-button"
                            id="notificationButton"
                            title="Notifications">

                            <svg viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.8"
                                stroke-linecap="round"
                                stroke-linejoin="round">

                                <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"></path>

                                <path d="M10 21h4"></path>

                            </svg>

                            <span class="notification-dot"
                                id="notificationDot"></span>

                        </button>

                        <!-- NOTIFICATION DROPDOWN -->
                        <div class="notification-dropdown"
                            id="notificationDropdown">

                            <div class="notification-header">

                                <strong>Notifications</strong>

                                <button type="button"
                                    id="markAllRead">

                                    Mark all as read

                                </button>

                            </div>

                            <div class="notification-item unread">

                                <div class="notification-circle">
                                    ✓
                                </div>

                                <div class="notification-content">

                                    <strong>Customer insights</strong>

                                    <p>
                                        Top customer ranking is available.
                                    </p>

                                    <small>Recent update</small>

                                </div>

                                <span class="unread-dot"></span>

                            </div>

                            <div class="notification-item unread">

                                <div class="notification-circle">
                                    !
                                </div>

                                <div class="notification-content">

                                    <strong>Order updates</strong>

                                    <p>
                                        Check your latest order records.
                                    </p>

                                    <small>Recent update</small>

                                </div>

                                <span class="unread-dot"></span>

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

                <!-- PAGE TITLE -->
                <section class="page-header">

                    <p class="eyebrow">
                        CUSTOMER INSIGHTS
                    </p>

                    <h1>Top 3 Customers</h1>

                    <p>
                        Recognizing customers with the highest number of orders placed.
                    </p>

                </section>

                <!-- CUSTOMER LEADERBOARD -->
                <section class="leaderboard-card">

                    <!-- LEADERBOARD HEADER -->
                    <div class="leaderboard-header">

                        <div>

                            <h2>Customer Leaderboard</h2>

                            <p>
                                Ranked by total orders · May 2025
                            </p>

                        </div>

                        <span class="top-badge">
                            Top 3 Customers
                        </span>

                    </div>

                    <!-- CUSTOMER RANKING LIST -->
                    <div class="customer-list">

                        <?php foreach ($customers as $index => $customer): ?>

                            <?php

                            $rank = $index + 1;

                            $rankClass = getRankClass($rank);

                            ?>

                            <div class="customer-rank <?= $rank == 1 ? 'first' : '' ?>">

                                <!-- RANK NUMBER -->
                                <div class="rank-number <?= $rankClass ?>">

                                    <?= $rank ?>

                                </div>

                                <!-- CUSTOMER INITIAL -->
                                <div class="customer-avatar">

                                    <?= e($customer['initial']) ?>

                                </div>

                                <!-- CUSTOMER INFORMATION -->
                                <div class="customer-details">

                                    <strong>

                                        <?= e($customer['name']) ?>

                                    </strong>

                                    <span>
                                        Customer account
                                    </span>

                                </div>

                                <!-- TOTAL ORDERS -->
                                <div class="order-count">

                                    <?= $customer['orders'] ?> orders

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                    <!-- CUSTOMER ORDER BAR CHART -->
                    <div class="chart-section">

                        <?php foreach ($customers as $customer): ?>

                            <?php

                            $percentage =
                                ($customer['orders'] / $maxOrders) * 100;

                            ?>

                            <div class="bar-row">

                                <span class="bar-name">

                                    <?= e(explode(' ', $customer['name'])[0]) ?>

                                </span>

                                <div class="bar-track">

                                    <div class="bar-fill"

                                        style="width: <?= $percentage ?>%;">

                                    </div>

                                </div>

                                <span class="bar-number">

                                    <?= $customer['orders'] ?>

                                </span>

                            </div>

                        <?php endforeach; ?>

                    </div>

                    <!-- CUSTOMER DETAILS TABLE -->
                    <div style="overflow-x:auto;">

                        <table class="customer-table">

                            <thead>

                                <tr>

                                    <th>RANK</th>

                                    <th>CUSTOMER NAME</th>

                                    <th>TOTAL ORDERS</th>

                                    <th>CARTONS PURCHASED</th>

                                    <th>TOTAL PURCHASE AMOUNT</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($customers as $index => $customer): ?>

                                    <?php

                                    $rank = $index + 1;

                                    ?>

                                    <tr>

                                        <!-- RANK -->
                                        <td>

                                            <span class="table-rank <?= getRankClass($rank) ?>">

                                                <?= $rank ?>

                                            </span>

                                        </td>

                                        <!-- CUSTOMER NAME -->
                                        <td class="table-name">

                                            <?= e($customer['name']) ?>

                                        </td>

                                        <!-- TOTAL ORDERS -->
                                        <td>

                                            <?= number_format($customer['orders']) ?>

                                        </td>

                                        <!-- CARTONS PURCHASED -->
                                        <td>

                                            <?= number_format($customer['cartons']) ?>

                                        </td>

                                        <!-- PURCHASE AMOUNT -->
                                        <td class="table-amount">

                                            RM <?= number_format(
                                                    $customer['amount'],
                                                    2
                                                ) ?>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                </section>

            </div>

        </main>

    </div>

    <!-- JAVASCRIPT -->
    <script>
        /* NOTIFICATION ELEMENTS */

        const notificationButton =
            document.getElementById('notificationButton');

        const notificationDropdown =
            document.getElementById('notificationDropdown');

        const notificationDot =
            document.getElementById('notificationDot');

        const markAllRead =
            document.getElementById('markAllRead');

        /* OPEN AND CLOSE NOTIFICATION */

        notificationButton.addEventListener('click', function(event) {

            event.stopPropagation();

            notificationDropdown.classList.toggle('show');

        });

        /* CLOSE NOTIFICATION WHEN CLICK OUTSIDE */

        document.addEventListener('click', function(event) {

            if (
                !notificationDropdown.contains(event.target) &&
                !notificationButton.contains(event.target)
            ) {

                notificationDropdown.classList.remove('show');

            }

        });

        /* MARK ALL NOTIFICATIONS AS READ */

        markAllRead.addEventListener('click', function() {

            document.querySelectorAll('.notification-item').forEach(function(item) {

                item.classList.remove('unread');

                item.classList.add('read');

            });

            notificationDot.style.display = 'none';

        });

        /* SEARCH CUSTOMER TABLE */

        const searchInput =
            document.getElementById('searchInput');

        searchInput.addEventListener('input', function() {

            const searchValue = this.value.toLowerCase();

            document.querySelectorAll('.customer-table tbody tr').forEach(function(row) {

                row.style.display =

                    row.textContent.toLowerCase().includes(searchValue)

                    ?

                    ''

                    :

                    'none';

            });

        });
    </script>

</body>

</html>