<?php
session_start();
require_once 'db_connect.php';

$error = "";
$selectedRole = $_POST['login_role'] ?? 'customer';

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === "" || $password === "") {
        $error = "Please enter both email and password.";
    } elseif ($selectedRole === 'admin') {

        // Check Admin
        $stmt = $conn->prepare(
            "SELECT AdminID, FullName, Password FROM admin WHERE Email = ?"
        );
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $adminResult = $stmt->get_result();

        if ($admin = $adminResult->fetch_assoc()) {
            if (password_verify($password, $admin['Password'])) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = $admin['AdminID'];
                $_SESSION['user_name'] = $admin['FullName'];
                $_SESSION['role'] = 'admin';

                header("Location: admin/admin_dashboard.php");
                exit();
            }
        }

        $error = "Invalid admin email or password.";
    } else {

        // Check Customer
        $stmt = $conn->prepare(
            "SELECT CustomerID, Fullname, Password FROM customer WHERE Email = ?"
        );
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $customerResult = $stmt->get_result();

        if ($customer = $customerResult->fetch_assoc()) {
            if (password_verify($password, $customer['Password'])) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = $customer['CustomerID'];
                $_SESSION['user_name'] = $customer['Fullname'];
                $_SESSION['role'] = 'customer';

                header("Location: customer/customer-dashboard.php");
                exit();
            }
        }

        $error = "Invalid customer email or password.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | AquaTrack</title>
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
            grid-template-columns: 52% 48%;
            width: 100%;
            max-width: 1050px;
            min-height: 600px;
            background: #ffffff;
            border: 5px solid #dce8ef;
            border-radius: 15px;
            overflow: hidden;
        }

        /* LEFT PANEL */

        .auth-left {
            background: linear-gradient(145deg, #092d4b, #07547b);
            color: white;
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
            margin-bottom: 18px;
            font-weight: bold;
        }

        .auth-message h1 {
            color: #ffffff;
            font-size: 36px;
            font-weight: 500;
            line-height: 1.2;
            margin: 0 0 18px;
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

        /* RIGHT PANEL */

        .auth-right {
            padding: 55px 45px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: #ffffff;
        }

        .auth-heading {
            margin-bottom: 22px;
        }

        .auth-heading p {
            color: #087caf;
            font-size: 11px;
            font-weight: bold;
            letter-spacing: 2px;
            margin-bottom: 12px;
        }

        .auth-heading h2 {
            color: #092d4b;
            font-size: 27px;
            font-weight: 500;
            margin-bottom: 9px;
        }

        .auth-heading span {
            color: #8298aa;
            font-size: 12px;
        }

        /* ROLE TOGGLE */

        .role-toggle {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
            background: #eef4f8;
            padding: 5px;
            border-radius: 10px;
            margin-bottom: 22px;
        }

        .role-btn {
            border: none;
            background: transparent;
            color: #5b7488;
            padding: 10px;
            border-radius: 7px;
            font-size: 12px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.2s;
        }

        .role-btn.active {
            background: #ffffff;
            color: #092d4b;
            box-shadow: 0 2px 6px rgba(9, 45, 75, 0.08);
        }

        /* FORM */

        .auth-form label {
            display: block;
            color: #092d4b;
            font-size: 11px;
            font-weight: bold;
            margin-bottom: 8px;
        }

        .auth-form input {
            width: 100%;
            padding: 13px;
            border: 1px solid #d8e6ef;
            border-radius: 9px;
            outline: none;
            font-size: 12px;
            margin-bottom: 18px;
            background: #ffffff;
        }

        .auth-form input:focus {
            border-color: #0788d1;
            box-shadow: 0 0 0 2px rgba(7, 136, 209, 0.08);
        }

        .auth-submit {
            width: 100%;
            padding: 14px;
            background: #0788d1;
            color: #ffffff;
            border: none;
            border-radius: 9px;
            font-size: 12px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.2s;
        }

        .auth-submit:hover {
            background: #076da8;
        }

        .auth-submit.admin-mode {
            background: #092d4b;
        }

        .auth-submit.admin-mode:hover {
            background: #061f35;
        }

        /* REGISTER LINK */

        .auth-switch {
            text-align: center;
            color: #8298aa;
            font-size: 11px;
            margin-top: 22px;
        }

        .auth-switch a {
            color: #0788d1;
            text-decoration: none;
            font-weight: bold;
        }

        .auth-switch a:hover {
            text-decoration: underline;
        }

        /* ERROR AND SUCCESS */

        .auth-error {
            background: #ffe8e8;
            color: #c0392b;
            padding: 12px;
            border-radius: 8px;
            font-size: 12px;
            margin-bottom: 18px;
        }

        .auth-success {
            background: #e5f8ed;
            color: #218838;
            padding: 12px;
            border-radius: 8px;
            font-size: 12px;
            margin-bottom: 18px;
        }

        /* RESPONSIVE */

        @media (max-width: 750px) {

            .auth-container {
                grid-template-columns: 1fr;
            }

            .auth-left {
                min-height: 300px;
                padding: 35px;
            }

            .auth-right {
                padding: 40px 30px;
            }

            .auth-message h1 {
                font-size: 29px;
            }
        }
    </style>
</head>

<body class="auth-page">

    <div class="auth-container">

        <!-- LEFT PANEL -->

        <section class="auth-left">

            <div class="auth-brand">

                <div class="auth-brand-icon">💧</div>

                <div>
                    <h2>AQUATRACK</h2>
                    <span>SUPPLY & DELIVERY</span>
                </div>

            </div>

            <div class="auth-message">

                <p class="eyebrow">SMART WATER MANAGEMENT</p>

                <h1>
                    Clean water,<br>
                    <span>delivered clearly.</span>
                </h1>

                <p>
                    Order, manage, and track every carton
                    from warehouse to doorstep.
                </p>

            </div>

            <p class="auth-footer">
                Trusted water supply across Klang Valley.
            </p>

        </section>

        <!-- RIGHT PANEL -->

        <section class="auth-right">

            <div class="auth-heading">

                <p>WELCOME BACK</p>

                <h2>Sign in to your account</h2>

                <span>Enter your details to continue.</span>

            </div>

            <div class="role-toggle">
                <button type="button" class="role-btn <?php echo $selectedRole === 'customer' ? 'active' : ''; ?>" data-role="customer">
                    Customer Login
                </button>
                <button type="button" class="role-btn <?php echo $selectedRole === 'admin' ? 'active' : ''; ?>" data-role="admin">
                    Admin Login
                </button>
            </div>

            <?php if (isset($_GET['registered'])): ?>

                <div class="auth-success">
                    Account created successfully! Please sign in.
                </div>

            <?php endif; ?>

            <?php if ($error != ""): ?>

                <div class="auth-error">
                    <?php echo htmlspecialchars($error); ?>
                </div>

            <?php endif; ?>

            <form class="auth-form" method="POST" action="">
                <input type="hidden" name="login_role" id="loginRole" value="<?php echo htmlspecialchars($selectedRole); ?>">

                <label>Email address</label>

                <input
                    type="email"
                    name="email"
                    id="emailInput"
                    placeholder="<?php echo $selectedRole === 'admin' ? 'admin@aquatrack.com' : 'name@email.com'; ?>"
                    required>

                <label>Password</label>

                <input
                    type="password"
                    name="password"
                    placeholder="Enter your password"
                    required>

                <button type="submit" class="auth-submit <?php echo $selectedRole === 'admin' ? 'admin-mode' : ''; ?>" id="submitBtn">
                    <?php echo $selectedRole === 'admin' ? 'Sign In as Admin' : 'Sign In Securely'; ?>
                </button>

            </form>

            <p class="auth-switch" id="registerSwitch" style="<?php echo $selectedRole === 'admin' ? 'display:none;' : ''; ?>">
                New to AquaTrack?
                <a href="register.php">Create an account</a>
            </p>

            <p class="auth-switch" id="adminRegisterSwitch" style="<?php echo $selectedRole === 'admin' ? '' : 'display:none;'; ?>">
                Need admin access?
                <a href="create_admin.php">Register new admin account here</a>
            </p>

        </section>

    </div>

    <script>
        const roleButtons = document.querySelectorAll('.role-btn');
        const loginRoleInput = document.getElementById('loginRole');
        const submitBtn = document.getElementById('submitBtn');
        const registerSwitch = document.getElementById('registerSwitch');
        const adminRegisterSwitch = document.getElementById('adminRegisterSwitch');
        const emailInput = document.getElementById('emailInput');

        roleButtons.forEach(btn => {
            btn.addEventListener('click', () => {
                const role = btn.dataset.role;
                loginRoleInput.value = role;

                roleButtons.forEach(b => b.classList.remove('active'));
                btn.classList.add('active');

                if (role === 'admin') {
                    submitBtn.textContent = 'Sign In as Admin';
                    submitBtn.classList.add('admin-mode');
                    registerSwitch.style.display = 'none';
                    adminRegisterSwitch.style.display = 'block';
                    emailInput.placeholder = 'admin@aquatrack.com';
                } else {
                    submitBtn.textContent = 'Sign In Securely';
                    submitBtn.classList.remove('admin-mode');
                    registerSwitch.style.display = 'block';
                    adminRegisterSwitch.style.display = 'none';
                    emailInput.placeholder = 'name@email.com';
                }
            });
        });
    </script>

    <script src="js/login-validation.js"></script>
</body>

</html>