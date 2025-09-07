<?php
// login.php
session_start();
require_once 'config.php';

$errors = [];
$success = "";

// Get cart count for navbar
$cartCount = 0;
if (isset($_SESSION['user_id'])) {
    try {
        $stmt = $pdo->prepare("SELECT SUM(quantity) FROM cart WHERE user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $cartCount = $stmt->fetchColumn() ?? 0;
    } catch (PDOException $e) {
        error_log("Cart count error: " . $e->getMessage());
    }
}

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    if ($_SESSION['user_type'] === 'cafeteria') {
        header("Location: cafeteria.php");
    } elseif ($_SESSION['user_type'] === 'admin') {
        header("Location: admin.php");
    } else {
        header("Location: home.php");
    }
    exit();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Sanitize input data
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // Validation
    if (empty($email)) {
        $errors['email'] = "Email is required";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = "Invalid email format";
    }

    if (empty($password)) {
        $errors['password'] = "Password is required";
    }

    // Check credentials if no validation errors
    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare("SELECT user_id, name, email, password, user_type, student_id, register_number, phone FROM users WHERE email = ? AND status = 'active'");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                // Login successful - create session
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['name'] = $user['name'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['user_type'] = $user['user_type'];
                $_SESSION['student_id'] = $user['student_id'];
                $_SESSION['register_number'] = $user['register_number'];
                $_SESSION['phone'] = $user['phone'];

                $success = "Login successful! Redirecting...";

                // Redirect based on user_type after 1 second
                if ($user['user_type'] === 'cafeteria') {
                    header("refresh:1;url=cafeteria.php");
                } elseif ($user['user_type'] === 'admin') {
                    header("refresh:1;url=admin.php");
                } else {
                    header("refresh:1;url=home.php");
                }
            } else {
                $errors['login'] = "Invalid email or password";
            }
        } catch(PDOException $e) {
            $errors['database'] = "Database error occurred. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>User Login</title>
    <link rel="stylesheet" href="../CaloriePredictionApp/css/Re_style.css" />
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/js/all.min.js"></script>
<style>  :root {
      --bg: #f9fafb;
      --white: #fff;
      --primary: #007bff;
      --secondary: #6c757d;
      --accent: #0056b3;
      --success: #28a745;
      --danger: #dc3545;
      --radius: 12px;
      --shadow: 0 8px 20px rgba(0,0,0,0.12);
      --font: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
      --card-bg: #ffffffdd;
      --text-primary: #212529;
      --text-secondary: #495057;
    }

   :root {
  --bg: #f9fafb;
  --white: #fff;
  --primary: #007bff;
  --secondary: #6c757d;
  --accent: #0056b3;
  --success: #28a745;
  --danger: #dc3545;
  --radius: 12px;
  --shadow: 0 8px 20px rgba(0,0,0,0.12);
  --font: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
  --card-bg: #ffffffdd;
  --text-primary: #212529;
  --text-secondary: #495057;
}

body {
  font-family: var(--font);
  background: linear-gradient(135deg, #667eea 0%, #ffffffff 100%);

  color: var(--text-primary);
  margin: 0;
}

.navbar {
  background: var(--white);
  box-shadow: var(--shadow);
  padding: 1rem 2rem;
  display: flex;
  justify-content: space-between;
  align-items: center;
  position: sticky;
  top: 0;
  z-index: 1000;
}

.nav-logo {
  font-size: 1.5rem;
  color: var(--primary);
  font-weight: 700;
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.nav-logo i {
  font-size: 1.7rem;
}

.nav-left,
.nav-right {
  display: flex;
  align-items: center;
  gap: 1rem;
}

.nav-left a,
.nav-right a {
  color: var(--secondary);
  text-decoration: none;
  font-size: 1rem;
  padding: 0.3rem 0.6rem;
  border-radius: var(--radius);
  transition: background 0.3s, color 0.3s;
}

.nav-left a:hover,
.nav-right a:hover {
  background: var(--primary);
  color: var(--white);
}

.user {
  color: var(--primary);
  display: flex;
  align-items: center;
  gap: 0.3rem;
}

.cart-icon {
  position: relative;
  cursor: pointer;
  color: var(--secondary);
  font-size: 1.3rem;
}

.cart-icon:hover {
  color: var(--accent);
}

.cart-badge {
  position: absolute;
  top: -8px;
  right: -12px;
  background: var(--danger);
  color: var(--white);
  font-size: 0.75rem;
  font-weight: 700;
  padding: 2px 6px;
  border-radius: 50%;
}
</style>

</head>
<body>
    <!-- Navigation Bar
    <nav class="navbar">
        <div class="nav-logo">
            <i class="fas fa-utensils"></i>
            ICBT Cafeteria
        </div>
        <div class="nav-left">
            <a href="index.php"><i class="fas fa-home"></i> Home</a>
            <a href="registration.php"><i class="fas fa-user-plus"></i> Register</a>
            <a href="login.php"><i class="fas fa-sign-in-alt"></i> Login</a>
        </div>
        <div class="nav-right">
            <div class="cart-icon" onclick="location.href='cart.php'">
                <i class="fas fa-shopping-cart"></i>
                <span class="cart-badge" id="cart-count"><?= intval($cartCount) ?></span>
            </div>
            <div class="user"><i class="fas fa-user-circle"></i> <?= htmlspecialchars(isset($_SESSION['name']) ? $_SESSION['name'] : 'Guest') ?></div>
            <a href="feedback.php"><i class="fas fa-comment-dots"></i> Feedback</a>
        </div>
    </nav> -->

    <div class="container">
        <div class="registration-form">
            <h2>User Login</h2>

            <?php if ($success): ?>
                <div class="success-message">
                    <?= htmlspecialchars($success) ?>
                </div>
            <?php endif; ?>

            <?php if (isset($errors['login'])): ?>
                <div class="error-message">
                    <?= htmlspecialchars($errors['login']) ?>
                </div>
            <?php endif; ?>

            <?php if (isset($errors['database'])): ?>
                <div class="error-message">
                    <?= htmlspecialchars($errors['database']) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="" id="loginForm">
                <div class="form-group">
                    <label for="email">Email Address *</label>
                    <input type="email" id="email" name="email" value="<?= htmlspecialchars($email ?? '') ?>" placeholder="Enter your email" />
                    <?php if (isset($errors['email'])): ?>
                        <span class="error"><?= htmlspecialchars($errors['email']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="password">Password *</label>
                    <input type="password" id="password" name="password" placeholder="Enter your password" />
                    <?php if (isset($errors['password'])): ?>
                        <span class="error"><?= htmlspecialchars($errors['password']) ?></span>
                    <?php endif; ?>
                </div>

                <button type="submit" class="submit-btn">Login</button>

                <div class="form-links">
                    <p>Don't have an account? <a href="registration.php">Register here</a></p>
                    <p><a href="forgot_password.php">Forgot Password?</a></p>
                </div>
            </form>
        </div>
    </div>

    <script src="../CaloriePredictionApp/js/Login_script.js"></script>
</body>
</html>
