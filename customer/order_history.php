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

$initials = strtoupper(substr($customerName, 0, 2));

// Retrieve customer order history
$sql = "
    SELECT
        o.OrderID,
        o.OrderDate,
        o.TotalAmount,
        o.OrderStatus,
        o.DeliveryMethod,
        o.DeliveryCharge,
        COALESCE(SUM(od.Quantity), 0) AS TotalCartons,
        GROUP_CONCAT(
            DISTINCT CONCAT(p.BottleSize, 'ml x ', od.Quantity)
            SEPARATOR ', '
        ) AS ProductDetails
    FROM `order` o
    LEFT JOIN order_details od ON o.OrderID = od.OrderID
    LEFT JOIN product p ON od.ProductID = p.ProductID
    WHERE o.CustomerID = ?
    GROUP BY
        o.OrderID,
        o.OrderDate,
        o.TotalAmount,
        o.OrderStatus,
        o.DeliveryMethod,
        o.DeliveryCharge
    ORDER BY o.OrderDate DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $customerID);
$stmt->execute();

$result = $stmt->get_result();
$orders = [];

while ($row = $result->fetch_assoc()) {
    $orders[] = $row;
}

$stmt->close();

// Convert order status into CSS class
function statusClass($status)
{
    $status = strtolower(trim($status));

    if (in_array($status, ['delivered', 'completed'])) {
        return 'delivered';
    }

    if (in_array($status, ['in transit', 'out for delivery', 'shipped'])) {
        return 'transit';
    }

    if (in_array($status, ['processing', 'pending'])) {
        return 'processing';
    }

    if (in_array($status, ['cancelled', 'canceled'])) {
        return 'cancelled';
    }

    return 'default';
}

// Escape output
function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Order History | AquaTrack</title>

    <link rel="stylesheet" href="../css/style.css?v=4">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <script src="https://unpkg.com/lucide@latest"></script>
</head>

