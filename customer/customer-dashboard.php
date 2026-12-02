<?php
session_start();

require_once '../db_connect.php';

// Check customer login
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

// Initialize dashboard values
$totalOrders = 0;
$pendingOrders = 0;
$inTransitOrders = 0;
$deliveredOrders = 0;
$recentOrders = [];

// Get customer order summary
$sql = "
    SELECT
        COUNT(*) AS total_orders,
        COALESCE(SUM(CASE WHEN OrderStatus = 'Pending' THEN 1 ELSE 0 END), 0) AS pending_orders,
        COALESCE(SUM(CASE WHEN OrderStatus = 'In Transit' THEN 1 ELSE 0 END), 0) AS transit_orders,
        COALESCE(SUM(CASE WHEN OrderStatus = 'Delivered' THEN 1 ELSE 0 END), 0) AS delivered_orders
    FROM `order`
    WHERE CustomerID = ?
";

$stmt = $conn->prepare($sql);

if ($stmt) {
    $stmt->bind_param("i", $customerID);
    $stmt->execute();

    $result = $stmt->get_result();
    $summary = $result->fetch_assoc();

    if ($summary) {
        $totalOrders = (int)$summary['total_orders'];
        $pendingOrders = (int)$summary['pending_orders'];
        $inTransitOrders = (int)$summary['transit_orders'];
        $deliveredOrders = (int)$summary['delivered_orders'];
    }

    $stmt->close();
}

// Get latest 3 customer orders
$sql = "
    SELECT OrderID, TotalAmount, OrderStatus
    FROM `order`
    WHERE CustomerID = ?
    ORDER BY OrderID DESC
    LIMIT 3
";

$stmt = $conn->prepare($sql);

if ($stmt) {
    $stmt->bind_param("i", $customerID);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $recentOrders[] = $row;
    }

    $stmt->close();
}

