<?php
// ============================================
// index.php – Login / Register Page
// ============================================
require_once 'config/session.php';
require_once 'config/db.php';

// Already logged in → go to dashboard
if (isLoggedIn()) {
    header('Location: dashboard.php');
    exit();
}

$error   = '';
$success = '';
$tab     = 'login'; // default tab

// ── Handle POST ────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ---------- LOGIN ----------
    if ($action === 'login') {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if (empty($username) || empty($password)) {
            $error = 'Please fill in all fields.';
        } else {
            $conn = getDBConnection();
            $stmt = $conn->prepare('SELECT id, username, full_name, password, daily_goal, reminder_enabled, reminder_interval FROM users WHERE username = ?');
            $stmt->bind_param('s', $username);
            $stmt->execute();
            $result = $stmt->get_result();
            $user   = $result->fetch_assoc();
            $stmt->close();

            if ($user && password_verify($password, $user['password'])) {
                session_regenerate_id(true);
                $_SESSION['user_id']           = $user['id'];
                $_SESSION['username']          = $user['username'];
                $_SESSION['full_name']         = $user['full_name'];
                $_SESSION['daily_goal']        = $user['daily_goal'];
                $_SESSION['reminder_enabled']  = $user['reminder_enabled'];
                $_SESSION['reminder_interval'] = $user['reminder_interval'];
                header('Location: dashboard.php');
                exit();
            } else {
                $error = 'Invalid username or password.';
                $tab   = 'login';
            }
        }
    }

    // ---------- REGISTER ----------
    elseif ($action === 'register') {
        $tab       = 'register';
        $full_name = trim($_POST['full_name'] ?? '');
        $username  = trim($_POST['username'] ?? '');
        $password  = $_POST['password'] ?? '';
        $confirm   = $_POST['confirm_password'] ?? '';

        if (empty($full_name) || empty($username) || empty($password) || empty($confirm)) {
            $error = 'Please fill in all fields.';
        } elseif (strlen($password) < 4) {
            $error = 'Password must be at least 4 characters.';
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $conn = getDBConnection();
            $check = $conn->prepare('SELECT id FROM users WHERE username = ?');
            $check->bind_param('s', $username);
            $check->execute();
            $check->store_result();

            if ($check->num_rows > 0) {
                $error = 'Username already taken. Choose another.';
            } else {
                $hashed = password_hash($password, PASSWORD_DEFAULT);
                $ins    = $conn->prepare('INSERT INTO users (username, full_name, password) VALUES (?, ?, ?)');
                $ins->bind_param('sss', $username, $full_name, $hashed);
                if ($ins->execute()) {
                    $success = 'Account created! You can now log in.';
                    $tab     = 'login';
                } else {
                    $error = 'Registration failed. Please try again.';
                }
                $ins->close();
            }
            $check->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login – Water Intake Reminder</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>💧</text></svg>">
</head>
<body class="login-page">

    <!-- Branding -->
    <div class="login-branding">
        <div class="app-icon">💧</div>
        <h1>Water Intake Reminder</h1>
        <p>Stay hydrated, stay healthy 💧</p>
    </div>

    <!-- Auth Card -->
    <div class="login-card">
        <!-- Tabs -->
        <div class="auth-tabs">
            <button class="auth-tab <?= $tab === 'login' ? 'active' : '' ?>" onclick="switchTab('login')" type="button">Login</button>
            <button class="auth-tab <?= $tab === 'register' ? 'active' : '' ?>" onclick="switchTab('register')" type="button">Register</button>
        </div>

        <!-- Alert -->
        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php elseif ($success): ?>
            <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <!-- LOGIN FORM -->
        <div id="loginForm" style="<?= $tab === 'register' ? 'display:none' : '' ?>">
            <form method="POST" action="index.php">
                <input type="hidden" name="action" value="login">
                <div class="form-group">
                    <label>Username</label>
                    <input type="text" name="username" placeholder="Enter your username"
                           value="<?= $tab === 'login' ? htmlspecialchars($_POST['username'] ?? '') : '' ?>"
                           autocomplete="username" required>
                </div>
                <div class="form-group">
                    <label>Password</label>
                    <input type="password" name="password" placeholder="Enter your password"
                           autocomplete="current-password" required>
                </div>
                <button type="submit" class="btn-primary">Log In</button>
            </form>
        </div>

        <!-- REGISTER FORM -->
        <div id="registerForm" style="<?= $tab === 'register' ? '' : 'display:none' ?>">
            <form method="POST" action="index.php">
                <input type="hidden" name="action" value="register">
                <div class="form-group">
                    <label>Full Name</label>
                    <input type="text" name="full_name" placeholder="Enter your full name"
                           value="<?= $tab === 'register' ? htmlspecialchars($_POST['full_name'] ?? '') : '' ?>"
                           autocomplete="name" required>
                </div>
                <div class="form-group">
                    <label>Username</label>
                    <input type="text" name="username" placeholder="Choose a username"
                           value="<?= $tab === 'register' ? htmlspecialchars($_POST['username'] ?? '') : '' ?>"
                           autocomplete="username" required>
                </div>
                <div class="form-group">
                    <label>Password</label>
                    <input type="password" name="password" placeholder="Min 4 characters"
                           autocomplete="new-password" required>
                </div>
                <div class="form-group">
                    <label>Confirm Password</label>
                    <input type="password" name="confirm_password" placeholder="Repeat password"
                           autocomplete="new-password" required>
                </div>
                <button type="submit" class="btn-primary">Create Account</button>
            </form>
        </div>
    </div>

    <p class="login-footer">© 2026 Water Intake Reminder App</p>

    <script>
    function switchTab(tab) {
        const loginForm    = document.getElementById('loginForm');
        const registerForm = document.getElementById('registerForm');
        const tabs         = document.querySelectorAll('.auth-tab');

        if (tab === 'login') {
            loginForm.style.display    = '';
            registerForm.style.display = 'none';
            tabs[0].classList.add('active');
            tabs[1].classList.remove('active');
        } else {
            loginForm.style.display    = 'none';
            registerForm.style.display = '';
            tabs[0].classList.remove('active');
            tabs[1].classList.add('active');
        }
    }
    </script>
</body>
</html>