<body class="order-history-page">

    <div class="dashboard-container">

        <!-- Sidebar -->
        <aside class="sidebar">

            <div class="brand">
                <div class="brand-icon">
                    <i data-lucide="droplet"></i>
                </div>

                <div class="brand-text">
                    <h2><span>AQUA</span>TRACK</h2>
                    <p>SUPPLY & DELIVERY</p>
                </div>
            </div>

            <div class="sidebar-section">CUSTOMER PORTAL</div>

            <nav class="sidebar-menu">

                <a href="customer-dashboard.php" class="menu-item">
                    <i data-lucide="layout-dashboard"></i>
                    <span>Dashboard</span>
                </a>

                <a href="product_catalog.php" class="menu-item">
                    <i data-lucide="package"></i>
                    <span>Product Catalog</span>
                </a>

                <a href="place_order.php" class="menu-item">
                    <i data-lucide="plus"></i>
                    <span>Place Order</span>
                </a>

                <a href="track_order.php" class="menu-item">
                    <i data-lucide="truck"></i>
                    <span>Track Order</span>
                </a>

                <a href="order_history.php" class="menu-item active">
                    <i data-lucide="clock"></i>
                    <span>Order History</span>
                    <i data-lucide="chevron-right" class="menu-arrow"></i>
                </a>

                <a href="customer_support.php" class="menu-item">
                    <i data-lucide="message-square"></i>
                    <span>Customer Support</span>
                </a>

                <a href="my_profile.php" class="menu-item">
                    <i data-lucide="user-round"></i>
                    <span>My Profile</span>
                </a>

            </nav>

            <div class="sidebar-bottom">

                <div class="support-card">
                    <i data-lucide="message-circle"></i>
                    <strong>Need assistance?</strong>
                    <p>Our support team is here.</p>
                </div>

                <a href="../logout.php" class="logout-link">
                    <i data-lucide="log-out"></i>
                    <span>Logout</span>
                </a>

            </div>

        </aside>


        <!-- Main Content -->
        <main class="main-content">

            <!-- Top Navigation -->
            <header class="topbar">

                <div class="top-search">
                    <i data-lucide="search"></i>
                    <input type="text" placeholder="Search pages...">
                </div>

                <div class="topbar-right">

                    <button class="notification-button" type="button">
                        <i data-lucide="bell"></i>
                    </button>

                    <div class="profile-dropdown">

                        <button type="button" class="avatar" id="profileAvatar">
                            <?= e($initials) ?>
                        </button>

                        <div class="dropdown-menu" id="dropdownMenu">
                            <a href="profile.php">My Profile</a>

                        </div>

                    </div>

                </div>

            </header>


            <!-- Page Content -->
            <section class="page-content">

                <div class="page-heading">
                    <span class="eyebrow">YOUR ORDERS</span>

                    <h1>Order History</h1>

                    <p>
                        Review every order, payment, and delivery detail in one place.
                    </p>
                </div>


                <!-- Order History Card -->
                <div class="order-card">

                    <!-- Search and Filters -->
                    <div class="table-toolbar">

                        <div class="order-search">
                            <i data-lucide="search"></i>

                            <input
                                type="text"
                                id="searchOrder"
                                placeholder="Search by Order ID">
                        </div>

                        <div class="toolbar-right">

                            <select id="statusFilter">
                                <option value="all">All</option>
                                <option value="processing">Processing</option>
                                <option value="transit">In Transit</option>
                                <option value="delivered">Delivered</option>
                                <option value="cancelled">Cancelled</option>
                            </select>

                            <select id="sortOrder">
                                <option value="newest">Newest first</option>
                                <option value="oldest">Oldest first</option>
                            </select>

                        </div>

                    </div>


                    <!-- Order Table -->
                    <div class="table-wrapper">

                        <table class="order-table">

                            <thead>
                                <tr>
                                    <th>ORDER ID</th>
                                    <th>ORDER DATE</th>
                                    <th>PRODUCT DETAILS</th>
                                    <th>TOTAL CARTONS</th>
                                    <th>TOTAL PRICE</th>
                                    <th>STATUS</th>
                                    <th>ACTION</th>
                                </tr>
                            </thead>

                            <tbody id="orderTableBody">

                                <?php if (count($orders) > 0): ?>

                                    <?php foreach ($orders as $order): ?>

                                        <?php
                                        $status = $order['OrderStatus'] ?? 'Pending';
                                        $class = statusClass($status);

                                        $dateValue = strtotime($order['OrderDate']);

                                        $displayDate = $dateValue
                                            ? date('d M Y', $dateValue)
                                            : $order['OrderDate'];
                                        ?>

                                        <tr
                                            class="order-row"
                                            data-order-id="<?= e($order['OrderID']) ?>"
                                            data-status="<?= e($class) ?>"
                                            data-date="<?= e($dateValue ?: 0) ?>">

                                            <td class="order-id">
                                                <?= e($order['OrderID']) ?>
                                            </td>

                                            <td><?= e($displayDate) ?></td>

                                            <td class="product-details">
                                                <?= e($order['ProductDetails'] ?? '-') ?>
                                            </td>

                                            <td><?= e($order['TotalCartons']) ?></td>

                                            <td class="price">
                                                RM<?= number_format((float)$order['TotalAmount'], 2) ?>
                                            </td>

                                            <td>
                                                <span class="status-badge <?= e($class) ?>">
                                                    <span class="status-dot"></span>
                                                    <?= e($status) ?>
                                                </span>
                                            </td>

                                            <td>
                                                <button
                                                    type="button"
                                                    class="view-button"
                                                    data-id="<?= e($order['OrderID']) ?>"
                                                    data-date="<?= e($displayDate) ?>"
                                                    data-products="<?= e($order['ProductDetails'] ?? '-') ?>"
                                                    data-cartons="<?= e($order['TotalCartons']) ?>"
                                                    data-price="<?= e(number_format((float)$order['TotalAmount'], 2)) ?>"
                                                    data-status="<?= e($status) ?>"
                                                    data-method="<?= e($order['DeliveryMethod'] ?? '-') ?>"
                                                    data-charge="<?= e(number_format((float)$order['DeliveryCharge'], 2)) ?>">
                                                    <i data-lucide="eye"></i>
                                                    View
                                                </button>
                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                <?php else: ?>

                                    <tr>
                                        <td colspan="7" class="empty-message">
                                            <i data-lucide="package-open"></i>
                                            <strong>No orders found</strong>
                                            <span>Your order history will appear here.</span>
                                        </td>
                                    </tr>

                                <?php endif; ?>

                            </tbody>

                        </table>

                        <div id="noResults" class="no-results" hidden>
                            No matching orders found.
                        </div>

                    </div>

                </div>

            </section>

        </main>

    </div>


    <!-- Order Details Modal -->
    <div class="modal-overlay" id="orderModal">

        <div class="modal-box">

            <div class="modal-header">

                <div>
                    <span class="eyebrow">ORDER DETAILS</span>
                    <h2>Order Information</h2>
                </div>

                <button type="button" id="closeModal" class="close-modal">
                    <i data-lucide="x"></i>
                </button>

            </div>

            <div class="modal-body">

                <div class="detail-item">
                    <span>Order ID</span>
                    <strong id="modalOrderID">-</strong>
                </div>

                <div class="detail-item">
                    <span>Order Date</span>
                    <strong id="modalDate">-</strong>
                </div>

                <div class="detail-item">
                    <span>Product Details</span>
                    <strong id="modalProducts">-</strong>
                </div>

                <div class="detail-item">
                    <span>Total Cartons</span>
                    <strong id="modalCartons">-</strong>
                </div>

                <div class="detail-item">
                    <span>Delivery Method</span>
                    <strong id="modalMethod">-</strong>
                </div>

                <div class="detail-item">
                    <span>Delivery Charge</span>
                    <strong id="modalCharge">-</strong>
                </div>

                <div class="detail-item">
                    <span>Total Price</span>
                    <strong id="modalPrice">-</strong>
                </div>

                <div class="detail-item">
                    <span>Order Status</span>
                    <strong id="modalStatus">-</strong>
                </div>

            </div>

            <button type="button" id="modalDone" class="done-button">
                Close
            </button>

        </div>

    </div>


    <script src="/Aquatrack/js/order_history.js"></script>

    <script>
        lucide.createIcons();
    </script>

</body>

</html>