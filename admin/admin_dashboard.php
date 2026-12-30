
<?php
session_start();

require_once '../db_connect.php';

// Check admin login
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'admin'
) {
    header("Location: ../login.php");
    exit();
}

$adminID = $_SESSION['user_id'];
$adminName = $_SESSION['user_name'] ?? 'Admin';

$msg = "";

// 1. Add New Product
if (isset($_POST['add_product'])) {

    $pname = trim($_POST['product_name']);
    $size = trim($_POST['bottle_size']);
    $per_carton = (int)$_POST['bottles_per_carton'];
    $price = (float)$_POST['unit_price'];
    $stock = (int)$_POST['stock_qty'];

    $stmt = $conn->prepare("
        INSERT INTO product
        (ProductName, BottleSize, BottlesPerCarton, UnitPrice, StockQuantity)
        VALUES (?, ?, ?, ?, ?)
    ");

    $stmt->bind_param("ssidi", $pname, $size, $per_carton, $price, $stock);

    if ($stmt->execute()) {
        $msg = "Product added successfully!";
    }

    $stmt->close();
}

// 2. Update Product Stock
if (isset($_POST['update_stock'])) {

    $pid = (int)$_POST['product_id'];
    $new_stock = (int)$_POST['new_stock'];

    $stmt = $conn->prepare("
        UPDATE product
        SET StockQuantity = ?
        WHERE ProductID = ?
    ");

    $stmt->bind_param("ii", $new_stock, $pid);

    if ($stmt->execute()) {
        $msg = "Stock updated successfully!";
    }

    $stmt->close();
}

// 3. Update Order Status
if (isset($_POST['update_order'])) {

    $oid = (int)$_POST['order_id'];
    $status = $_POST['order_status'];

    $allowedStatus = [
        'Pending',
        'Processing',
        'In Transit',
        'Delivered'
    ];

    if (in_array($status, $allowedStatus, true)) {

        $stmt = $conn->prepare("
            UPDATE `order`
            SET OrderStatus = ?, AdminID = ?
            WHERE OrderID = ?
        ");

        $stmt->bind_param("sii", $status, $adminID, $oid);

        if ($stmt->execute()) {
            $msg = "Order #$oid status updated successfully!";
        }

        $stmt->close();
    }
}

// 4. Dashboard Summary

$totalProducts = 0;
$totalOrders = 0;
$pendingOrders = 0;
$totalStock = 0;

// Total Products
$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM product
");

if ($result) {
    $totalProducts = $result->fetch_assoc()['total'];
}

// Total Orders and Pending Orders
$result = $conn->query("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(OrderStatus = 'Pending'), 0) AS pending
    FROM `order`
");

if ($result) {
    $summary = $result->fetch_assoc();

    $totalOrders = $summary['total'];
    $pendingOrders = $summary['pending'];
}

// Total Stock
$result = $conn->query("
    SELECT COALESCE(SUM(StockQuantity), 0) AS total
    FROM product
");

if ($result) {
    $totalStock = $result->fetch_assoc()['total'];
}

// 5. Get Recent Orders
$recentOrders = [];

$sql = "
    SELECT
        o.OrderID,
        o.OrderDate,
        o.TotalAmount,
        o.OrderStatus,
        c.Fullname
    FROM `order` o
    JOIN customer c ON o.CustomerID = c.CustomerID
    ORDER BY o.OrderDate DESC
    LIMIT 5
";

$result = $conn->query($sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $recentOrders[] = $row;
    }
}

// 6. Get All Products
$products = $conn->query("
    SELECT *
    FROM product
    ORDER BY ProductID DESC
");

// 7. Get All Orders
$orders = $conn->query("
    SELECT
        o.*,
        c.Fullname
    FROM `order` o
    JOIN customer c ON o.CustomerID = c.CustomerID
    ORDER BY o.OrderDate DESC
");

// 8. Get Customer Records
$customers = $conn->query("
    SELECT *
    FROM customer
    ORDER BY CustomerID DESC
");

// Escape output
function escapeOutput($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Format status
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

    <title>AquaTrack - Admin Dashboard</title>

    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="../css/admin-dashboard.css">

</head>

<body>

<div class="dashboard">

    <!-- Sidebar -->

    <aside class="sidebar">

        <div class="logo">

            <div class="logo-icon">💧</div>

            <div class="logo-text">
                <h2><span>AQUA</span>TRACK</h2>
                <p>SUPPLY & DELIVERY</p>
            </div>

        </div>

        <p class="sidebar-label">ADMIN</p>

        <nav>

            <a href="admin-dashboard.php" class="active">
                ▦ Dashboard
            </a>

            <a href="#products">
                ⬡ Manage Product
            </a>

            <a href="#stock">
                ◫ Manage Stock
            </a>

            <a href="#orders">
                ♧ Manage Orders
            </a>

            <a href="#customers">
                ♙ Customer Records
            </a>

            <a href="#reports">
                ▤ Reports
            </a>

        </nav>

        <div class="sidebar-bottom">

            <a href="../logout.php"
               onclick="return confirm('Are you sure you want to logout?')">
                ↪ &nbsp; Log Out
            </a>

        </div>

    </aside>


    <!-- Main Content -->

    <main class="main-content">

        <!-- Topbar -->

        <header class="topbar">

            <div class="search">
                ⌕ &nbsp; Search
            </div>

            <div class="user-info">

                <span class="notification-bell">
                    ♧
                </span>

                <div class="profile-dropdown">

                    <button type="button" class="avatar">
                        <?= strtoupper(substr($adminName, 0, 2)); ?>
                    </button>

                    <div class="profile-info">
                        <strong>
                            <?= escapeOutput($adminName); ?>
                        </strong>

                        <span>Administrator</span>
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
                        ADMIN DASHBOARD
                    </p>

                    <h1>
                        Welcome back,
                        <?= escapeOutput($adminName); ?>
                    </h1>

                    <p>
                        Manage your water supply and delivery operations.
                    </p>

                </div>

            </div>


            <!-- Success Message -->

            <?php if ($msg): ?>

                <p>
                    <?= escapeOutput($msg); ?>
                </p>

            <?php endif; ?>


            <!-- Summary Cards -->

            <div class="summary-cards">

                <div class="summary-card">

                    <span>📦</span>

                    <div>
                        <p>Total Products</p>
                        <h2><?= $totalProducts; ?></h2>
                    </div>

                </div>


                <div class="summary-card">

                    <span>🛒</span>

                    <div>
                        <p>Total Orders</p>
                        <h2><?= $totalOrders; ?></h2>
                    </div>

                </div>


                <div class="summary-card">

                    <span>◷</span>

                    <div>
                        <p>Pending Orders</p>
                        <h2><?= $pendingOrders; ?></h2>
                    </div>

                </div>


                <div class="summary-card">

                    <span>🚚</span>

                    <div>
                        <p>Total Stock</p>
                        <h2><?= $totalStock; ?></h2>
                    </div>

                </div>

            </div>


            <!-- Recent Orders -->

            <div class="dashboard-bottom">

                <div class="recent-orders">

                    <h3>Recent Orders</h3>

                    <p class="description">
                        Latest customer orders
                    </p>

                    <?php if (!empty($recentOrders)): ?>

                        <?php foreach ($recentOrders as $order): ?>

                            <div class="order-row">

                                <strong>
                                    #<?= escapeOutput($order['OrderID']); ?>
                                </strong>

                                <span>
                                    <?= escapeOutput($order['Fullname']); ?>
                                </span>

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
                            No customer orders available.
                        </p>

                    <?php endif; ?>

                    <a href="#orders" class="history-link">
                        View All Orders →
                    </a>

                </div>


                <!-- Quick Action -->

                <div class="quick-action">

                    <p>QUICK ACTION</p>

                    <h2>
                        Manage your<br>
                        water supply
                    </h2>

                    <a href="#products" class="quick-button">
                        Manage Products
                    </a>

                </div>

            </div>


            <!-- Manage Product -->

            <div id="products">

                <h3>Manage Product</h3>

                <p class="description">
                    Add new water products to the system.
                </p>

                <form method="POST">

                    <label>Product Name</label>
                    <input type="text" name="product_name"
                           placeholder="e.g. Mineral Water" required>

                    <label>Bottle Size</label>
                    <input type="text" name="bottle_size"
                           placeholder="e.g. 500ml" required>

                    <label>Bottles Per Carton</label>
                    <input type="number" name="bottles_per_carton"
                           min="1" value="24" required>

                    <label>Unit Price (RM)</label>
                    <input type="number" name="unit_price"
                           step="0.01" min="0" required>

                    <label>Initial Stock</label>
                    <input type="number" name="stock_qty"
                           min="0" required>

                    <button type="submit" name="add_product">
                        Add Product
                    </button>

                </form>

            </div>


            <!-- Manage Stock -->

            <div id="stock">

                <h3>Manage Stock</h3>

                <p class="description">
                    View and update available product stock.
                </p>

                <table>

                    <tr>
                        <th>Product ID</th>
                        <th>Product Name</th>
                        <th>Bottle Size</th>
                        <th>Price (RM)</th>
                        <th>Current Stock</th>
                        <th>Update Stock</th>
                    </tr>

                    <?php if ($products): ?>

                        <?php while ($p = $products->fetch_assoc()): ?>

                            <tr>

                                <td><?= $p['ProductID']; ?></td>

                                <td>
                                    <?= escapeOutput($p['ProductName']); ?>
                                </td>

                                <td>
                                    <?= escapeOutput($p['BottleSize']); ?>
                                </td>

                                <td>
                                    <?= number_format((float)$p['UnitPrice'], 2); ?>
                                </td>

                                <td>
                                    <?= $p['StockQuantity']; ?>
                                </td>

                                <td>

                                    <form method="POST">

                                        <input type="hidden"
                                               name="product_id"
                                               value="<?= $p['ProductID']; ?>">

                                        <input type="number"
                                               name="new_stock"
                                               min="0"
                                               value="<?= $p['StockQuantity']; ?>"
                                               required>

                                        <button type="submit"
                                                name="update_stock">
                                            Save
                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php endif; ?>

                </table>

            </div>


            <!-- Manage Orders -->

            <div id="orders">

                <h3>Manage Orders</h3>

                <p class="description">
                    View customer orders and update order status.
                </p>

                <table>

                    <tr>
                        <th>Order ID</th>
                        <th>Date</th>
                        <th>Customer</th>
                        <th>Total (RM)</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>

                    <?php if ($orders): ?>

                        <?php while ($o = $orders->fetch_assoc()): ?>

                            <tr>

                                <td>
                                    #<?= $o['OrderID']; ?>
                                </td>

                                <td>
                                    <?= escapeOutput($o['OrderDate']); ?>
                                </td>

                                <td>
                                    <?= escapeOutput($o['Fullname']); ?>
                                </td>

                                <td>
                                    <?= number_format((float)$o['TotalAmount'], 2); ?>
                                </td>

                                <td>
                                    <span class="status <?= escapeOutput(formatStatus($o['OrderStatus'])); ?>">
                                        <?= escapeOutput($o['OrderStatus']); ?>
                                    </span>
                                </td>

                                <td>

                                    <form method="POST">

                                        <input type="hidden"
                                               name="order_id"
                                               value="<?= $o['OrderID']; ?>">

                                        <select name="order_status">

                                            <option value="Pending"
                                                <?= $o['OrderStatus'] == 'Pending' ? 'selected' : ''; ?>>
                                                Pending
                                            </option>

                                            <option value="Processing"
                                                <?= $o['OrderStatus'] == 'Processing' ? 'selected' : ''; ?>>
                                                Processing
                                            </option>

                                            <option value="In Transit"
                                                <?= $o['OrderStatus'] == 'In Transit' ? 'selected' : ''; ?>>
                                                In Transit
                                            </option>

                                            <option value="Delivered"
                                                <?= $o['OrderStatus'] == 'Delivered' ? 'selected' : ''; ?>>
                                                Delivered
                                            </option>

                                        </select>

                                        <button type="submit" name="update_order">
                                            Update
                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php endif; ?>

                </table>

            </div>


            <!-- Customer Records -->

            <div id="customers">

                <h3>Customer Records</h3>

                <p class="description">
                    View registered customer information.
                </p>

                <table>

                    <tr>
                        <th>Customer ID</th>
                        <th>Full Name</th>
                        <th>Email</th>
                        <th>Phone Number</th>
                        <th>Delivery Address</th>
                    </tr>

                    <?php if ($customers): ?>

                        <?php while ($c = $customers->fetch_assoc()): ?>

                            <tr>

                                <td><?= $c['CustomerID']; ?></td>

                                <td>
                                    <?= escapeOutput($c['Fullname']); ?>
                                </td>

                                <td>
                                    <?= escapeOutput($c['Email']); ?>
                                </td>

                                <td>
                                    <?= escapeOutput($c['PhoneNo']); ?>
                                </td>

                                <td>
                                    <?= escapeOutput($c['DeliveryAddress']); ?>
                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php endif; ?>

                </table>

            </div>

        </section>

    </main>

</div>

</body>
</html>
