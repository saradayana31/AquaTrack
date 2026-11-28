
<?php
session_start();
require_once 'db_connect.php';

// Check Admin Login
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit();
}

// Add Product
if (isset($_POST['add_product'])) {
    $name = $_POST['ProductName'];
    $size = $_POST['Size'];
    $price = $_POST['Price'];
    $description = $_POST['Description'];

    $stmt = $conn->prepare("INSERT INTO product (ProductName, Size, Price, Description) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("ssds", $name, $size, $price, $description);
    $stmt->execute();

    header("Location: manage_product.php");
    exit();
}

// Update Product
if (isset($_POST['update_product'])) {
    $id = $_POST['ProductID'];
    $name = $_POST['ProductName'];
    $size = $_POST['Size'];
    $price = $_POST['Price'];
    $description = $_POST['Description'];

    $stmt = $conn->prepare("UPDATE product SET ProductName=?, Size=?, Price=?, Description=? WHERE ProductID=?");
    $stmt->bind_param("ssdsi", $name, $size, $price, $description, $id);
    $stmt->execute();

    header("Location: manage_product.php");
    exit();
}

// Delete Product
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];

    $stmt = $conn->prepare("DELETE FROM product WHERE ProductID=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();

    header("Location: manage_product.php");
    exit();
}

// Get Products
$result = $conn->query("SELECT * FROM product");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Product</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<div class="main">

    <h2>Manage Product</h2>

    <div class="card">
        <h3>Add New Product</h3>

        <form method="POST">

            <label>Product Name</label>
            <input type="text" name="ProductName" required>

            <label>Size</label>
            <input type="text" name="Size" required>

            <label>Price</label>
            <input type="number" step="0.01" name="Price" required>

            <label>Description</label>
            <textarea name="Description"></textarea>

            <button type="submit" name="add_product">Add Product</button>

        </form>
    </div>

    <div class="card">
        <h3>Product List</h3>

        <table border="1" cellpadding="10">
            <tr>
                <th>ID</th>
                <th>Product Name</th>
                <th>Size</th>
                <th>Price</th>
                <th>Description</th>
                <th>Action</th>
            </tr>

            <?php while ($row = $result->fetch_assoc()) { ?>

            <tr>
                <td><?php echo $row['ProductID']; ?></td>

                <td><?php echo htmlspecialchars($row['ProductName']); ?></td>

                <td><?php echo htmlspecialchars($row['Size']); ?></td>

                <td><?php echo $row['Price']; ?></td>

                <td><?php echo htmlspecialchars($row['Description']); ?></td>

                <td>
                    <a href="?delete=<?php echo $row['ProductID']; ?>"
                       onclick="return confirm('Delete this product?')">
                       Delete
                    </a>
                </td>
            </tr>

            <?php } ?>

        </table>
    </div>

</div>

</body>
</html>
