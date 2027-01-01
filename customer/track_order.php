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

// Get searched Order ID
$searchOrderID = trim($_GET['order_id'] ?? '');

$order = null;
$errorMessage = '';

// Retrieve customer's order and delivery information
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
    LEFT JOIN customer c
        ON o.CustomerID = c.CustomerID
    LEFT JOIN order_details od
        ON o.OrderID = od.OrderID
    LEFT JOIN product p
        ON od.ProductID = p.ProductID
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
    $stmt->bind_param(
        "iss",
        $customerID,
        $searchOrderID,
        $searchOrderID
    );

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
    [
        'title' => 'Pending',
        'description' => 'Order received',
        'icon' => 'check'
    ],
    [
        'title' => 'Processing',
        'description' => 'Order prepared',
        'icon' => 'check'
    ],
    [
        'title' => 'In Transit',
        'description' => 'On the way',
        'icon' => 'truck'
    ],
    [
        'title' => 'Delivered',
        'description' => 'Order delivered',
        'icon' => 'check'
    ]
];

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>AquaTrack | Track Order</title>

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

        /* PROFILE AND NOTIFICATION */

        .user-info {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .notification-button {
            display: flex;
            align-items: center;
            justify-content: center;
            border: none;
            background: transparent;
            color: #8299a7;
            cursor: pointer;
            padding: 5px;
        }

        .notification-button:hover {
            color: #078dcc;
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

        .page-heading {
            margin-bottom: 20px;
        }

        .eyebrow {
            color: #2886aa;
            font-size: 8px;
            font-weight: bold;
            letter-spacing: 1.4px;
            margin-bottom: 8px;
        }

        .page-heading h1 {
            font-size: 24px;
            font-weight: 500;
            color: #15384f;
        }

        .page-heading p {
            font-size: 10px;
            color: #91a2ac;
            margin-top: 7px;
        }

        /* SEARCH PANEL */

        .search-panel {
            background: white;
            border: 1px solid #edf2f5;
            border-radius: 12px;
            padding: 14px 15px;
            display: grid;
            grid-template-columns: 1fr 115px 110px;
            gap: 10px;
            align-items: center;
            margin-bottom: 16px;
            box-shadow: 0 5px 18px rgba(26, 75, 99, 0.04);
        }

        .order-search {
            display: flex;
            align-items: center;
            gap: 9px;
            color: #91a4af;
            padding: 0 10px;
            height: 38px;
            border: 1px solid #e5ebef;
            border-radius: 7px;
        }

        .order-search input {
            border: none;
            outline: none;
            width: 100%;
            font-size: 10px;
            color: #34546a;
        }

        .status-filter {
            height: 38px;
            border: 1px solid #e5ebef;
            border-radius: 7px;
            background: white;
            color: #526c7b;
            padding: 0 9px;
            font-size: 10px;
            outline: none;
            cursor: pointer;
        }

        .check-button {
            height: 38px;
            border: none;
            border-radius: 7px;
            background: #078dcc;
            color: white;
            font-size: 10px;
            font-weight: bold;
            cursor: pointer;
            padding: 0 12px;
        }

        .check-button:hover {
            background: #0578ad;
        }

        /* TRACKING CARD */

        .tracking-card {
            background: white;
            border: 1px solid #edf2f5;
            border-radius: 12px;
            padding: 17px;
            box-shadow: 0 5px 18px rgba(26, 75, 99, 0.05);
        }

        .tracking-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 10px;
        }

        .order-reference {
            color: #2886aa;
            font-size: 9px;
            font-weight: bold;
            letter-spacing: 1px;
            margin-bottom: 7px;
        }

        .tracking-header h2 {
            font-size: 16px;
            font-weight: 500;
            color: #17384e;
        }

        .last-update {
            color: #91a2ac;
            font-size: 9px;
            margin-top: 6px;
        }

        .status-badge {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 14px;
            font-size: 8px;
            font-weight: bold;
            white-space: nowrap;
        }

        .status-badge.pending {
            background: #fff5dc;
            color: #b08b43;
        }

        .status-badge.processing {
            background: #e8f4fa;
            color: #397ea2;
        }

        .status-badge.transit {
            background: #fff0df;
            color: #c28b4b;
        }

        .status-badge.delivered {
            background: #e5f7ef;
            color: #389879;
        }

        /* TRACKING TIMELINE */

        .timeline {
            position: relative;
            display: flex;
            justify-content: space-between;
            margin: 30px 7% 25px;
        }

        .timeline::before {
            content: "";
            position: absolute;
            height: 2px;
            background: #e4eaed;
            left: 0;
            right: 0;
            top: 15px;
            z-index: 0;
        }

        .timeline-progress {
            position: absolute;
            height: 2px;
            background: #078dcc;
            left: 0;
            top: 15px;
            z-index: 1;
            transition: width 0.3s ease;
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
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: white;
            border: 2px solid #e2e9ed;
            color: #b4c0c7;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 12px;
            margin-bottom: 8px;
        }

        .timeline-step.completed .step-circle {
            background: #078dcc;
            border-color: #078dcc;
            color: white;
        }

        .timeline-step.current .step-circle {
            background: white;
            border: 2px solid #078dcc;
            color: #078dcc;
            box-shadow: 0 0 0 4px #e3f5fb;
        }

        .timeline-step strong {
            font-size: 10px;
            color: #34546a;
            font-weight: 600;
        }

        .timeline-step span {
            font-size: 8px;
            color: #9aaab3;
            margin-top: 4px;
        }

        /* ORDER DETAILS */

        .order-details {
            background: #f5f9fb;
            border-radius: 9px;
            padding: 13px;
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 12px;
        }

        .detail-item {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            min-width: 0;
        }

        .detail-icon {
            color: #078dcc;
            font-size: 14px;
            flex-shrink: 0;
        }

        .detail-item label {
            display: block;
            color: #91a2ac;
            font-size: 8px;
            margin-bottom: 5px;
        }

        .detail-item strong {
            display: block;
            color: #34546a;
            font-size: 9px;
            font-weight: 600;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }

        /* EMPTY STATE */

        .message-card {
            background: white;
            border: 1px solid #edf2f5;
            border-radius: 12px;
            padding: 35px 10px;
            text-align: center;
            box-shadow: 0 5px 18px rgba(26, 75, 99, 0.05);
        }

        .message-card h2 {
            color: #34546a;
            font-size: 12px;
            margin-bottom: 8px;
        }

        .message-card p {
            color: #91a2ac;
            font-size: 9px;
        }

        .message-card a {
            display: inline-block;
            margin-top: 15px;
            color: #078dcc;
            font-size: 11px;
            font-weight: bold;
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

            .order-details {
                grid-template-columns: repeat(2, 1fr);
            }

            .search-panel {
                grid-template-columns: 1fr 100px;
            }

            .order-search {
                grid-column: 1 / -1;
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

            .content {
                padding: 18px 12px;
            }

            .page-heading h1 {
                font-size: 20px;
            }

            .profile-details {
                display: none;
            }

            .avatar {
                width: 36px;
                height: 36px;
            }

            .search-panel {
                grid-template-columns: 1fr;
            }

            .order-search {
                grid-column: auto;
            }

            .order-details {
                grid-template-columns: 1fr;
            }

            .timeline {
                margin-left: 0;
                margin-right: 0;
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

                <a href="customer-dashboard.php">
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

                <a href="track_order.php" class="active">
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

                    <button class="notification-button"
                        type="button"
                        aria-label="Notifications">

                        <svg viewBox="0 0 24 24"
                            width="23"
                            height="23"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.7"
                            stroke-linecap="round"
                            stroke-linejoin="round">

                            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"></path>
                            <path d="M10 21h4"></path>

                        </svg>

                    </button>

                    <div class="profile-dropdown">

                        <button type="button"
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
                            placeholder="Search by Order ID, e.g. AQT-2025..."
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

                                <div class="timeline-progress"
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

    <!-- JAVASCRIPT -->

    <script>
        document.addEventListener("DOMContentLoaded", function() {

            // Profile dropdown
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