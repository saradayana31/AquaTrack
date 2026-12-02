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

    if ($password !== $confirmPassword) {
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

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            min-height: 100vh;
            background: #eef5f8;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        /* MAIN CONTAINER */

        .container {
            display: grid;
            grid-template-columns: 52% 48%;
            width: 100%;
            max-width: 1050px;
            min-height: 600px;
            background: white;
            border: 5px solid #e2edf2;
            border-radius: 28px;
            overflow: hidden;
        }

        /* LEFT PANEL */

        .left-panel {
            width: 100%;
            background: linear-gradient(145deg, #092f4e, #08476b);
            color: white;
            padding: 40px 45px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        /* LOGO */

        .logo {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .logo-icon {
            width: 60px;
            height: 60px;
            background: #0788d1;
            border-radius: 15px;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 32px;
            flex-shrink: 0;
        }

        .logo h3 {
            color: #38bdf8;
            letter-spacing: 3px;
            font-size: 12px;
        }

        /* SUPPLY & DELIVERY */

        .logo p {
            color: #A9C7DB;
            font-family: Arial, sans-serif;
            font-size: 11px;
            font-weight: normal;
            letter-spacing: 3px;
            margin-top: 7px;
        }

        /* BRAND CONTENT */

        .brand-content p {
            color: #42c8f5;
            font-size: 11px;
            font-weight: bold;
            letter-spacing: 2px;
            margin-bottom: 22px;
        }

        .brand-content h1 {
            color: white;
            font-size: 42px;
            line-height: 1.2;
            font-weight: normal;
            margin-bottom: 22px;
        }

        .brand-content h1 span {
            color: #55c7ed;
        }

        .brand-content .description {
            color: #b9eaff;
            font-size: 13px;
            line-height: 1.9;
            font-weight: normal;
            letter-spacing: 0;
            max-width: 390px;
            margin-top: 0;
        }

        .footer {
            color: #8dbbd1;
            font-size: 10px;
        }

        /* RIGHT PANEL */

        .right-panel {
            width: 100%;
            padding: 30px 38px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: white;
        }

        .form-content {
            width: 100%;
            max-width: 440px;
        }

        .heading {
            color: #078bd1;
            font-size: 15px;
            font-weight: bold;
            letter-spacing: 2px;
            margin-bottom: 12px;
        }

        h2 {
            color: #092f4c;
            font-size: 30px;
            font-weight: normal;
            margin-bottom: 10px;
        }

        .subtitle {
            color: #91a2b3;
            font-size: 12px;
            margin-bottom: 22px;
        }

        /* FORM */

        .form-row {
            display: flex;
            gap: 12px;
        }

        .form-group {
            width: 100%;
            margin-bottom: 13px;
        }

        .form-group label {
            display: block;
            color: #092f4c;
            font-size: 11px;
            font-weight: bold;
            margin-bottom: 7px;
        }

        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #d6e5f0;
            border-radius: 9px;
            background: #ffffff;
            outline: none;
            font-size: 12px;
            color: #092f4c;
        }

        .form-group input:focus,
        .form-group textarea:focus {
            border-color: #078bd1;
        }

        .form-group input::placeholder,
        .form-group textarea::placeholder {
            color: #a5b6c4;
        }

        .form-group textarea {
            height: 55px;
            resize: none;
        }

        /* CREATE ACCOUNT BUTTON */

        .create-btn {
            width: 100%;
            padding: 14px;
            background: #078bd1;
            color: white;
            border: none;
            border-radius: 9px;
            font-size: 12px;
            font-weight: bold;
            cursor: pointer;
            margin-top: 3px;
        }

        .create-btn:hover {
            background: #0675b2;
        }

        /* LOGIN LINK */

        .login-link {
            text-align: center;
            color: #91a2b3;
            font-size: 11px;
            margin-top: 18px;
        }

        .login-link a {
            color: #078bd1;
            font-weight: bold;
            text-decoration: none;
        }

        .login-link a:hover {
            text-decoration: underline;
        }

        /* ERROR MESSAGE */

        .error-message {
            background: #ffe6e6;
            color: #c62828;
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 12px;
            font-size: 12px;
        }

        /* RESPONSIVE */

        @media (max-width: 768px) {
            .container {
                grid-template-columns: 1fr;
            }

            .left-panel,
            .right-panel {
                width: 100%;
            }

            .left-panel {
                min-height: 350px;
                padding: 30px;
            }

            .right-panel {
                padding: 35px 25px;
            }
        }

        @media (max-width: 450px) {
            .form-row {
                flex-direction: column;
                gap: 0;
            }

            h2 {
                font-size: 27px;
            }
        }
    </style>
</head>

<body>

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
                            required>
                    </div>

                    <div class="form-group">
                        <label>Confirm password</label>
                        <input
                            type="password"
                            name="confirmPassword"
                            placeholder="Confirm password"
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

<script src=".js/register-validation.js"></script>
</body>

</html>