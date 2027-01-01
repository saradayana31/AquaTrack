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

$customerID = $_SESSION['user_id'];
$customerName = $_SESSION['user_name'] ?? 'Customer';
$initials = strtoupper(substr($customerName, 0, 2));

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Search Order ID
$searchOrderID = trim($_GET['order_id'] ?? '');

$order = null;
$errorMessage = '';

$sql = "
    SELECT
        o.OrderID,
        o.OrderDate,
        o.TotalAmount,
        o.OrderStatus,
        o.DeliveryMethod,
        o.DeliveryCharge,
        c.DeliveryAddress,
        COALESCE(SUM(od.Quantity), 0) AS TotalCartons,
        GROUP_CONCAT(
            DISTINCT CONCAT(p.BottleSize, 'ml x ', od.Quantity)
            SEPARATOR ', '
        ) AS ProductDetails
    FROM `order` o
    LEFT JOIN customer c ON o.CustomerID = c.CustomerID
    LEFT JOIN order_details od ON o.OrderID = od.OrderID
    LEFT JOIN product p ON od.ProductID = p.ProductID
    WHERE o.CustomerID = ?
    AND (
        ? = ''
        OR CAST(o.OrderID AS CHAR) LIKE CONCAT('%', ?, '%')
    )
    GROUP BY
        o.OrderID,
        o.OrderDate,
        o.TotalAmount,
        o.OrderStatus,
        o.DeliveryMethod,
        o.DeliveryCharge,
        c.DeliveryAddress
    ORDER BY o.OrderDate DESC
    LIMIT 1
";

$stmt = $conn->prepare($sql);

if ($stmt) {
    $stmt->bind_param("iss", $customerID, $searchOrderID, $searchOrderID);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $order = $result->fetch_assoc();
    } elseif ($searchOrderID !== '') {
        $errorMessage = "No order found with this Order ID.";
    }

    $stmt->close();
}

// Determine delivery progress
$currentStep = -1;
$statusText = 'Unknown';
$statusClass = 'pending';

if ($order) {
    $status = strtolower(trim($order['OrderStatus']));

    if ($status === 'pending') {
        $currentStep = 0;
        $statusText = 'Pending';
        $statusClass = 'pending';
    } elseif ($status === 'processing') {
        $currentStep = 1;
        $statusText = 'Processing';
        $statusClass = 'processing';
    } elseif (in_array($status, [
        'in transit',
        'transit',
        'out for delivery',
        'shipped'
    ], true)) {
        $currentStep = 2;
        $statusText = 'In Transit';
        $statusClass = 'transit';
    } elseif (in_array($status, [
        'delivered',
        'completed'
    ], true)) {
        $currentStep = 3;
        $statusText = 'Delivered';
        $statusClass = 'delivered';
    } else {
        $statusText = ucfirst($status);
    }
}

