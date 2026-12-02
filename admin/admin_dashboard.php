<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$admin_id = $_SESSION['user_id'];
$msg = "";

// 1. Add New Product
if (isset($_POST['add_product'])) {
    $pname = trim($_POST['product_name']);
    $size = trim($_POST['bottle_size']);
    $per_carton = (int)$_POST['bottles_per_carton'];
    $price = (float)$_POST['unit_price'];
    $stock = (int)$_POST['stock_qty'];

    $stmt = $conn->prepare("INSERT INTO product (ProductName, BottleSize, BottlesPerCarton, UnitPrice, StockQuantity) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("ssidi", $pname, $size, $per_carton, $price, $stock);
    if ($stmt->execute()) $msg = "Product added successfully!";
}

// 2. Update Product Stock
if (isset($_POST['update_stock'])) {
    $pid = (int)$_POST['product_id'];
    $new_stock = (int)$_POST['new_stock'];

    $stmt = $conn->prepare("UPDATE product SET StockQuantity = ? WHERE ProductID = ?");
    $stmt->bind_param("ii", $new_stock, $pid);
    if ($stmt->execute()) $msg = "Stock updated!";
}

// 3. Update Order Status
if (isset($_POST['update_order'])) {
    $oid = (int)$_POST['order_id'];
    $status = $_POST['order_status'];

    $stmt = $conn->prepare("UPDATE `order` SET OrderStatus = ?, AdminID = ? WHERE OrderID = ?");
    $stmt->bind_param("sii", $status, $admin_id, $oid);
    if ($stmt->execute()) $msg = "Order #$oid status updated to $status!";
}
?>

<!DOCTYPE html>
<html>
<head><title>Admin Dashboard - AquaTrack</title></head>
<body>
    <h2>Welcome Admin, <?php echo htmlspecialchars($_SESSION['user_name']); ?>!</h2>
    <a href="logout.php">Logout</a>
    <?php if ($msg) echo "<p style='color:green;'><b>$msg</b></p>"; ?>
    <hr>

    <!-- SECTION 1: ADD & MANAGE STOCK -->
    <h3>1. Stock Management (Products)</h3>
    <form method="POST">
        Product Name: <input type="text" name="product_name" placeholder="e.g. Mineral Water" required>
        Bottle Size: <input type="text" name="bottle_size" placeholder="e.g. 500ml" required>
        Bottles/Carton: <input type="number" name="bottles_per_carton" value="24" required>
        Unit Price (RM): <input type="number" step="0.01" name="unit_price" required>
        Initial Stock: <input type="number" name="stock_qty" required>
        <button type="submit" name="add_product">Add Product</button>
    </form>
    <br>

    <table border="1" cellpadding="6">
        <tr>
            <th>ID</th><th>Product</th><th>Size</th><th>Bottles/Carton</th><th>Price (RM)</th><th>Current Stock</th><th>Update Stock</th>
        </tr>
        <?php
        $products = $conn->query("SELECT * FROM product");
        while ($p = $products->fetch_assoc()):
        ?>
        <tr>
            <td><?= $p['ProductID'] ?></td>
            <td><?= htmlspecialchars($p['ProductName']) ?></td>
            <td><?= htmlspecialchars($p['BottleSize']) ?></td>
            <td><?= $p['BottlesPerCarton'] ?></td>
            <td><?= number_format($p['UnitPrice'], 2) ?></td>
            <td><?= $p['StockQuantity'] ?></td>
            <td>
                <form method="POST" style="margin:0;">
                    <input type="hidden" name="product_id" value="<?= $p['ProductID'] ?>">
                    <input type="number" name="new_stock" value="<?= $p['StockQuantity'] ?>" style="width:70px;" required>
                    <button type="submit" name="update_stock">Save</button>
                </form>
            </td>
        </tr>
        <?php endwhile; ?>
    </table>
    <hr>

    <!-- SECTION 2: CUSTOMER ORDERS -->
    <h3>2. Customer Orders</h3>
    <table border="1" cellpadding="6">
        <tr>
            <th>Order ID</th><th>Date</th><th>Customer</th><th>Product & Qty</th><th>Delivery</th><th>Total (RM)</th><th>Status</th><th>Action</th>
        </tr>
        <?php
        $sql_orders = "SELECT o.*, c.Fullname, p.ProductName, od.Quantity 
                       FROM `order` o
                       JOIN customer c ON o.CustomerID = c.CustomerID
                       LEFT JOIN order_details od ON o.OrderID = od.OrderID
                       LEFT JOIN product p ON od.ProductID = p.ProductID
                       ORDER BY o.OrderDate DESC";
        $orders = $conn->query($sql_orders);
        while ($o = $orders->fetch_assoc()):
        ?>
        <tr>
            <td>#<?= $o['OrderID'] ?></td>
            <td><?= $o['OrderDate'] ?></td>
            <td><?= htmlspecialchars($o['Fullname']) ?></td>
            <td><?= htmlspecialchars($o['ProductName'] ?? 'N/A') ?> (x<?= $o['Quantity'] ?? 0 ?>)</td>
            <td><?= htmlspecialchars($o['DeliveryMethod']) ?> (RM <?= number_format($o['DeliveryCharge'], 2) ?>)</td>
            <td><?= number_format($o['TotalAmount'], 2) ?></td>
            <td><b><?= $o['OrderStatus'] ?></b></td>
            <td>
                <form method="POST" style="margin:0;">
                    <input type="hidden" name="order_id" value="<?= $o['OrderID'] ?>">
                    <select name="order_status">
                        <option value="Pending" <?= $o['OrderStatus']=='Pending'?'selected':'' ?>>Pending</option>
                        <option value="Processing" <?= $o['OrderStatus']=='Processing'?'selected':'' ?>>Processing</option>
                        <option value="In Transit" <?= $o['OrderStatus']=='In Transit'?'selected':'' ?>>In Transit</option>
                        <option value="Delivered" <?= $o['OrderStatus']=='Delivered'?'selected':'' ?>>Delivered</option>
                    </select>
                    <button type="submit" name="update_order">Update</button>
                </form>
            </td>
        </tr>
        <?php endwhile; ?>
    </table>
    <hr>

    <!-- SECTION 3: CUSTOMER RECORDS -->
    <h3>3. Registered Customer Records</h3>
    <table border="1" cellpadding="6">
        <tr>
            <th>ID</th><th>Full Name</th><th>Email</th><th>Phone No</th><th>Delivery Address</th>
        </tr>
        <?php
        $customers = $conn->query("SELECT * FROM customer");
        while ($c = $customers->fetch_assoc()):
        ?>
        <tr>
            <td><?= $c['CustomerID'] ?></td>
            <td><?= htmlspecialchars($c['Fullname']) ?></td>
            <td><?= htmlspecialchars($c['Email']) ?></td>
            <td><?= htmlspecialchars($c['PhoneNo']) ?></td>
            <td><?= htmlspecialchars($c['DeliveryAddress']) ?></td>
        </tr>
        <?php endwhile; ?>
    </table>
</body>
</html>
