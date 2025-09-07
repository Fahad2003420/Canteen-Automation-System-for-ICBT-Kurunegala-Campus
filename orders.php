<?php
// orders.php
session_start();
require_once 'config.php';

// Check if user is cafeteria staff
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'cafeteria') {
    header("Location: Login.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Orders - Cafeteria</title>
    <link rel="stylesheet" href="../CaloriePredictionApp/css/cafeteria.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <!-- Navigation Bar -->
    <nav class="navbar">
        <div class="nav-container">
            <div class="nav-logo">
                <h2><i class="fas fa-utensils"></i> Cafeteria Panel</h2>
            </div>
            <ul class="nav-menu">
                <li class="nav-item">
                    <a href="cafeteria.php" class="nav-link">
                        <i class="fas fa-home"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a href="analytics.php" class="nav-link">
                        <i class="fas fa-chart-bar"></i> Analytics
                    </a>
                </li>
                <li class="nav-item">
                    <a href="orders.php" class="nav-link active">
                        <i class="fas fa-shopping-cart"></i> Orders
                    </a>
                </li>
                <li class="nav-item">
                    <a href="logout.php" class="nav-link">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </li>
            </ul>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
        <div class="content-header">
            <h1>Order Management</h1>
        </div>

        <div style="background: white; padding: 40px; border-radius: 15px; text-align: center; box-shadow: 0 5px 15px rgba(0,0,0,0.1);">
            <i class="fas fa-shopping-cart" style="font-size: 64px; color: #6c757d; margin-bottom: 20px;"></i>
            <h2>Order Management System</h2>
            <p style="color: #6c757d; margin: 20px 0;">This section will be developed to handle customer orders, order tracking, and order history.</p>
        </div>
    </div>
</body>
</html>
