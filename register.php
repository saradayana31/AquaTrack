<?php
require_once 'db_connect.php';

$error = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $fullname = trim($_POST['fullname']);
    $phoneNo = trim($_POST['phoneNo']);
    $email = trim($_POST['email']);
    $deliveryAddress = trim($_POST['deliveryAddress']);
    $password = $_POST['password'];
    $confirmPassword = $_POST['confirmPassword'];

    if (strlen($password) < 8 || strlen($password) > 20) {
        $error = "Passwords must be between 8 and 20 characters long.";
    } elseif (!preg_match('/[A-Z]/', $password)) {
        $error = "Passwords must contain at least one uppercase letter.";
    } elseif (!preg_match('/[a-z]/', $password)) {
        $error = "Passwords must contain at least one lowercase letter.";
    } elseif (!preg_match('/[0-9]/', $password)) {
        $error = "Passwords must contain at least one number.";
    } elseif (!preg_match('/[!@#$%^&*]/', $password)) {
        $error = "Passwords must contain at least one special character.";
    } elseif (!preg_match('/\s/', $password)) {
        $error = "Passwords cannot contain spaces.";
    } elseif ($password !== $confirmPassword) {
        $error = "Passwords do not match.";
    } else {
        $check = $conn->prepare("SELECT CustomerID FROM customer WHERE Email = ?");
        $check->bind_param("s", $email);
        $check->execute();
        $result = $check->get_result();

        if ($result->num_rows > 0) {
            $error = "Email already registered.";
        } else {
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

            $sql = "INSERT INTO customer
                    (Fullname, PhoneNo, Email, DeliveryAddress, Password)
                    VALUES (?, ?, ?, ?, ?)";

            $stmt = $conn->prepare($sql);
            $stmt->bind_param(
                "sssss",
                $fullname,
                $phoneNo,
                $email,
                $deliveryAddress,
                $hashedPassword
            );

            if ($stmt->execute()) {
                header("Location: login.php?registered=1");
                exit();
            } else {
                $error = "Registration failed. Please try again.";
            }

            $stmt->close();
        }

        $check->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>AquaTrack | Register</title>

    <link rel="stylesheet" href="/AquaTrack/css/style.css?v=2">
</head>

<body class="register-page">

    <div class="container">

        <!-- LEFT PANEL -->

        <section class="left-panel">

            <div class="logo">

                <div class="logo-icon">💧</div>

                <div>
                    <h3>AQUATRACK</h3>
                    <p>SUPPLY & DELIVERY</p>
                </div>

            </div>

            <div class="brand-content">

                <p>SMART WATER MANAGEMENT</p>

                <h1>
                    Clean water,<br>
                    <span>delivered clearly.</span>
                </h1>

                <div class="description">
                    Order, manage, and track every carton from warehouse to doorstep.
                </div>

            </div>

            <div class="footer">
                Trusted water supply across Klang Valley.
            </div>

        </section>

        <!-- RIGHT PANEL -->

        <section class="right-panel">

            <div class="form-content">

                <div class="heading">JOIN AQUATRACK</div>

                <h2>Create your account</h2>

                <p class="subtitle">
                    Set up your delivery profile in a few steps.
                </p>

                <?php if (!empty($error)): ?>
                    <div class="error-message">
                        <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="">

                    <div class="form-row">

                        <div class="form-group">
                            <label>Username</label>
                            <input
                                type="text"
                                name="fullname"
                                placeholder="Enter your name"
                                required>
                        </div>

                        <div class="form-group">
                            <label>Phone number</label>
                            <input
                                type="text"
                                name="phoneNo"
                                placeholder="+60 12-345 6789"
                                required>
                        </div>

                    </div>

                    <div class="form-group">
                        <label>Email address</label>
                        <input
                            type="email"
                            name="email"
                            placeholder="name@email.com"
                            required>
                    </div>

                    <div class="form-group">
                        <label>Delivery address</label>
                        <textarea
                            name="deliveryAddress"
                            placeholder="Enter your delivery address"
                            required></textarea>
                    </div>

                    <div class="form-group">
                        <label>Password</label>
                        <input
                            type="password"
                            name="password"
                            placeholder="Enter password"
                            minlength="8"
                            maxlength="20"
                            required>

                        <small class="password-hint">
                            Password must contain:
                            <br>- 8-20 characters
                            <br>- At least one uppercase letter (A-Z)
                            <br>- At least one lowercase letter (a-z)
                            <br>- At least one number (0-9)
                            <br>- At least one special character (!@#$%^&*)
                            <br>- No spaces
                        </small>
                    </div>

                    <div class="form-group">
                        <label>Confirm password</label>
                        <input
                            type="password"
                            name="confirmPassword"
                            placeholder="Confirm password"
                            minlength="8"
                            maxlength="20"
                            required>
                    </div>

                    <button type="submit" class="create-btn">
                        Create Account
                    </button>

                </form>

                <div class="login-link">
                    Already have an account?
                    <a href="login.php">Sign in</a>
                </div>

            </div>

        </section>

    </div>

    <script src="./js/register-validation.js"></script>
</body>

</html>