$steps = [
    ['title' => 'Pending', 'description' => 'Order received'],
    ['title' => 'Processing', 'description' => 'Order prepared'],
    ['title' => 'In Transit', 'description' => 'On the way'],
    ['title' => 'Delivered', 'description' => 'Order delivered']
];
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AquaTrack | Track Order</title>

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
            width: 285px;
            min-width: 285px;
            min-height: 100vh;
            background: #073451;
            color: white;
            padding: 32px 23px;
            display: flex;
            flex-direction: column;
            flex-shrink: 0;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 14px;
            margin-bottom: 58px;
        }

        .logo-icon {
            width: 57px;
            height: 57px;
            background: #078dcc;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 30px;
        }

        .logo-text h2 {
            font-size: 16px;
            letter-spacing: 1px;
            color: white;
        }

        .logo-text h2 span {
            color: #38bdf0;
        }

        .logo-text p {
            font-size: 9px;
            letter-spacing: 1.5px;
            color: #b6d8e8;
            margin-top: 6px;
        }

        .sidebar-label {
            color: #8bb9ce;
            font-size: 11px;
            letter-spacing: 1.5px;
            margin: 0 0 22px 7px;
        }

        .sidebar nav {
            display: flex;
            flex-direction: column;
            gap: 7px;
        }

        .sidebar nav a {
            color: #d0e2eb;
            padding: 17px 15px;
            border-radius: 10px;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 16px;
            min-height: 58px;
        }

        .sidebar nav a:hover,
        .sidebar nav a.active {
            background: #124d70;
            color: white;
        }

        .sidebar nav a.active {
            border-left: 4px solid #18b9eb;
        }

        .nav-icon {
            width: 20px;
            text-align: center;
            font-size: 18px;
        }

        .sidebar-bottom {
            margin-top: auto;
        }

        .support-card {
            background: #104765;
            border-radius: 13px;
            padding: 18px;
            margin-bottom: 25px;
        }

        .support-icon {
            font-size: 19px;
            color: #91def5;
            margin-bottom: 14px;
        }

        .support-card h4 {
            font-size: 13px;
            margin-bottom: 7px;
            color: white;
        }

        .support-card p {
            font-size: 11px;
            color: #b7d1df;
            line-height: 1.5;
        }

        .support-card a {
            display: inline-block;
            color: #8dddf5;
            font-size: 11px;
            margin-top: 12px;
        }

        .logout-link {
            display: block;
            color: #c8dce6;
            font-size: 13px;
            padding: 6px;
        }

        /* MAIN CONTENT */
        .main-content {
            flex: 1;
            min-width: 0;
        }

        /* TOPBAR */
        .topbar {
            height: 70px;
            background: white;
            border-bottom: 1px solid #e7eef2;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 30px;
        }

        .search {
            display: flex;
            align-items: center;
            gap: 9px;
            color: #91a4af;
        }

        .search span {
            font-size: 20px;
        }

        .search input {
            border: none;
            outline: none;
            font-size: 12px;
            width: 200px;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .notification-button {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            border: none;
            background: transparent;
            color: #8299a7;
            cursor: pointer;
        }

        .notification-button:hover {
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
            gap: 10px;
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

        .dropdown-menu {
            display: none;
            position: absolute;
            right: 0;
            top: calc(100% + 9px);
            min-width: 145px;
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
            font-size: 11px;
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

        .page-heading {
            margin-bottom: 22px;
        }

        .eyebrow {
            color: #2886aa;
            font-size: 10px;
            font-weight: bold;
            letter-spacing: 1.4px;
            margin-bottom: 8px;
        }

        .page-heading h1 {
            font-size: 25px;
            color: #173e56;
            margin-bottom: 8px;
        }

        .page-heading p {
            color: #8299a7;
            font-size: 12px;
            line-height: 1.5;
        }

        /* SEARCH PANEL */
        .search-panel {
            background: white;
            border-radius: 12px;
            padding: 18px;
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 22px;
            box-shadow: 0 3px 14px rgba(28, 71, 96, .05);
        }

        .order-search {
            flex: 1;
            display: flex;
            align-items: center;
            gap: 10px;
            border: 1px solid #dce8ee;
            border-radius: 7px;
            padding: 0 12px;
            height: 42px;
        }

        .order-search span {
            color: #91a4af;
            font-size: 18px;
        }

        .order-search input {
            flex: 1;
            min-width: 0;
            border: none;
            outline: none;
            font-size: 12px;
            color: #35546a;
        }

        .status-filter {
            height: 42px;
            border: 1px solid #dce8ee;
            border-radius: 7px;
            padding: 0 12px;
            color: #587486;
            font-size: 11px;
            background: white;
        }

        .check-button {
            height: 42px;
            padding: 0 18px;
            background: #078dcc;
            border: none;
            border-radius: 7px;
            color: white;
            font-size: 11px;
            font-weight: bold;
            cursor: pointer;
        }

        .check-button:hover {
            background: #056f9f;
        }

        /* TRACKING CARD */
        .tracking-card {
            background: white;
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 3px 14px rgba(28, 71, 96, .05);
        }

        .tracking-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 15px;
            padding-bottom: 22px;
            border-bottom: 1px solid #edf2f5;
        }

        .order-reference {
            font-size: 10px;
            color: #078dcc;
            font-weight: bold;
            letter-spacing: 1px;
            margin-bottom: 8px;
        }

        .tracking-header h2 {
            font-size: 18px;
            color: #23485e;
            margin-bottom: 8px;
        }

        .last-update {
            color: #91a4af;
            font-size: 11px;
        }

        .status-badge {
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: bold;
            white-space: nowrap;
        }

        .status-badge.pending {
            background: #fff5df;
            color: #b77b12;
        }

        .status-badge.processing {
            background: #eaf4ff;
            color: #3979b8;
        }

        .status-badge.transit {
            background: #e7f7fd;
            color: #0787b9;
        }

        .status-badge.delivered {
            background: #e7f8ef;
            color: #258451;
        }

        /* DELIVERY TIMELINE */
        .timeline {
            position: relative;
            display: flex;
            justify-content: space-between;
            margin: 35px 15px 30px;
        }

        .timeline::before {
            content: "";
            position: absolute;
            top: 15px;
            left: 0;
            right: 0;
            height: 3px;
            background: #e5edf1;
        }

        .timeline-progress {
            position: absolute;
            top: 15px;
            left: 0;
            height: 3px;
            background: #078dcc;
            z-index: 1;
            transition: width .3s ease;
        }

        .timeline-step {
            position: relative;
            z-index: 2;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            width: 25%;
        }

        .step-circle {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: #edf2f5;
            color: #91a4af;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            margin-bottom: 10px;
            border: 3px solid white;
        }

        .timeline-step.completed .step-circle,
        .timeline-step.current .step-circle {
            background: #078dcc;
            color: white;
        }

        .timeline-step strong {
            font-size: 11px;
            color: #557184;
            margin-bottom: 5px;
        }

        .timeline-step.current strong {
            color: #078dcc;
        }

        .timeline-step span {
            font-size: 9px;
            color: #9aaab3;
        }

        /* ORDER DETAILS */
        .order-details {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            padding-top: 20px;
            border-top: 1px solid #edf2f5;
        }

        .detail-item {
            display: flex;
            align-items: flex-start;
            gap: 11px;
            padding: 13px;
            background: #f8fbfd;
            border-radius: 8px;
            min-width: 0;
        }

        .detail-icon {
            width: 30px;
            height: 30px;
            min-width: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #e8f6fc;
            color: #078dcc;
            border-radius: 8px;
            font-size: 14px;
        }

        .detail-item label {
            display: block;
            color: #91a4af;
            font-size: 10px;
            margin-bottom: 6px;
        }

        .detail-item strong {
            display: block;
            color: #35546a;
            font-size: 11px;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }

        /* EMPTY / ERROR MESSAGE */
        .message-card {
            background: white;
            border-radius: 12px;
            padding: 45px 20px;
            text-align: center;
            box-shadow: 0 3px 14px rgba(28, 71, 96, .05);
        }

        .message-card h2 {
            font-size: 17px;
            color: #35546a;
            margin-bottom: 9px;
        }

        .message-card p {
            font-size: 11px;
            color: #91a4af;
            margin-bottom: 18px;
        }

        .message-card a {
            display: inline-block;
            padding: 10px 16px;
            background: #078dcc;
            color: white;
            border-radius: 7px;
            font-size: 11px;
        }

        /* CHAT BUTTON */
        .chat-button {
            position: fixed;
            right: 25px;
            bottom: 22px;
            width: 42px;
            height: 42px;
            border-radius: 12px;
            background: #078dcc;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 13px rgba(7, 141, 204, .25);
            z-index: 999;
            transition: .2s;
        }

        .chat-button:hover {
            background: #056f9f;
            transform: translateY(-2px);
        }

        .chat-button svg {
            width: 21px;
            height: 21px;
        }

        /* RESPONSIVE */
        @media (max-width: 900px) {
            .sidebar {
                width: 220px;
                min-width: 220px;
            }

            .content {
                padding: 20px;
            }

            .search-panel {
                flex-wrap: wrap;
            }

            .order-search {
                flex-basis: 100%;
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
            .support-card,
            .logout-link span {
                display: none;
            }

            .sidebar nav a {
                justify-content: center;
                padding: 12px 5px;
            }

            .topbar {
                padding: 0 12px;
            }

            .search input {
                width: 100px;
            }

            .profile-details {
                display: none;
            }

            .content {
                padding: 15px;
            }

            .search-panel {
                flex-direction: column;
                align-items: stretch;
            }

            .order-search {
                flex-basis: auto;
                width: 100%;
            }

            .status-filter,
            .check-button {
                width: 100%;
            }

            .tracking-card {
                padding: 17px;
            }

            .tracking-header {
                flex-direction: column;
            }

            .timeline {
                margin-left: 0;
                margin-right: 0;
            }

            .timeline-step strong {
                font-size: 8px;
            }

            .timeline-step span {
                font-size: 7px;
            }

            .order-details {
                grid-template-columns: 1fr;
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

            <p class="sidebar-label">CUSTOMER PORTAL</p>

            <nav>
                <a href="customer-dashboard.php">
                    <span class="nav-icon">▦</span>
                    <span>Dashboard</span>
                </a>

                <a href="catalog.php">
                    <span class="nav-icon">▣</span>
                    <span>Product Catalog</span>
                </a>

                <a href="place_order.php">
                    <span class="nav-icon">＋</span>
                    <span>Place Order</span>
                </a>

                <a href="track_order.php" class="active">
                    <span class="nav-icon">⌖</span>
                    <span>Track Order</span>
                </a>

                <a href="order_history.php">
                    <span class="nav-icon">◷</span>
                    <span>Order History</span>
                </a>

                <a href="support.php">
                    <span class="nav-icon">☏</span>
                    <span>Customer Support</span>
                </a>

                <a href="profile.php">
                    <span class="nav-icon">♙</span>
                    <span>My Profile</span>
                </a>
            </nav>

            <div class="sidebar-bottom">

                <div class="support-card">
                    <div class="support-icon">☏</div>
                    <h4>Need assistance?</h4>
                    <p>Our support team is here.</p>
                    <a href="support.php">Get help →</a>
                </div>

                <a href="../logout.php" class="logout-link">
                    ↪ Logout
                </a>

            </div>

        </aside>

        <!-- MAIN CONTENT -->
        <main class="main-content">

            <!-- TOPBAR -->
            <header class="topbar">

                <div class="search">
                    <span>⌕</span>
                    <input type="text" placeholder="Search...">
                </div>

                <div class="user-info">

                    <button
                        type="button"
                        class="notification-button"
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

                    </button>

                    <div class="profile-dropdown">

                        <button
                            type="button"
                            class="avatar"
                            id="profileAvatar">

                            <?= e($initials) ?>

                        </button>

                        <div class="profile-details">
                            <strong><?= e($customerName) ?></strong>
                            <span>Customer</span>
                        </div>

                        <div class="dropdown-menu" id="dropdownMenu">
                            <a href="profile.php">My Profile</a>
                            <a href="order_history.php">Order History</a>
                            <a href="../logout.php">Logout</a>
                        </div>

                    </div>

                </div>

            </header>

            <!-- PAGE CONTENT -->
            <div class="content">

                <div class="page-heading">
                    <p class="eyebrow">DELIVERY STATUS UPDATES</p>

                    <h1>Track your order</h1>

                    <p>
                        Check the latest fulfilment status reported for your water delivery.
                    </p>
                </div>

                <!-- SEARCH ORDER -->
                <form method="GET" action="track_order.php" class="search-panel">

                    <div class="order-search">
                        <span>⌕</span>

                        <input
                            type="text"
                            name="order_id"
                            placeholder="Search by Order ID"
                            value="<?= e($searchOrderID) ?>">
                    </div>

                    <select name="status" class="status-filter">
                        <option value="all">All</option>
                        <option value="pending">Pending</option>
                        <option value="processing">Processing</option>
                        <option value="transit">In Transit</option>
                        <option value="delivered">Delivered</option>
                    </select>

                    <button type="submit" class="check-button">
                        ⌕ &nbsp; Check Status
                    </button>

                </form>

                <!-- TRACKING RESULT -->
                <?php if ($order): ?>

                    <section class="tracking-card">

                        <div class="tracking-header">

                            <div>
                                <p class="order-reference">
                                    ORDER <?= e($order['OrderID']) ?>
                                </p>

                                <h2>
                                    <?php
                                    if ($statusClass === 'delivered') {
                                        echo 'Your order has been delivered';
                                    } elseif ($statusClass === 'transit') {
                                        echo 'Your delivery is on the way';
                                    } elseif ($statusClass === 'processing') {
                                        echo 'Your order is being prepared';
                                    } else {
                                        echo 'Your order is being processed';
                                    }
                                    ?>
                                </h2>

                                <p class="last-update">
                                    Order date:
                                    <?= e(date('d M Y', strtotime($order['OrderDate']))) ?>
                                </p>
                            </div>

                            <span class="status-badge <?= e($statusClass) ?>">
                                <?= e($statusText) ?>
                            </span>

                        </div>

                        <!-- DELIVERY TIMELINE -->
                        <?php if ($currentStep >= 0): ?>

                            <div class="timeline">

                                <?php
                                $progressWidth = ($currentStep / 3) * 100;
                                ?>

                                <div
                                    class="timeline-progress"
                                    style="width: <?= $progressWidth ?>%;">
                                </div>

                                <?php foreach ($steps as $index => $step): ?>

                                    <?php
                                    $stepClass = '';

                                    if ($index < $currentStep) {
                                        $stepClass = 'completed';
                                    } elseif ($index === $currentStep) {
                                        $stepClass = 'current';
                                    }
                                    ?>

                                    <div class="timeline-step <?= $stepClass ?>">

                                        <div class="step-circle">

                                            <?php if ($index < $currentStep): ?>
                                                ✓
                                            <?php elseif ($index === 2 && $currentStep === 2): ?>
                                                ♧
                                            <?php elseif ($index === $currentStep): ?>
                                                ●
                                            <?php else: ?>
                                                ○
                                            <?php endif; ?>

                                        </div>

                                        <strong><?= e($step['title']) ?></strong>
                                        <span><?= e($step['description']) ?></span>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        <?php endif; ?>

                        <!-- ORDER INFORMATION -->
                        <div class="order-details">

                            <div class="detail-item">
                                <span class="detail-icon">⌖</span>

                                <div>
                                    <label>Delivery Address</label>

                                    <strong>
                                        <?= e($order['DeliveryAddress'] ?: 'Address not available') ?>
                                    </strong>
                                </div>
                            </div>

                            <div class="detail-item">
                                <span class="detail-icon">◷</span>

                                <div>
                                    <label>Order Date</label>

                                    <strong>
                                        <?= e(date('d M Y', strtotime($order['OrderDate']))) ?>
                                    </strong>
                                </div>
                            </div>

                            <div class="detail-item">
                                <span class="detail-icon">⬡</span>

                                <div>
                                    <label>Order Details</label>

                                    <strong>
                                        <?= e($order['ProductDetails'] ?: '-') ?>
                                    </strong>

                                    <strong>
                                        <?= (int)$order['TotalCartons'] ?> cartons
                                    </strong>
                                </div>
                            </div>

                            <div class="detail-item">
                                <span class="detail-icon">▣</span>

                                <div>
                                    <label>Total Amount</label>

                                    <strong>
                                        RM <?= number_format((float)$order['TotalAmount'], 2) ?>
                                    </strong>
                                </div>
                            </div>

                        </div>

                    </section>

                <?php else: ?>

                    <div class="message-card">

                        <h2>
                            <?= $errorMessage !== ''
                                ? e($errorMessage)
                                : 'No order found' ?>
                        </h2>

                        <p>
                            <?php if ($errorMessage !== ''): ?>
                                Please check your Order ID and try again.
                            <?php else: ?>
                                You have not placed any orders yet.
                            <?php endif; ?>
                        </p>

                        <?php if ($errorMessage === ''): ?>
                            <a href="place_order.php">Place an Order</a>
                        <?php endif; ?>

                    </div>

                <?php endif; ?>

            </div>

        </main>

    </div>

    <!-- CHAT BUTTON -->
    <a href="support.php"
        class="chat-button"
        title="Customer Support"
        aria-label="Customer Support">

        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.8"
            stroke-linecap="round"
            stroke-linejoin="round">

            <path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8A8.5 8.5 0 0 1 8.7 3.9a8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8v.5z" />

        </svg>

    </a>

    <script>
        document.addEventListener("DOMContentLoaded", function() {

            const avatar = document.getElementById("profileAvatar");
            const dropdown = document.getElementById("dropdownMenu");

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