<?php
session_start();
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

$adminID = (int)$_SESSION['user_id'];
$adminName = $_SESSION['user_name'] ?? 'AquaTrack Admin';

/* SAFE OUTPUT */
function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* GET TOP 3 CUSTOMERS */
$customers = [];
$databaseError = '';

$sql = "
    SELECT
        c.CustomerID,
        c.Fullname,
        COUNT(DISTINCT o.OrderID) AS TotalOrders,
        COALESCE(SUM(od.Quantity), 0) AS TotalCartons,
        COALESCE(SUM(o.TotalAmount), 0) AS TotalPurchase
    FROM customer c
    INNER JOIN `order` o
        ON c.CustomerID = o.CustomerID
    LEFT JOIN order_details od
        ON o.OrderID = od.OrderID
    GROUP BY c.CustomerID, c.Fullname
    ORDER BY TotalOrders DESC, TotalPurchase DESC
    LIMIT 3
";

$result = $conn->query($sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $customers[] = $row;
    }
} else {
    $databaseError = $conn->error;
}

/* STATISTICS */
$totalOrders = 0;
$totalCartons = 0;
$totalPurchase = 0;
$maxOrders = 1;

foreach ($customers as $customer) {
    $totalOrders += (int)$customer['TotalOrders'];
    $totalCartons += (int)$customer['TotalCartons'];
    $totalPurchase += (float)$customer['TotalPurchase'];

    $maxOrders = max($maxOrders, (int)$customer['TotalOrders']);
}

/* RANK COLOUR */
function getRankClass($rank)
{
    if ($rank === 1) return 'gold';
    if ($rank === 2) return 'silver';
    return 'bronze';
}

/* ADMIN INITIAL */
$adminInitial = strtoupper(substr($adminName, 0, 2));

/* NOTIFICATIONS */
$notifications = [];

$pendingCount = 0;
$transitCount = 0;

