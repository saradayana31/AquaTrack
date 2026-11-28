<?php
session_start();
require_once 'db_connect.php';

// Check Admin Session
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit();
}

// Update Stock
if (isset($_POST['update_stock'])) {

    $id = $_POST['ProductID'];
    $quantity = $_POST['StockQuantity'];

    $stmt = $conn->prepare("UPDATE product SET StockQuantity=? WHERE ProductID=?");

    $stmt->bind_param("ii", $quantity, $id);

    $stmt->execute();

    $stmt->close();

    header("Location: manage_stock.php");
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

    <title>Manage Stock</title>

    <link rel="stylesheet" href="style.css">
</head>

<body>

    <div class="main">

        <h2>Manage Stock</h2>

        <div class="card">

            <h3>Stock Information</h3>

            <table border="1" cellpadding="10">

                <tr>
                    <th>Product ID</th>
                    <th>Product Name</th>
                    <th>Current Stock</th>
                    <th>Update Stock</th>
                </tr>

                <?php while ($row = $result->fetch_assoc()) { ?>

                <tr>

                    <td>
                        <?php echo $row['ProductID']; ?>
                    </td>

                    <td>
                        <?php echo htmlspecialchars($row['ProductName']); ?>
                    </td>

                    <td>
                        <?php echo $row['StockQuantity']; ?>
                    </td>

                    <td>

                        <form method="POST">

                            <input type="hidden"
                                   name="ProductID"
                                   value="<?php echo $row['ProductID']; ?>">

                            <input type="number"
                                   name="StockQuantity"
                                   min="0"
                                   placeholder="Enter quantity"
                                   required>

                            <button type="submit" name="update_stock">
                                Update
                            </button>

                        </form>

                    </td>

                </tr>

                <?php } ?>

            </table>

        </div>

    </div>

</body>
</html>
