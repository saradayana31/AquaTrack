<?php
session_start();
require_once 'db_connect.php';

$error = "";
$success = "";
$fullname = "";
$email = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST['action'] ?? 'register';

    if ($action === 'reset_default') {
        $defaultName = "AquaTrack Admin";
        $defaultEmail = "admin@aquatrack.com";
        $defaultPass = "Admin123";
        $hash = password_hash($defaultPass, PASSWORD_DEFAULT);

        $checkStmt = $conn->prepare("SELECT AdminID FROM admin WHERE Email = ?");
        $checkStmt->bind_param("s", $defaultEmail);
        $checkStmt->execute();
        $existing = $checkStmt->get_result();

        if ($existing->num_rows > 0) {
            $upd = $conn->prepare("UPDATE admin SET FullName = ?, Password = ? WHERE Email = ?");
            $upd->bind_param("sss", $defaultName, $hash, $defaultEmail);
            if ($upd->execute()) {
                $success = "Default admin reset: admin@aquatrack.com / Admin123";
            } else {
                $error = "Failed to reset default admin account.";
            }
        } else {
            $ins = $conn->prepare("INSERT INTO admin (FullName, Email, Password) VALUES (?, ?, ?)");
            $ins->bind_param("sss", $defaultName, $defaultEmail, $hash);
            if ($ins->execute()) {
                $success = "Default admin created: admin@aquatrack.com / Admin123";
            } else {
                $error = "Failed to create default admin account.";
            }
        }
    } else {
        $fullname = trim($_POST['fullname'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if ($fullname === "" || $email === "" || $password === "" || $confirmPassword === "") {
            $error = "Please fill in all fields.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address.";
        } elseif (strlen($password) < 6) {
            $error = "Password must be at least 6 characters long.";
        } elseif ($password !== $confirmPassword) {
            $error = "Passwords do not match.";
        } else {
            $checkStmt = $conn->prepare("SELECT AdminID FROM admin WHERE Email = ?");
            $checkStmt->bind_param("s", $email);
            $checkStmt->execute();
            $existing = $checkStmt->get_result();

            if ($existing->num_rows > 0) {
                $error = "An admin account with that email already exists.";
            } else {
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $insertStmt = $conn->prepare(
                    "INSERT INTO admin (FullName, Email, Password) VALUES (?, ?, ?)"
                );
                $insertStmt->bind_param("sss", $fullname, $email, $hashedPassword);

                if ($insertStmt->execute()) {
                    $success = "New admin account created for " . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . ". You can now sign in.";
                    $fullname = "";
                    $email = "";
                } else {
                    $error = "Failed to register admin account. Please try again.";
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register Admin | AquaTrack</title>
    <link rel="stylesheet" href="css/style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body.auth-page {
            min-height: 100vh;
            margin: 0;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
            background: #eef4f8;
            font-family: Arial, sans-serif;
        }

        .auth-container {
            display: grid;
            grid-template-columns: 48% 52%;
            width: 100%;
            max-width: 1000px;
            min-height: 600px;
            background: #ffffff;
            border: 5px solid #dce8ef;
            border-radius: 15px;
            overflow: hidden;
        }

        .auth-left {
            background: linear-gradient(145deg, #092d4b, #07547b);
            color: #ffffff;
            padding: 40px 45px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .auth-brand {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .auth-brand-icon {
            width: 55px;
            height: 55px;
            background: #0788d1;
            border-radius: 13px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 30px;
            flex-shrink: 0;
        }

        .auth-brand h2 {
            color: #38bdf8;
            font-size: 11px;
            letter-spacing: 2px;
            margin: 0;
        }

        .auth-brand span {
            display: block;
            color: #7fb4d5;
            font-size: 9px;
            letter-spacing: 2px;
            margin-top: 5px;
        }

        .auth-message .eyebrow {
            color: #56c8f2;
            font-size: 10px;
            letter-spacing: 2px;
            margin-bottom: 16px;
            font-weight: bold;
        }

        .auth-message h1 {
            color: #ffffff;
            font-size: 34px;
            font-weight: 500;
            line-height: 1.2;
            margin: 0 0 16px;
        }

        .auth-message h1 span {
            color: #56c8f2;
        }

        .auth-message p {
            color: #b9eaff;
            font-size: 12px;
            line-height: 1.8;
            max-width: 300px;
        }

        .auth-footer {
            color: #8bb2cb;
            font-size: 10px;
            margin: 0;
        }

        .auth-right {
            padding: 45px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: #ffffff;
        }

        .auth-heading {
            margin-bottom: 20px;
        }

        .auth-heading p {
            color: #087caf;
            font-size: 11px;
            font-weight: bold;
            letter-spacing: 2px;
            margin: 0 0 10px;
        }

        .auth-heading h2 {
            color: #092d4b;
            font-size: 26px;
            font-weight: 500;
            margin: 0 0 8px;
        }

        .auth-heading span {
            color: #8298aa;
            font-size: 12px;
        }

        .auth-form label {
            display: block;
            color: #092d4b;
            font-size: 11px;
            font-weight: bold;
            margin-bottom: 6px;
        }

        .auth-form input {
            width: 100%;
            padding: 12px;
            border: 1px solid #d8e6ef;
            border-radius: 9px;
            outline: none;
            font-size: 12px;
            margin-bottom: 15px;
            background: #ffffff;
        }

        .auth-form input:focus {
            border-color: #0788d1;
            box-shadow: 0 0 0 2px rgba(7, 136, 209, 0.08);
        }

        .auth-submit {
            width: 100%;
            padding: 13px;
            background: #092d4b;
            color: #ffffff;
            border: none;
            border-radius: 9px;
            font-size: 12px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.2s;
        }

        .auth-submit:hover {
            background: #061f35;
        }

        .auth-reset-btn {
            width: 100%;
            margin-top: 10px;
            padding: 11px;
            background: #eef4f8;
            color: #092d4b;
            border: 1px solid #cbdbe6;
            border-radius: 9px;
            font-size: 11px;
            font-weight: bold;
            cursor: pointer;
        }

        .auth-reset-btn:hover {
            background: #dce8ef;
        }

        .auth-error {
            background: #ffe8e8;
            color: #c0392b;
            padding: 12px;
            border-radius: 8px;
            font-size: 12px;
            margin-bottom: 16px;
        }

        .auth-success {
            background: #e5f8ed;
            color: #218838;
            padding: 12px;
            border-radius: 8px;
            font-size: 12px;
            margin-bottom: 16px;
        }

        .auth-switch {
            text-align: center;
            color: #8298aa;
            font-size: 11px;
            margin-top: 20px;
        }

        .auth-switch a {
            color: #0788d1;
            text-decoration: none;
            font-weight: bold;
        }

        .auth-switch a:hover {
            text-decoration: underline;
        }

        @media (max-width: 750px) {
            .auth-container {
                grid-template-columns: 1fr;
            }

            .auth-left {
                min-height: 260px;
                padding: 32px;
            }

            .auth-right {
                padding: 36px 28px;
            }
        }
    </style>
</head>

<body class="auth-page">
    <div class="auth-container">
        <section class="auth-left">
            <div class="auth-brand">
                <div class="auth-brand-icon">💧</div>
                <div>
                    <h2>AQUATRACK</h2>
                    <span>ADMIN PORTAL</span>
                </div>
            </div>

            <div class="auth-message">
                <p class="eyebrow">OPERATIONS ACCESS</p>
                <h1>
                    Register staff,<br>
                    <span>keep stock synced.</span>
                </h1>
                <p>
                    Create an administrator account to manage products, cartons, and delivery orders.
                </p>
            </div>

            <p class="auth-footer">
                Trusted water supply across Klang Valley
            </p>
        </section>

        <section class="auth-right">
            <div class="auth-heading">
                <p>NEW ADMINISTRATOR</p>
                <h2>Register admin account</h2>
                <span>Credentials are stored with bcrypt hashing.</span>
            </div>

            <?php if ($error !== ""): ?>
                <div class="auth-error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>

            <?php if ($success !== ""): ?>
                <div class="auth-success"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>

            <form class="auth-form" method="POST" action="">
                <label for="fullname">Full Name</label>
                <input
                    type="text"
                    id="fullname"
                    name="fullname"
                    value="<?php echo htmlspecialchars($fullname, ENT_QUOTES, 'UTF-8'); ?>"
                    placeholder="e.g. Operations Manager"
                    required>

                <label for="email">Admin Email</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>"
                    placeholder="admin2@aquatrack.com"
                    required>

                <label for="password">Password</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="At least 6 characters"
                    required>

                <label for="confirm_password">Confirm Password</label>
                <input
                    type="password"
                    id="confirm_password"
                    name="confirm_password"
                    placeholder="Re-enter password"
                    required>

                <button type="submit" name="action" value="register" class="auth-submit">
                    Create Admin Account
                </button>
            </form>

            <form method="POST" action="">
                <button type="submit" name="action" value="reset_default" class="auth-reset-btn">
                    Reset Default Admin (admin@aquatrack.com / Admin123)
                </button>
            </form>

            <p class="auth-switch">
                Already have an account?
                <a href="login.php">Back to Login</a>
            </p>
        </section>
    </div>
</body>

</html>