// Escape output
function escapeOutput($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Format order status for CSS
function formatStatus($status)
{
    $status = strtolower(str_replace(' ', '-', $status));

    $allowed = [
        'pending',
        'processing',
        'in-transit',
        'delivered'
    ];

    return in_array($status, $allowed, true)
        ? $status
        : 'processing';
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>AquaTrack - Customer Dashboard</title>

    <link rel="stylesheet" href="../css/style.css">

    <style>
        /* Notification Bell */

        .notification-bell {
            width: 38px;
            height: 38px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            border-radius: 50%;
            transition: background 0.2s ease;
        }

        .notification-bell:hover {
            background: #eef7fb;
        }

        .notification-bell svg {
            display: block;
        }

        /* Profile Dropdown */

        .profile-dropdown {
            position: relative;
        }

        .profile-dropdown .avatar {
            cursor: pointer;
            border: none;
            font: inherit;
        }

        .dropdown-menu {
            display: none;
            position: absolute;
            top: 55px;
            right: 0;
            min-width: 160px;
            background: white;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.12);
            z-index: 1000;
            overflow: hidden;
        }

        .dropdown-menu.show {
            display: block;
        }

        .dropdown-menu a {
            display: block;
            padding: 12px 16px;
            color: #333;
            text-decoration: none;
            font-size: 14px;
        }

        .dropdown-menu a:hover {
            background: #f1f7f8;
        }

        /* Sidebar Logout Position */

        .sidebar {
            display: flex;
            flex-direction: column;
        }

        .sidebar-bottom {
            margin-top: auto;
        }

        .sidebar-bottom a {
            display: block;
            padding: 12px 10px;
            color: inherit;
            text-decoration: none;
            font-size: 13px;
            border-radius: 8px;
        }

        .sidebar-bottom a:hover {
            background: #155477;
        }
    </style>

</head>

<body>

    <div class="dashboard">

        <!-- Sidebar -->

        <aside class="sidebar">

            <div class="logo">
                <div class="logo-icon">💧</div>
            </div>

            <p class="sidebar-label">CUSTOMER</p>

            <nav>

                <a href="customer-dashboard.php" class="active">
                    ▦ Dashboard
                </a>

                <a href="catalog.php">
                    ⬡ Catalog
                </a>

                <a href="place_order.php">
                    ＋ Place Order
                </a>

                <a href="track_order.php">
                    ♧ Track Order
                </a>

                <a href="order_history.php">
                    ◷ History
                </a>

                <a href="support.php">
                    ▤ Support
                </a>

                <a href="profile.php">
                    ♙ Profile
                </a>

            </nav>

            <!-- Logout at Bottom of Sidebar -->

            <div class="sidebar-bottom">

                <a href="../logout.php" onclick="return confirmLogout()">
                    ↪ &nbsp; Log Out
                </a>

            </div>

        </aside>


        <!-- Main Content -->

        <main class="main-content">

            <!-- Top Navigation -->

            <header class="topbar">

                <div class="search">
                    ⌕ &nbsp; Search
                </div>

                <div class="user-info">

                    <!-- Notification Bell -->

                    <span class="notification-bell" title="Notifications">

                        <svg
                            width="21"
                            height="21"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="#91A9BA"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round">

                            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"></path>

                            <path d="M10 21h4"></path>

                        </svg>

                    </span>


                    <!-- Profile Dropdown -->

                    <div class="profile-dropdown">

                        <button
                            type="button"
                            class="avatar"
                            onclick="toggleDropdown()">

                            <?= strtoupper(substr($customerName, 0, 2)); ?>

                        </button>

                        <div class="dropdown-menu" id="dropdownMenu">

                            <a href="profile.php">
                                My Profile
                            </a>

                        </div>

                    </div>

                </div>

            </header>


            <!-- Dashboard Content -->

            <section class="content">

                <!-- Welcome Section -->

                <div class="welcome">

                    <div>

                        <p class="eyebrow">
                            CUSTOMER DASHBOARD
                        </p>

                        <h1>
                            Good morning,
                            <?= escapeOutput($customerName); ?>
                        </h1>

                    </div>

                    <a href="place_order.php" class="order-button">
                        + Order Water
                    </a>

                </div>


                <!-- Summary Cards -->

                <div class="summary-cards">

                    <div class="summary-card">

                        <span>📦</span>

                        <div>
                            <p>Total Orders</p>
                            <h2><?= $totalOrders; ?></h2>
                        </div>

                    </div>


                    <div class="summary-card">

                        <span>◷</span>

                        <div>
                            <p>Pending</p>
                            <h2><?= $pendingOrders; ?></h2>
                        </div>

                    </div>


                    <div class="summary-card">

                        <span>🚚</span>

                        <div>
                            <p>In Transit</p>
                            <h2><?= $inTransitOrders; ?></h2>
                        </div>

                    </div>


                    <div class="summary-card">

                        <span>✓</span>

                        <div>
                            <p>Delivered</p>
                            <h2><?= $deliveredOrders; ?></h2>
                        </div>

                    </div>

                </div>


                <!-- Recent Orders and Quick Action -->

                <div class="dashboard-bottom">

                    <div class="recent-orders">

                        <h3>Recent Orders</h3>

                        <p class="description">
                            Your latest carton deliveries
                        </p>


                        <?php if (!empty($recentOrders)): ?>

                            <?php foreach ($recentOrders as $order): ?>

                                <div class="order-row">

                                    <strong>
                                        <?= escapeOutput($order['OrderID']); ?>
                                    </strong>

                                    <span class="status <?= escapeOutput(formatStatus($order['OrderStatus'])); ?>">

                                        <?= escapeOutput($order['OrderStatus']); ?>

                                    </span>

                                    <strong>
                                        RM <?= number_format((float)$order['TotalAmount'], 2); ?>
                                    </strong>

                                </div>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <p class="description">
                                You have no orders yet.
                            </p>

                        <?php endif; ?>


                        <a href="order_history.php" class="history-link">
                            View All Orders →
                        </a>

                    </div>


                    <!-- Quick Action -->

                    <div class="quick-action">

                        <p>QUICK ACTION</p>

                        <h2>
                            Running low<br>
                            on water?
                        </h2>

                        <a href="place_order.php" class="quick-button">
                            Order now
                        </a>

                    </div>

                </div>

            </section>

        </main>

    </div>


    <!-- JavaScript for Profile Dropdown and Logout -->

    <script>
        function toggleDropdown() {

            document.getElementById("dropdownMenu").classList.toggle("show");

        }

        function confirmLogout() {

            return confirm("Are you sure you want to log out?");

        }

        window.addEventListener("click", function(event) {

            if (!event.target.closest(".profile-dropdown")) {

                document.getElementById("dropdownMenu").classList.remove("show");

            }

        });
    </script>

</body>

</html>