$pendingResult = $conn->query("
    SELECT COUNT(*) AS total
    FROM `order`
    WHERE LOWER(TRIM(OrderStatus)) = 'pending'
");

if ($pendingResult) {
    $pendingCount = (int)$pendingResult->fetch_assoc()['total'];
}

$transitResult = $conn->query("
    SELECT COUNT(*) AS total
    FROM `order`
    WHERE LOWER(TRIM(OrderStatus))
    IN ('in transit', 'transit', 'out for delivery', 'shipped')
");

if ($transitResult) {
    $transitCount = (int)$transitResult->fetch_assoc()['total'];
}

$stockResult = $conn->query("
    SELECT ProductName, StockQuantity
    FROM product
    WHERE StockQuantity <= 50
    ORDER BY StockQuantity ASC
    LIMIT 5
");

if ($transitCount > 0) {
    $notifications[] = [
        'id' => 'delivery',
        'title' => 'Delivery Updates',
        'message' => $transitCount . ' order(s) currently in transit.',
        'icon' => '↗'
    ];
}

if ($pendingCount > 0) {
    $notifications[] = [
        'id' => 'pending',
        'title' => 'Pending Orders',
        'message' => $pendingCount . ' order(s) waiting for processing.',
        'icon' => '!'
    ];
}

if ($stockResult) {
    while ($row = $stockResult->fetch_assoc()) {
        $notifications[] = [
            'id' => 'stock_' . md5($row['ProductName']),
            'title' => 'Low Stock Alert',
            'message' => $row['ProductName'] .
                ' has only ' . $row['StockQuantity'] . ' cartons left.',
            'icon' => '!'
        ];
    }
}

$notificationCount = count($notifications);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>AquaTrack | Top Customers</title>

<style>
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
    position: sticky;
    top: 0;
    height: 100vh;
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

.sidebar-bottom {
    margin-top: auto;
    width: 100%;
    transform: translateY(-15px);
    padding-bottom: 20px;
}

.logout-link {
    display: block;
    color: #c8dce6;
    font-size: 12px;
    padding: 8px 6px;
}

.logout-link:hover {
    background: #124d70;
    border-radius: 7px;
}

/* MAIN */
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
    position: relative;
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

.search-suggestions {
    display: none;
    position: absolute;
    top: calc(100% + 16px);
    left: 0;
    width: 280px;
    max-width: calc(100vw - 30px);
    background: white;
    border: 1px solid #e4edf1;
    border-radius: 10px;
    box-shadow: 0 8px 25px rgba(30,60,80,.12);
    z-index: 1500;
    overflow: hidden;
}

.search-suggestions.show {
    display: block;
}

.search-suggestions a {
    display: block;
    padding: 11px 13px;
    color: #17384e;
    font-size: 11px;
}

.search-suggestions a:hover,
.search-suggestions a.selected {
    background: #eaf6fb;
    color: #078dcc;
}

.topbar-right {
    display: flex;
    align-items: center;
    gap: 17px;
}

/* NOTIFICATIONS */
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
    width: 380px;
    max-width: calc(100vw - 30px);
    background: white;
    border: 1px solid #e7eef2;
    border-radius: 12px;
    box-shadow: 0 8px 30px rgba(30,60,80,.12);
    z-index: 1000;
    overflow: hidden;
}

.notification-dropdown.show {
    display: block;
}

.notification-header {
    min-height: 55px;
    padding: 0 16px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    border-bottom: 1px solid #edf1f3;
}

.notification-header strong {
    font-size: 13px;
}

.notification-header button {
    border: none;
    background: transparent;
    color: #078dcc;
    font-size: 10px;
    cursor: pointer;
}

.notification-header button:hover {
    text-decoration: underline;
}

.notification-item {
    padding: 13px 15px;
    display: flex;
    align-items: flex-start;
    gap: 11px;
    border-bottom: 1px solid #edf1f3;
    cursor: pointer;
    transition: background .2s;
}

.notification-item:hover {
    background: #f7fbfd;
}

.notification-circle {
    width: 34px;
    height: 34px;
    min-width: 34px;
    background: #e5f6fb;
    color: #078dcc;
    border-radius: 50%;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 15px;
}

.notification-content {
    flex: 1;
    min-width: 0;
}

.notification-content strong {
    font-size: 11px;
}

.notification-content p {
    font-size: 10px;
    color: #8299a7;
    margin-top: 5px;
    line-height: 1.5;
}

.notification-item.read {
    opacity: .55;
}

.unread-dot {
    width: 7px;
    height: 7px;
    min-width: 7px;
    background: #078dcc;
    border-radius: 50%;
    margin-top: 5px;
}

.notification-item.read .unread-dot {
    display: none;
}

.notification-footer {
    padding: 12px;
    text-align: center;
    background: #fafcfd;
    color: #91a4af;
    font-size: 9px;
}

.notification-empty {
    padding: 25px 15px;
    text-align: center;
}

.notification-empty .notification-circle {
    margin: 0 auto 10px;
}

.notification-empty strong {
    font-size: 11px;
}

.notification-empty p {
    color: #8299a7;
    font-size: 10px;
    margin-top: 5px;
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

/* CONTENT */
.content {
    padding: 25px 28px;
    max-width: 1400px;
    margin: auto;
}

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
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

/* LEADERBOARD */
.leaderboard-card {
    background: white;
    border: 1px solid #e4edf1;
    border-radius: 12px;
    padding: 22px;
    width: 100%;
    max-width: 850px;
    margin: 0 auto;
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
    width: 24px;
    height: 24px;
    min-width: 24px;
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
    width: 32px;
    height: 32px;
    min-width: 32px;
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
    font-size: 10px;
    color: #263d4a;
    margin-bottom: 4px;
}

.customer-details span {
    display: block;
    font-size: 8px;
    color: #9ba9af;
}

.order-count {
    font-size: 10px;
    color: #263d4a;
    white-space: nowrap;
}

/* CHART */
.chart-section {
    margin: 5px 0 24px;
}

.bar-row {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 10px;
}

.bar-name {
    width: 90px;
    min-width: 90px;
    font-size: 9px;
    color: #8799a2;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.bar-track {
    flex: 1;
    height: 7px;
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
    width: 25px;
    text-align: right;
    font-size: 9px;
    color: #607580;
}

/* TABLE */
.table-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 12px;
    gap: 10px;
}

.table-heading h3 {
    font-size: 12px;
    font-weight: 500;
}

.table-search {
    width: 190px;
    padding: 9px 11px;
    border: 1px solid #e4edf1;
    border-radius: 7px;
    outline: none;
    font-size: 10px;
}

.table-search:focus {
    border-color: #078dcc;
}

.table-wrapper {
    width: 100%;
    overflow-x: auto;
}

.customer-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 600px;
}

.customer-table th {
    text-align: left;
    font-size: 8px;
    color: #8999a0;
    font-weight: 500;
    padding: 13px 8px;
    border-bottom: 1px solid #edf0f2;
    white-space: nowrap;
}

.customer-table td {
    padding: 15px 8px;
    font-size: 10px;
    color: #304650;
    border-bottom: 1px solid #edf0f2;
}

.customer-table tr:last-child td {
    border-bottom: none;
}

.table-rank {
    width: 22px;
    height: 22px;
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

.empty-state {
    text-align: center;
    padding: 30px 10px;
    color: #8299a7;
    font-size: 11px;
}

.database-error {
    background: #fff1f0;
    color: #b42318;
    border: 1px solid #f5c2c0;
    border-radius: 8px;
    padding: 12px;
    font-size: 11px;
    margin-bottom: 15px;
}

/* RESPONSIVE */
@media (max-width: 950px) {
    .content {
        padding: 20px 15px;
    }
}

@media (max-width: 600px) {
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
        padding: 15px;
    }

    .leaderboard-card {
        padding: 15px;
    }

    .notification-dropdown {
        width: min(380px, calc(100vw - 85px));
        right: -65px;
    }
}

@media (max-width: 450px) {
    .table-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .table-search {
        width: 100%;
    }

    .leaderboard-header h2 {
        font-size: 12px;
    }

    .top-badge {
        padding: 6px 8px;
        font-size: 7px;
    }

    .customer-rank {
        gap: 7px;
        padding: 8px;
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

        <nav id="sidebarMenu">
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
                <input type="text"
                       id="pageSearch"
                       placeholder="Search page..."
                       autocomplete="off">

                <div class="search-suggestions" id="searchSuggestions"></div>
            </div>

            <div class="topbar-right">

                <!-- NOTIFICATIONS -->
                <div class="notification-wrapper">

                    <button type="button"
                            class="notification-button"
                            id="notificationButton"
                            title="Notifications"
                            aria-label="Open notifications">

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
                              id="notificationDot"
                              style="<?= $notificationCount > 0 ? '' : 'display:none;' ?>">
                        </span>

                    </button>

                    <div class="notification-dropdown"
                         id="notificationDropdown">

                        <div class="notification-header">
                            <strong>Notifications</strong>

                            <button type="button" id="markAllRead">
                                Mark all as read
                            </button>
                        </div>

                        <div id="notificationList">

                            <?php if (empty($notifications)): ?>

                                <div class="notification-empty">
                                    <div class="notification-circle">✓</div>
                                    <strong>All caught up</strong>
                                    <p>No new notifications.</p>
                                </div>

                            <?php else: ?>

                                <?php foreach ($notifications as $notification): ?>

                                    <div class="notification-item unread"
                                         data-notification="<?= e($notification['id']) ?>">

                                        <div class="notification-circle">
                                            <?= e($notification['icon']) ?>
                                        </div>

                                        <div class="notification-content">
                                            <strong>
                                                <?= e($notification['title']) ?>
                                            </strong>

                                            <p>
                                                <?= e($notification['message']) ?>
                                            </p>
                                        </div>

                                        <span class="unread-dot"></span>

                                    </div>

                                <?php endforeach; ?>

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
                        <?= e($adminInitial) ?>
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

            <section class="page-header">

                <div>
                    <p class="eyebrow">CUSTOMER INSIGHTS</p>
                    <h1>Top 3 Customers</h1>
                    <p>
                        Recognizing customers with the highest number of orders placed.
                    </p>
                </div>

            </section>

            <?php if ($databaseError !== ''): ?>

                <div class="database-error">
                    Unable to load customer records:
                    <?= e($databaseError) ?>
                </div>

            <?php endif; ?>

            <section class="leaderboard-card">

                <div class="leaderboard-header">

                    <div>
                        <h2>Customer Leaderboard</h2>
                        <p>Ranked by total orders · Live database records</p>
                    </div>

                    <span class="top-badge">Top 3 Customers</span>

                </div>

                <?php if (empty($customers)): ?>

                    <div class="empty-state">
                        No customer order records found in the database.
                    </div>

                <?php else: ?>

                    <!-- RANKING LIST -->
                    <div class="customer-list">

                        <?php foreach ($customers as $index => $customer): ?>

                            <?php
                            $rank = $index + 1;
                            $rankClass = getRankClass($rank);
                            $name = trim($customer['Fullname']);
                            $words = preg_split('/\s+/', $name);
                            $initial = '';

                            foreach (array_slice($words, 0, 2) as $word) {
                                $initial .= strtoupper(substr($word, 0, 1));
                            }
                            ?>

                            <div class="customer-rank <?= $rank === 1 ? 'first' : '' ?>">

                                <div class="rank-number <?= $rankClass ?>">
                                    <?= $rank ?>
                                </div>

                                <div class="customer-avatar">
                                    <?= e($initial) ?>
                                </div>

                                <div class="customer-details">
                                    <strong><?= e($name) ?></strong>
                                    <span>Customer account</span>
                                </div>

                                <div class="order-count">
                                    <?= number_format((int)$customer['TotalOrders']) ?>
                                    orders
                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                    <!-- BAR CHART -->
                    <div class="chart-section">

                        <?php foreach ($customers as $customer): ?>

                            <?php
                            $percentage =
                                ((int)$customer['TotalOrders'] / $maxOrders) * 100;
                            ?>

                            <div class="bar-row">

                                <span class="bar-name">
                                    <?= e($customer['Fullname']) ?>
                                </span>

                                <div class="bar-track">
                                    <div class="bar-fill"
                                         style="width: <?= $percentage ?>%;">
                                    </div>
                                </div>

                                <span class="bar-number">
                                    <?= (int)$customer['TotalOrders'] ?>
                                </span>

                            </div>

                        <?php endforeach; ?>

                    </div>

                    <!-- TABLE -->
                    <div class="table-heading">

                        <h3>Customer Purchase Details</h3>

                        <input type="text"
                               id="customerSearch"
                               class="table-search"
                               placeholder="Search customer...">

                    </div>

                    <div class="table-wrapper">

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

                            <tbody id="customerTableBody">

                                <?php foreach ($customers as $index => $customer): ?>

                                    <?php $rank = $index + 1; ?>

                                    <tr>

                                        <td>
                                            <span class="table-rank <?= getRankClass($rank) ?>">
                                                <?= $rank ?>
                                            </span>
                                        </td>

                                        <td class="table-name">
                                            <?= e($customer['Fullname']) ?>
                                        </td>

                                        <td>
                                            <?= number_format((int)$customer['TotalOrders']) ?>
                                        </td>

                                        <td>
                                            <?= number_format((int)$customer['TotalCartons']) ?>
                                        </td>

                                        <td class="table-amount">
                                            RM <?= number_format((float)$customer['TotalPurchase'], 2) ?>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                        <div class="empty-state"
                             id="noSearchResults"
                             style="display:none;">
                            No matching customer found.
                        </div>

                    </div>

                <?php endif; ?>

            </section>

        </div>

    </main>

</div>

<script>
/* PAGE SEARCH */
const pageSearch = document.getElementById('pageSearch');
const searchSuggestions = document.getElementById('searchSuggestions');
const sidebarLinks = [...document.querySelectorAll('#sidebarMenu a')];

let selectedSuggestion = -1;

pageSearch.addEventListener('input', function () {
    const value = this.value.toLowerCase().trim();

    searchSuggestions.innerHTML = '';
    selectedSuggestion = -1;

    if (!value) {
        searchSuggestions.classList.remove('show');
        return;
    }

    const matches = sidebarLinks.filter(link =>
        link.textContent.toLowerCase().includes(value)
    );

    if (matches.length === 0) {
        searchSuggestions.innerHTML =
            '<div style="padding:12px;font-size:10px;color:#8299a7;">No matching page found.</div>';
    } else {
        matches.forEach(link => {
            const suggestion = document.createElement('a');
            suggestion.href = link.href;
            suggestion.textContent = link.textContent.trim();
            searchSuggestions.appendChild(suggestion);
        });
    }

    searchSuggestions.classList.add('show');
});

pageSearch.addEventListener('keydown', function (event) {
    const suggestions = [...searchSuggestions.querySelectorAll('a')];

    if (event.key === 'ArrowDown') {
        event.preventDefault();
        selectedSuggestion = Math.min(
            selectedSuggestion + 1,
            suggestions.length - 1
        );
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        selectedSuggestion = Math.max(selectedSuggestion - 1, 0);
    } else if (event.key === 'Enter') {
        event.preventDefault();

        if (suggestions.length > 0) {
            const index = selectedSuggestion >= 0
                ? selectedSuggestion
                : 0;

            suggestions[index].click();
        }
    } else if (event.key === 'Escape') {
        searchSuggestions.classList.remove('show');
        return;
    }

    suggestions.forEach((item, index) => {
        item.classList.toggle(
            'selected',
            index === selectedSuggestion
        );
    });
});

document.addEventListener('click', function (event) {
    if (!event.target.closest('.topbar-search')) {
        searchSuggestions.classList.remove('show');
    }
});

/* NOTIFICATIONS */
const notificationButton =
    document.getElementById('notificationButton');

const notificationDropdown =
    document.getElementById('notificationDropdown');

const notificationDot =
    document.getElementById('notificationDot');

const markAllRead =
    document.getElementById('markAllRead');

const notificationItems = [
    ...document.querySelectorAll(
        '.notification-item[data-notification]'
    )
];

const notificationStorageKey =
    'aquatrack_notifications_admin_<?= $adminID ?>';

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

/* CHECK SAVED READ STATUS */
notificationItems.forEach(item => {
    const id = item.dataset.notification;

    if (readNotifications.includes(id)) {
        item.classList.remove('unread');
        item.classList.add('read');
    }
});

/* UPDATE NOTIFICATION DOT */
function updateNotificationStatus() {

    const unreadItems = document.querySelectorAll(
        '.notification-item.unread[data-notification]'
    );

    notificationDot.style.display =
        unreadItems.length > 0 ? 'block' : 'none';

    localStorage.setItem(
        notificationStorageKey,
        JSON.stringify(readNotifications)
    );
}

updateNotificationStatus();

/* OPEN AND CLOSE NOTIFICATION */
notificationButton.addEventListener('click', function (event) {
    event.stopPropagation();

    notificationDropdown.classList.toggle('show');
});

document.addEventListener('click', function (event) {
    if (
        !notificationDropdown.contains(event.target) &&
        !notificationButton.contains(event.target)
    ) {
        notificationDropdown.classList.remove('show');
    }
});

/* MARK INDIVIDUAL NOTIFICATION AS READ */
notificationItems.forEach(item => {

    item.addEventListener('click', function () {

        const id = this.dataset.notification;

        if (!readNotifications.includes(id)) {
            readNotifications.push(id);
        }

        this.classList.remove('unread');
        this.classList.add('read');

        updateNotificationStatus();
    });

});

/* MARK ALL NOTIFICATIONS AS READ */
markAllRead.addEventListener('click', function () {

    notificationItems.forEach(item => {

        const id = item.dataset.notification;

        if (!readNotifications.includes(id)) {
            readNotifications.push(id);
        }

        item.classList.remove('unread');
        item.classList.add('read');

    });

    updateNotificationStatus();

});

/* CUSTOMER TABLE SEARCH */
const customerSearch =
    document.getElementById('customerSearch');

const customerRows =
    document.querySelectorAll('#customerTableBody tr');

const noSearchResults =
    document.getElementById('noSearchResults');

if (customerSearch) {

    customerSearch.addEventListener('input', function () {

        const value = this.value.toLowerCase().trim();
        let visibleCount = 0;

        customerRows.forEach(row => {

            const match = row.textContent
                .toLowerCase()
                .includes(value);

            row.style.display = match ? '' : 'none';

            if (match) {
                visibleCount++;
            }

        });

        noSearchResults.style.display =
            visibleCount === 0 ? 'block' : 'none';

    });

}
</script>

</body>
</html>