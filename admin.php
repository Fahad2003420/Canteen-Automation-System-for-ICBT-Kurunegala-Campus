<?php
session_start();
require_once 'config.php';

// Simple admin authentication check (improve as needed)
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header('Location: login.php');
    exit;
}

// Fetch all users
$users = $pdo->query('SELECT * FROM users ORDER BY created_at DESC')->fetchAll();

// Fetch all foods
$foods = $pdo->query('SELECT * FROM foods ORDER BY created_at DESC')->fetchAll();

// Fetch all cart items with user & food info
$cartItems = $pdo->query("
    SELECT c.*, u.name AS user_name, f.food_name FROM cart c
    JOIN users u ON c.user_id = u.user_id
    JOIN foods f ON c.food_id = f.id
    ORDER BY c.added_at DESC
")->fetchAll();

// Fetch all purchases/orders with user info
$purchases = $pdo->query("
    SELECT p.*, u.name AS user_name FROM purchases p
    JOIN users u ON p.user_id = u.user_id
    ORDER BY p.purchased_at DESC
")->fetchAll();

// Fetch all purchase items grouped by purchase_id
$purchaseItems = [];
if ($purchases) {
    $purchaseIds = implode(',', array_column($purchases, 'purchase_id'));
    $stmt = $pdo->query("SELECT pi.*, f.food_name FROM purchase_items pi JOIN foods f ON pi.food_id = f.id WHERE pi.purchase_id IN ($purchaseIds)");
    $items = $stmt->fetchAll();
    foreach ($items as $item) {
        $purchaseItems[$item['purchase_id']][] = $item;
    }
}

// Fetch all feedback entries with user and food info
$feedbacks = $pdo->query("
    SELECT fb.*, u.name AS user_name, f.food_name FROM feedback fb
    JOIN users u ON fb.user_id = u.user_id
    JOIN foods f ON fb.food_id = f.id
    ORDER BY fb.created_at DESC
")->fetchAll();

// Analytics Data
$totalUsers = $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$totalOrders = $pdo->query("SELECT COUNT(*) FROM purchases WHERE order_state != 'cancelled'")->fetchColumn();
$totalStudents = $pdo->query("SELECT COUNT(*) FROM users WHERE user_type = 'student'")->fetchColumn();
$totalOthers = $pdo->query("SELECT COUNT(*) FROM users WHERE user_type = 'other'")->fetchColumn();
$totalActiveFood = $pdo->query("SELECT COUNT(*) FROM foods WHERE status = 'show'")->fetchColumn();
$totalRevenue = $pdo->query("SELECT SUM(pi.total_price) FROM purchase_items pi JOIN purchases p ON pi.purchase_id = p.purchase_id WHERE p.order_state != 'cancelled'")->fetchColumn();

// Monthly orders data for chart
$monthlyOrders = $pdo->query("SELECT DATE_FORMAT(purchased_at, '%Y-%m') AS month, COUNT(*) AS count FROM purchases WHERE order_state != 'cancelled' GROUP BY month ORDER BY month")->fetchAll();

// Best selling foods data
$bestSellingFoods = $pdo->query("
    SELECT f.food_name, SUM(pi.quantity) as total_quantity, SUM(pi.total_price) as total_revenue
    FROM purchase_items pi
    JOIN foods f ON pi.food_id = f.id
    JOIN purchases p ON pi.purchase_id = p.purchase_id
    WHERE p.order_state != 'cancelled'
    GROUP BY pi.food_id, f.food_name
    ORDER BY total_quantity DESC
    LIMIT 10
")->fetchAll();

// User registration trends by month
$userRegistrationTrends = $pdo->query("SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, COUNT(*) AS count FROM users GROUP BY month ORDER BY month")->fetchAll();

// Daily orders for last 30 days
$dailyOrders = $pdo->query("
    SELECT DATE(purchased_at) as order_date, COUNT(*) as count 
    FROM purchases 
    WHERE purchased_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) AND order_state != 'cancelled'
    GROUP BY DATE(purchased_at) 
    ORDER BY order_date
")->fetchAll();

// Top rated foods
$topRatedFoods = $pdo->query("
    SELECT f.food_name, AVG(fb.rating) as avg_rating, COUNT(fb.rating) as review_count
    FROM feedback fb
    JOIN foods f ON fb.food_id = f.id
    GROUP BY fb.food_id, f.food_name
    HAVING review_count >= 3
    ORDER BY avg_rating DESC, review_count DESC
    LIMIT 5
")->fetchAll();

// Handle adding a new cafeteria user
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_cafeteria'])) {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $user_type = 'other';
    $registration_number = trim($_POST['registration_number'] ?? '');

    $errors = [];
    
    // Enhanced server-side validation
    if (empty($name)) {
        $errors[] = 'Name is required';
    } elseif (strlen($name) < 2) {
        $errors[] = 'Name must be at least 2 characters';
    } elseif (preg_match('/[0-9]/', $name)) {
        $errors[] = 'Name cannot contain numbers';
    }
    
    if (empty($email)) {
        $errors[] = 'Email is required';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Invalid email format';
    }
    
    if (empty($phone)) {
        $errors[] = 'Phone number is required';
    } elseif (!preg_match('/^[0-9+\-\s()]{10,15}$/', $phone)) {
        $errors[] = 'Invalid phone number format';
    }
    
    if (empty($password)) {
        $errors[] = 'Password is required';
    } elseif (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters';
    } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]/', $password)) {
        $errors[] = 'Password must contain uppercase, lowercase, number and special character';
    }
    
    if (empty($registration_number)) {
        $errors[] = 'Registration number is required';
    }

    if (empty($errors)) {
        // Check for duplicate email or registration number
        $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = ? OR registration_number = ?");
        $checkStmt->execute([$email, $registration_number]);
        
        if ($checkStmt->fetchColumn() > 0) {
            $errors[] = 'Email or registration number already exists';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            try {
                $stmt = $pdo->prepare("INSERT INTO users (name, user_type, registration_number, email, phone, password) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$name, $user_type, $registration_number, $email, $phone, $hash]);
                $message = 'Cafeteria user added successfully!';
                $messageType = 'success';
            } catch (PDOException $e) {
                $errors[] = 'Database error: ' . $e->getMessage();
            }
        }
    }
    
    if (!empty($errors)) {
        $message = implode('. ', $errors);
        $messageType = 'error';
    }
}

// Handle cancelling an order
if (isset($_GET['cancel_order_id'])) {
    $orderId = intval($_GET['cancel_order_id']);
    $stmt = $pdo->prepare("UPDATE purchases SET order_state = 'cancelled' WHERE purchase_id = ?");
    $stmt->execute([$orderId]);
    header('Location: admin.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>ICBT Cafeteria - Admin Dashboard</title>
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" />
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>

<style>
  :root {
    --primary: #2563eb;
    --primary-dark: #1d4ed8;
    --primary-light: #3b82f6;
    --secondary: #64748b;
    --success: #10b981;
    --warning: #f59e0b;
    --danger: #ef4444;
    --info: #3b82f6;
    --dark: #1e293b;
    --light: #f8fafc;
    --white: #ffffff;
    --border: #e2e8f0;
    --shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
    --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
    --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
    --radius: 12px;
    --font: 'Segoe UI', system-ui, -apple-system, sans-serif;
    --gradient-primary: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    --gradient-success: linear-gradient(135deg, #4ade80 0%, #22c55e 100%);
    --gradient-warning: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
    --gradient-danger: linear-gradient(135deg, #f87171 0%, #ef4444 100%);
  }

  * {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
  }

  body {
    font-family: var(--font);
    background: linear-gradient(135deg, #f0f4f8 0%, #e8f1fd 100%);
    color: var(--dark);
    line-height: 1.6;
    min-height: 100vh;
  }

  /* Animated background pattern */
  body::before {
    content: '';
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: 
      radial-gradient(circle at 20% 80%, rgba(59, 130, 246, 0.1) 0%, transparent 50%),
      radial-gradient(circle at 80% 20%, rgba(16, 185, 129, 0.1) 0%, transparent 50%),
      radial-gradient(circle at 40% 40%, rgba(245, 158, 11, 0.1) 0%, transparent 50%);
    z-index: -1;
    animation: backgroundFloat 20s ease-in-out infinite;
  }

  @keyframes backgroundFloat {
    0%, 100% { transform: translate(0, 0) rotate(0deg); }
    33% { transform: translate(30px, -30px) rotate(120deg); }
    66% { transform: translate(-20px, 20px) rotate(240deg); }
  }

  /* Header */
  .header {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-bottom: 1px solid rgba(226, 232, 240, 0.3);
    box-shadow: var(--shadow-lg);
    position: sticky;
    top: 0;
    z-index: 100;
    transition: all 0.3s ease;
  }

  .header-content {
    max-width: 1400px;
    margin: 0 auto;
    padding: 1.2rem 2rem;
    display: flex;
    justify-content: space-between;
    align-items: center;
  }

  .header h1 {
    background: var(--gradient-primary);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    font-size: 1.75rem;
    font-weight: 700;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .header h1 i {
    background: var(--gradient-primary);
    border-radius: 50%;
    padding: 0.5rem;
    color: white;
    font-size: 1.2rem;
    animation: pulse 2s infinite;
  }

  @keyframes pulse {
    0% { transform: scale(1); }
    50% { transform: scale(1.05); }
    100% { transform: scale(1); }
  }

  .header-actions {
    display: flex;
    gap: 1rem;
    align-items: center;
  }

  .btn {
    padding: 0.75rem 1.5rem;
    border-radius: var(--radius);
    border: none;
    font-size: 0.875rem;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    position: relative;
    overflow: hidden;
  }

  .btn::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
    transition: left 0.5s;
  }

  .btn:hover::before {
    left: 100%;
  }

  .btn-primary {
    background: var(--gradient-primary);
    color: var(--white);
    box-shadow: 0 4px 15px rgba(59, 130, 246, 0.4);
  }

  .btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(59, 130, 246, 0.6);
  }

  .btn-danger {
    background: var(--gradient-danger);
    color: var(--white);
    padding: 0.5rem 1rem;
    font-size: 0.8rem;
    box-shadow: 0 4px 15px rgba(239, 68, 68, 0.4);
  }

  .btn-danger:hover {
    transform: translateY(-1px);
    box-shadow: 0 6px 20px rgba(239, 68, 68, 0.6);
  }

  .btn-pdf {
    background: var(--gradient-warning);
    color: var(--white);
    box-shadow: 0 4px 15px rgba(245, 158, 11, 0.4);
  }

  .btn-pdf:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(245, 158, 11, 0.6);
  }

  /* Main Container */
  .container {
    max-width: 1400px;
    margin: 0 auto;
    padding: 2rem;
  }

  /* Enhanced Stats Grid */
  .stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 2rem;
    margin-bottom: 3rem;
  }

  .stat-card {
    background: rgba(255, 255, 255, 0.9);
    backdrop-filter: blur(20px);
    border-radius: var(--radius);
    padding: 2rem;
    box-shadow: var(--shadow-lg);
    border: 1px solid rgba(255, 255, 255, 0.2);
    transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
    position: relative;
    overflow: hidden;
  }

  .stat-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 4px;
    background: var(--gradient-primary);
    transform: scaleX(0);
    transition: transform 0.3s ease;
    transform-origin: left;
  }

  .stat-card:hover::before {
    transform: scaleX(1);
  }

  .stat-card:hover {
    transform: translateY(-8px);
    box-shadow: var(--shadow-xl);
  }

  .stat-card.success::before { background: var(--gradient-success); }
  .stat-card.warning::before { background: var(--gradient-warning); }
  .stat-card.info::before { background: var(--gradient-primary); }
  .stat-card.danger::before { background: var(--gradient-danger); }

  .stat-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1rem;
  }

  .stat-title {
    font-size: 0.9rem;
    color: var(--secondary);
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
  }

  .stat-icon {
    width: 3rem;
    height: 3rem;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
    position: relative;
    overflow: hidden;
  }

  .stat-icon::before {
    content: '';
    position: absolute;
    width: 100%;
    height: 100%;
    background: inherit;
    opacity: 0.1;
    border-radius: inherit;
  }

  .stat-icon.primary { background: var(--gradient-primary); color: white; }
  .stat-icon.success { background: var(--gradient-success); color: white; }
  .stat-icon.warning { background: var(--gradient-warning); color: white; }
  .stat-icon.info { background: var(--gradient-primary); color: white; }
  .stat-icon.danger { background: var(--gradient-danger); color: white; }

  .stat-value {
    font-size: 2.5rem;
    font-weight: 800;
    color: var(--dark);
    margin-bottom: 0.5rem;
    background: var(--gradient-primary);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
  }

  .stat-change {
    font-size: 0.8rem;
    color: var(--success);
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 0.3rem;
  }

  /* Enhanced Charts Grid */
  .charts-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(450px, 1fr));
    gap: 2rem;
    margin-bottom: 3rem;
  }

  .chart-card {
    background: rgba(255, 255, 255, 0.9);
    backdrop-filter: blur(20px);
    border-radius: var(--radius);
    padding: 2rem;
    box-shadow: var(--shadow-lg);
    border: 1px solid rgba(255, 255, 255, 0.2);
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
  }

  .chart-card::before {
    content: '';
    position: absolute;
    top: -2px;
    left: -2px;
    right: -2px;
    bottom: -2px;
    background: var(--gradient-primary);
    border-radius: var(--radius);
    z-index: -1;
    opacity: 0;
    transition: opacity 0.3s ease;
  }

  .chart-card:hover::before {
    opacity: 0.1;
  }

  .chart-card:hover {
    transform: translateY(-4px);
    box-shadow: var(--shadow-xl);
  }

  .chart-header {
    margin-bottom: 1.5rem;
    display: flex;
    justify-content: space-between;
    align-items: center;
  }

  .chart-title {
    font-size: 1.2rem;
    font-weight: 700;
    color: var(--dark);
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .chart-title::before {
    content: '';
    width: 4px;
    height: 20px;
    background: var(--gradient-primary);
    border-radius: 2px;
  }

  .chart-container {
    position: relative;
    height: 350px;
  }

  /* Enhanced Data Tables */
  .data-section {
    background: rgba(255, 255, 255, 0.9);
    backdrop-filter: blur(20px);
    border-radius: var(--radius);
    box-shadow: var(--shadow-lg);
    margin-bottom: 2rem;
    overflow: hidden;
    border: 1px solid rgba(255, 255, 255, 0.2);
    transition: all 0.3s ease;
  }

  .data-section:hover {
    box-shadow: var(--shadow-xl);
  }

  .section-header {
    padding: 2rem;
    background: var(--gradient-primary);
    color: white;
    display: flex;
    justify-content: space-between;
    align-items: center;
  }

  .section-title {
    font-size: 1.3rem;
    font-weight: 700;
    display: flex;
    align-items: center;
    gap: 0.75rem;
  }

  .table-container {
    overflow-x: auto;
    max-height: 600px;
    overflow-y: auto;
  }

  .table {
    width: 100%;
    border-collapse: collapse;
  }

  .table th,
  .table td {
    padding: 1rem;
    text-align: left;
    border-bottom: 1px solid var(--border);
    transition: all 0.2s ease;
  }

  .table th {
    background: rgba(248, 250, 252, 0.8);
    font-weight: 700;
    color: var(--dark);
    font-size: 0.85rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    position: sticky;
    top: 0;
    z-index: 10;
  }

  .table tr {
    transition: all 0.2s ease;
  }

  .table tr:hover {
    background: linear-gradient(90deg, rgba(59, 130, 246, 0.1) 0%, rgba(59, 130, 246, 0.05) 100%);
    transform: scale(1.01);
  }

  /* Enhanced Badges */
  .badge {
    padding: 0.4rem 0.8rem;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    transition: all 0.2s ease;
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
  }

  .badge::before {
    content: '';
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
  }

  .badge-success {
    background: linear-gradient(135deg, rgba(34, 197, 94, 0.15) 0%, rgba(16, 185, 129, 0.15) 100%);
    color: var(--success);
    border: 1px solid rgba(34, 197, 94, 0.2);
  }

  .badge-warning {
    background: linear-gradient(135deg, rgba(245, 158, 11, 0.15) 0%, rgba(251, 191, 36, 0.15) 100%);
    color: var(--warning);
    border: 1px solid rgba(245, 158, 11, 0.2);
  }

  .badge-danger {
    background: linear-gradient(135deg, rgba(239, 68, 68, 0.15) 0%, rgba(248, 113, 113, 0.15) 100%);
    color: var(--danger);
    border: 1px solid rgba(239, 68, 68, 0.2);
  }

  .badge-info {
    background: linear-gradient(135deg, rgba(59, 130, 246, 0.15) 0%, rgba(99, 102, 241, 0.15) 100%);
    color: var(--info);
    border: 1px solid rgba(59, 130, 246, 0.2);
  }

  /* Enhanced Modal Styles */
  .modal {
    display: none;
    position: fixed;
    z-index: 1000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.6);
    backdrop-filter: blur(10px);
    animation: modalFadeIn 0.3s ease;
  }

  .modal.show {
    display: flex;
    align-items: center;
    justify-content: center;
  }

  .modal-content {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: var(--radius);
    padding: 2.5rem;
    width: 90%;
    max-width: 600px;
    box-shadow: var(--shadow-xl);
    animation: modalSlideIn 0.4s cubic-bezier(0.4, 0, 0.2, 1);
    position: relative;
    border: 1px solid rgba(255, 255, 255, 0.2);
  }

  .modal-header {
    margin-bottom: 2rem;
    text-align: center;
  }

  .modal-title {
    font-size: 1.5rem;
    font-weight: 700;
    background: var(--gradient-primary);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    margin-bottom: 0.5rem;
  }

  .modal-subtitle {
    color: var(--secondary);
    font-size: 0.9rem;
  }

  .modal-close {
    position: absolute;
    top: 1rem;
    right: 1rem;
    background: none;
    border: none;
    font-size: 1.5rem;
    color: var(--secondary);
    cursor: pointer;
    padding: 0.5rem;
    border-radius: 50%;
    transition: all 0.2s ease;
  }

  .modal-close:hover {
    background: rgba(239, 68, 68, 0.1);
    color: var(--danger);
    transform: rotate(90deg);
  }

  /* Enhanced Form Styles */
  .form-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 1.5rem;
    margin-bottom: 2rem;
  }

  .form-group {
    position: relative;
  }

  .form-label {
    display: block;
    margin-bottom: 0.5rem;
    font-weight: 600;
    color: var(--dark);
    font-size: 0.9rem;
    transition: all 0.2s ease;
  }

  .form-input {
    width: 100%;
    padding: 0.9rem 1rem;
    border: 2px solid var(--border);
    border-radius: var(--radius);
    font-size: 0.9rem;
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    background: rgba(255, 255, 255, 0.8);
    backdrop-filter: blur(10px);
  }

  .form-input:focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.1);
    transform: translateY(-2px);
    background: rgba(255, 255, 255, 0.95);
  }

  .form-input:valid {
    border-color: var(--success);
  }

  .form-input:invalid:not(:placeholder-shown) {
    border-color: var(--danger);
    animation: shake 0.5s ease-in-out;
  }

  @keyframes shake {
    0%, 100% { transform: translateX(0); }
    25% { transform: translateX(-5px); }
    75% { transform: translateX(5px); }
  }

  /* Validation styles */
  .form-error {
    color: var(--danger);
    font-size: 0.8rem;
    margin-top: 0.3rem;
    display: none;
    opacity: 0;
    transform: translateY(-10px);
    transition: all 0.3s ease;
  }

  .form-error.show {
    display: block;
    opacity: 1;
    transform: translateY(0);
  }

  .form-success {
    color: var(--success);
    font-size: 0.8rem;
    margin-top: 0.3rem;
    display: none;
    opacity: 0;
    transform: translateY(-10px);
    transition: all 0.3s ease;
  }

  .form-success.show {
    display: block;
    opacity: 1;
    transform: translateY(0);
  }

  /* Enhanced Message */
  .message {
    padding: 1.2rem 1.5rem;
    border-radius: var(--radius);
    margin-bottom: 2rem;
    display: flex;
    align-items: center;
    gap: 0.8rem;
    font-weight: 600;
    animation: messageSlideIn 0.5s ease;
    backdrop-filter: blur(10px);
  }

  .message.success {
    background: linear-gradient(135deg, rgba(34, 197, 94, 0.1) 0%, rgba(16, 185, 129, 0.1) 100%);
    border: 1px solid rgba(34, 197, 94, 0.3);
    color: var(--success);
  }

  .message.error {
    background: linear-gradient(135deg, rgba(239, 68, 68, 0.1) 0%, rgba(248, 113, 113, 0.1) 100%);
    border: 1px solid rgba(239, 68, 68, 0.3);
    color: var(--danger);
  }

  /* Enhanced Animations */
  @keyframes modalFadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
  }

  @keyframes modalSlideIn {
    from { 
      opacity: 0;
      transform: translateY(-50px) scale(0.9);
    }
    to { 
      opacity: 1;
      transform: translateY(0) scale(1);
    }
  }

  @keyframes messageSlideIn {
    from {
      opacity: 0;
      transform: translateX(-50px);
    }
    to {
      opacity: 1;
      transform: translateX(0);
    }
  }

  /* Loading spinner */
  .loading-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.8);
    backdrop-filter: blur(10px);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 2000;
  }

  .loading-overlay.show {
    display: flex;
  }

  .spinner {
    width: 60px;
    height: 60px;
    border: 4px solid rgba(255, 255, 255, 0.3);
    border-top: 4px solid white;
    border-radius: 50%;
    animation: spin 1s linear infinite;
  }

  @keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
  }

  /* Rating stars */
  .rating {
    color: #fbbf24;
    display: flex;
    gap: 2px;
  }

  .rating i {
    transition: all 0.2s ease;
  }

  .rating:hover i {
    transform: scale(1.1);
  }

  /* Responsive */
  @media (max-width: 1024px) {
    .charts-grid {
      grid-template-columns: 1fr;
    }
  }

  @media (max-width: 768px) {
    .container {
      padding: 1rem;
    }
    
    .header-content {
      padding: 1rem;
      flex-direction: column;
      gap: 1rem;
    }
    
    .stats-grid {
      grid-template-columns: 1fr;
      gap: 1rem;
    }
    
    .charts-grid {
      grid-template-columns: 1fr;
      gap: 1rem;
    }

    .form-grid {
      grid-template-columns: 1fr;
    }

    .table-container {
      font-size: 0.8rem;
    }

    .table th,
    .table td {
      padding: 0.5rem;
    }
  }

  /* Print styles */
  @media print {
    .header-actions,
    .btn,
    .modal {
      display: none !important;
    }
    
    body {
      background: white;
    }

    .container {
      max-width: none;
      padding: 0;
    }

    .data-section,
    .chart-card,
    .stat-card {
      break-inside: avoid;
      box-shadow: none;
      border: 1px solid #ddd;
    }
  }
</style>
</head>
<body>
  <!-- Loading Overlay -->
  <div id="loadingOverlay" class="loading-overlay">
    <div class="spinner"></div>
  </div>

  <!-- Header -->
  <header class="header">
    <div class="header-content">
      <h1><i class="fas fa-utensils"></i> ICBT Cafeteria Admin</h1>
      <div class="header-actions">
        <button class="btn btn-pdf" onclick="generatePDF()">
          <i class="fas fa-file-pdf"></i> Export PDF
        </button>
        <button class="btn btn-primary" onclick="openAddUserModal()">
          <i class="fas fa-user-plus"></i> Add User
        </button>
        <a href="logout.php" class="btn btn-danger">
          <i class="fas fa-sign-out-alt"></i> Logout
        </a>
      </div>
    </div>
  </header>

  <!-- Main Container -->
  <div class="container" id="mainContent">
    <?php if (!empty($message)): ?>
      <div class="message <?= $messageType ?>">
        <i class="fas <?= $messageType === 'success' ? 'fa-check-circle' : 'fa-exclamation-triangle' ?>"></i>
        <?= htmlspecialchars($message) ?>
      </div>
    <?php endif; ?>

    <!-- Statistics Cards -->
    <div class="stats-grid">
      <div class="stat-card primary">
        <div class="stat-header">
          <div class="stat-title">Total Users</div>
          <div class="stat-icon primary">
            <i class="fas fa-users"></i>
          </div>
        </div>
        <div class="stat-value" data-target="<?= $totalUsers ?>"><?= $totalUsers ?></div>
        <div class="stat-change">
          <i class="fas fa-arrow-up"></i> Active registered users
        </div>
      </div>

      <div class="stat-card success">
        <div class="stat-header">
          <div class="stat-title">Active Orders</div>
          <div class="stat-icon success">
            <i class="fas fa-shopping-cart"></i>
          </div>
        </div>
        <div class="stat-value" data-target="<?= $totalOrders ?>"><?= $totalOrders ?></div>
        <div class="stat-change">
          <i class="fas fa-arrow-up"></i> Non-cancelled orders
        </div>
      </div>

      <div class="stat-card warning">
        <div class="stat-header">
          <div class="stat-title">Students</div>
          <div class="stat-icon warning">
            <i class="fas fa-graduation-cap"></i>
          </div>
        </div>
        <div class="stat-value" data-target="<?= $totalStudents ?>"><?= $totalStudents ?></div>
        <div class="stat-change">
          <i class="fas fa-users"></i> Student accounts
        </div>
      </div>

      <div class="stat-card info">
        <div class="stat-header">
          <div class="stat-title">Staff/Others</div>
          <div class="stat-icon info">
            <i class="fas fa-id-badge"></i>
          </div>
        </div>
        <div class="stat-value" data-target="<?= $totalOthers ?>"><?= $totalOthers ?></div>
        <div class="stat-change">
          <i class="fas fa-briefcase"></i> Staff accounts
        </div>
      </div>

      <div class="stat-card danger">
        <div class="stat-header">
          <div class="stat-title">Active Menu Items</div>
          <div class="stat-icon danger">
            <i class="fas fa-utensils"></i>
          </div>
        </div>
        <div class="stat-value" data-target="<?= $totalActiveFood ?>"><?= $totalActiveFood ?></div>
        <div class="stat-change">
          <i class="fas fa-eye"></i> Visible food items
        </div>
      </div>

      <div class="stat-card success">
        <div class="stat-header">
          <div class="stat-title">Total Revenue</div>
          <div class="stat-icon success">
            <i class="fas fa-dollar-sign"></i>
          </div>
        </div>
        <div class="stat-value">Rs <?= number_format($totalRevenue ?? 0, 0) ?></div>
        <div class="stat-change">
          <i class="fas fa-chart-line"></i> Total earnings
        </div>
      </div>
    </div>

    <!-- Charts Section -->
    <div class="charts-grid">
      <!-- User Type Distribution -->
      <div class="chart-card">
        <div class="chart-header">
          <h3 class="chart-title">
            <i class="fas fa-chart-pie"></i>
            User Type Distribution
          </h3>
        </div>
        <div class="chart-container">
          <canvas id="userTypeChart"></canvas>
        </div>
      </div>

      <!-- Best Selling Foods -->
      <div class="chart-card">
        <div class="chart-header">
          <h3 class="chart-title">
            <i class="fas fa-chart-bar"></i>
            Top 10 Best Selling Foods
          </h3>
        </div>
        <div class="chart-container">
          <canvas id="bestSellingChart"></canvas>
        </div>
      </div>

      <!-- Monthly Orders Trend -->
      <div class="chart-card">
        <div class="chart-header">
          <h3 class="chart-title">
            <i class="fas fa-chart-line"></i>
            Monthly Orders Trend
          </h3>
        </div>
        <div class="chart-container">
          <canvas id="monthlyOrdersChart"></canvas>
        </div>
      </div>

      <!-- User Registration Trends -->
      <div class="chart-card">
        <div class="chart-header">
          <h3 class="chart-title">
            <i class="fas fa-users"></i>
            User Registration Trends
          </h3>
        </div>
        <div class="chart-container">
          <canvas id="registrationTrendChart"></canvas>
        </div>
      </div>

      <!-- Daily Orders (Last 30 Days) -->
      <div class="chart-card">
        <div class="chart-header">
          <h3 class="chart-title">
            <i class="fas fa-calendar-day"></i>
            Daily Orders (Last 30 Days)
          </h3>
        </div>
        <div class="chart-container">
          <canvas id="dailyOrdersChart"></canvas>
        </div>
      </div>

      <!-- Top Rated Foods -->
      <div class="chart-card">
        <div class="chart-header">
          <h3 class="chart-title">
            <i class="fas fa-star"></i>
            Top Rated Foods
          </h3>
        </div>
        <div class="chart-container">
          <canvas id="topRatedChart"></canvas>
        </div>
      </div>
    </div>

    <!-- Users Section -->
    <div class="data-section">
      <div class="section-header">
        <h2 class="section-title">
          <i class="fas fa-users"></i> Users Management
        </h2>
        <span style="color: rgba(255,255,255,0.8); font-size: 0.9rem;">Total: <?= count($users) ?> users</span>
      </div>
      <div class="table-container">
        <table class="table">
          <thead>
            <tr>
              <th>ID</th>
              <th>Name</th>
              <th>Type</th>
              <th>Student ID</th>
              <th>Registration Number</th>
              <th>Email</th>
              <th>Phone</th>
              <th>Created At</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($users as $u): ?>
            <tr>
              <td>#<?= $u['user_id'] ?></td>
              <td>
                <strong><?= htmlspecialchars($u['name']) ?></strong>
              </td>
              <td>
                <span class="badge badge-<?= $u['user_type'] === 'student' ? 'warning' : 'info' ?>">
                  <?= htmlspecialchars($u['user_type']) ?>
                </span>
              </td>
              <td><?= htmlspecialchars($u['student_id'] ?? '-') ?></td>
              <td><?= htmlspecialchars($u['registration_number'] ?? '-') ?></td>
              <td><?= htmlspecialchars($u['email']) ?></td>
              <td><?= htmlspecialchars($u['phone']) ?></td>
              <td><?= date('M d, Y', strtotime($u['created_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Orders Section -->
    <div class="data-section">
      <div class="section-header">
        <h2 class="section-title">
          <i class="fas fa-shopping-cart"></i> Orders & Purchases
        </h2>
        <span style="color: rgba(255,255,255,0.8); font-size: 0.9rem;">Total: <?= count($purchases) ?> orders</span>
      </div>
      <div class="table-container">
        <table class="table">
          <thead>
            <tr>
              <th>Order ID</th>
              <th>Customer</th>
              <th>Status</th>
              <th>Items</th>
              <th>Date</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($purchases as $p): ?>
            <tr>
              <td><strong>#<?= $p['purchase_id'] ?></strong></td>
              <td><?= htmlspecialchars($p['user_name']) ?></td>
              <td>
                <span class="badge badge-<?= $p['order_state'] === 'confirmed' ? 'success' : ($p['order_state'] === 'cancelled' ? 'danger' : 'info') ?>">
                  <?= ucfirst($p['order_state']) ?>
                </span>
              </td>
              <td>
                <?php if (!empty($purchaseItems[$p['purchase_id']])): ?>
                  <div style="max-width: 300px;">
                    <?php foreach (array_slice($purchaseItems[$p['purchase_id']], 0, 3) as $item): ?>
                      <div style="font-size: 0.8em; margin-bottom: 2px;">
                        <?= htmlspecialchars($item['food_name']) ?> (<?= $item['quantity'] ?>x)
                      </div>
                    <?php endforeach; ?>
                    <?php if (count($purchaseItems[$p['purchase_id']]) > 3): ?>
                      <div style="font-size: 0.8em; color: var(--secondary);">
                        +<?= count($purchaseItems[$p['purchase_id']]) - 3 ?> more items
                      </div>
                    <?php endif; ?>
                  </div>
                <?php endif; ?>
              </td>
              <td><?= date('M d, Y H:i', strtotime($p['purchased_at'])) ?></td>
              <td>
                <?php if ($p['order_state'] !== 'cancelled'): ?>
                  <a href="admin.php?cancel_order_id=<?= $p['purchase_id'] ?>" 
                     class="btn-danger" 
                     onclick="return confirm('Are you sure you want to cancel this order?')">
                    <i class="fas fa-times"></i> Cancel
                  </a>
                <?php else: ?>
                  <span class="badge badge-danger">Cancelled</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Food Items Section -->
    <div class="data-section">
      <div class="section-header">
        <h2 class="section-title">
          <i class="fas fa-utensils"></i> Food Menu
        </h2>
        <span style="color: rgba(255,255,255,0.8); font-size: 0.9rem;">Total: <?= count($foods) ?> items</span>
      </div>
      <div class="table-container">
        <table class="table">
          <thead>
            <tr>
              <th>ID</th>
              <th>Name</th>
              <th>Price</th>
              <th>Type</th>
              <th>Calories</th>
              <th>Health</th>
              <th>Status</th>
              <th>Updated</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($foods as $f): ?>
            <tr>
              <td>#<?= $f['id'] ?></td>
              <td><strong><?= htmlspecialchars($f['food_name']) ?></strong></td>
              <td><strong>Rs <?= number_format($f['price'], 2) ?></strong></td>
              <td>
                <span class="badge badge-info">
                  <?= ucfirst($f['meal_type']) ?>
                </span>
              </td>
              <td><?= intval($f['calories']) ?> cal</td>
              <td>
                <span class="badge badge-<?= $f['health_status'] === 'healthy' ? 'success' : 'warning' ?>">
                  <?= ucfirst(str_replace('_', ' ', $f['health_status'])) ?>
                </span>
              </td>
              <td>
                <span class="badge badge-<?= $f['status'] === 'show' ? 'success' : 'danger' ?>">
                  <?= ucfirst($f['status']) ?>
                </span>
              </td>
              <td><?= date('M d, Y', strtotime($f['updated_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Feedback Section -->
    <div class="data-section">
      <div class="section-header">
        <h2 class="section-title">
          <i class="fas fa-comments"></i> Customer Feedback
        </h2>
        <span style="color: rgba(255,255,255,0.8); font-size: 0.9rem;">Total: <?= count($feedbacks) ?> reviews</span>
      </div>
      <div class="table-container">
        <table class="table">
          <thead>
            <tr>
              <th>ID</th>
              <th>Customer</th>
              <th>Food Item</th>
              <th>Rating</th>
              <th>Feedback</th>
              <th>Reply</th>
              <th>Date</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($feedbacks as $f): ?>
            <tr>
              <td>#<?= $f['feedback_id'] ?></td>
              <td><?= htmlspecialchars($f['user_name']) ?></td>
              <td><strong><?= htmlspecialchars($f['food_name']) ?></strong></td>
              <td>
                <div class="rating">
                  <?php for ($i = 1; $i <= 5; $i++): ?>
                    <i class="fas fa-star<?= $i <= $f['rating'] ? '' : ' opacity-25' ?>"></i>
                  <?php endfor; ?>
                </div>
              </td>
              <td style="max-width: 200px; word-wrap: break-word;">
                <?= nl2br(htmlspecialchars($f['feedback'])) ?>
              </td>
              <td style="max-width: 200px; word-wrap: break-word;">
                <?= $f['reply'] ? nl2br(htmlspecialchars($f['reply'])) : '<span style="color: var(--secondary);">No reply</span>' ?>
              </td>
              <td><?= date('M d, Y', strtotime($f['created_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Add User Modal -->
  <div id="addUserModal" class="modal">
    <div class="modal-content">
      <button class="modal-close" onclick="closeAddUserModal()">&times;</button>
      <div class="modal-header">
        <h2 class="modal-title">Add New Cafeteria User</h2>
        <p class="modal-subtitle">Create a new staff or cafeteria worker account</p>
      </div>
      <form method="post" id="addUserForm" novalidate>
        <div class="form-grid">
          <div class="form-group">
            <label class="form-label" for="name">Full Name *</label>
            <input type="text" class="form-input" id="name" name="name" required 
                   pattern="[A-Za-z\s]{2,50}" 
                   placeholder="Enter full name">
            <div class="form-error" id="nameError"></div>
            <div class="form-success" id="nameSuccess">✓ Name looks good!</div>
          </div>
          
          <div class="form-group">
            <label class="form-label" for="email">Email Address *</label>
            <input type="email" class="form-input" id="email" name="email" required 
                   placeholder="user@example.com">
            <div class="form-error" id="emailError"></div>
            <div class="form-success" id="emailSuccess">✓ Valid email address!</div>
          </div>
          
          <div class="form-group">
            <label class="form-label" for="phone">Phone Number *</label>
            <input type="tel" class="form-input" id="phone" name="phone" required 
                   pattern="[0-9+\-\s()]{10,15}" 
                   placeholder="+94 71 234 5678">
            <div class="form-error" id="phoneError"></div>
            <div class="form-success" id="phoneSuccess">✓ Valid phone number!</div>
          </div>
          
          <div class="form-group">
            <label class="form-label" for="registration_number">Registration Number *</label>
            <input type="text" class="form-input" id="registration_number" name="registration_number" required 
                   pattern="[A-Za-z0-9]{3,20}" 
                   placeholder="REG001">
            <div class="form-error" id="regError"></div>
            <div class="form-success" id="regSuccess">✓ Valid registration number!</div>
          </div>
        </div>
        
        <div class="form-group">
          <label class="form-label" for="password">Password *</label>
          <input type="password" class="form-input" id="password" name="password" required 
                 minlength="8" 
                 placeholder="Minimum 8 characters with uppercase, lowercase, number & symbol">
          <div class="form-error" id="passwordError"></div>
          <div class="form-success" id="passwordSuccess">✓ Strong password!</div>
        </div>
        
        <div style="margin-top: 2rem; display: flex; gap: 1rem;">
          <button type="submit" name="add_cafeteria" class="btn btn-primary" style="flex: 1;">
            <i class="fas fa-user-plus"></i> Add User
          </button>
          <button type="button" class="btn" onclick="closeAddUserModal()" 
                  style="background: var(--secondary); color: var(--white); flex: 1;">
            <i class="fas fa-times"></i> Cancel
          </button>
        </div>
      </form>
    </div>
  </div>

<script>
// Enhanced validation and functionality
class CafeteriaAdmin {
  constructor() {
    this.initializeValidation();
    this.initializeCharts();
    this.initializeAnimations();
    this.setupEventListeners();
  }

  // Enhanced form validation
  initializeValidation() {
    const form = document.getElementById('addUserForm');
    const inputs = form.querySelectorAll('.form-input');

    inputs.forEach(input => {
      input.addEventListener('input', () => this.validateField(input));
      input.addEventListener('blur', () => this.validateField(input));
    });

    form.addEventListener('submit', (e) => this.handleSubmit(e));
  }

  validateField(input) {
    const value = input.value.trim();
    const fieldName = input.name;
    const errorElement = document.getElementById(fieldName + 'Error') || 
                        document.getElementById(fieldName.substring(0, 3) + 'Error');
    const successElement = document.getElementById(fieldName + 'Success') || 
                          document.getElementById(fieldName.substring(0, 3) + 'Success');

    let isValid = true;
    let errorMessage = '';

    switch (fieldName) {
      case 'name':
        if (!value) {
          errorMessage = 'Name is required';
          isValid = false;
        } else if (value.length < 2) {
          errorMessage = 'Name must be at least 2 characters';
          isValid = false;
        } else if (/[0-9]/.test(value)) {
          errorMessage = 'Name cannot contain numbers';
          isValid = false;
        }
        break;

      case 'email':
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (!value) {
          errorMessage = 'Email is required';
          isValid = false;
        } else if (!emailRegex.test(value)) {
          errorMessage = 'Please enter a valid email address';
          isValid = false;
        }
        break;

      case 'phone':
        const phoneRegex = /^[0-9+\-\s()]{10,15}$/;
        if (!value) {
          errorMessage = 'Phone number is required';
          isValid = false;
        } else if (!phoneRegex.test(value)) {
          errorMessage = 'Please enter a valid phone number';
          isValid = false;
        }
        break;

      case 'registration_number':
        if (!value) {
          errorMessage = 'Registration number is required';
          isValid = false;
        } else if (value.length < 3) {
          errorMessage = 'Registration number must be at least 3 characters';
          isValid = false;
        }
        break;

      case 'password':
        const passwordRegex = /^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]/;
        if (!value) {
          errorMessage = 'Password is required';
          isValid = false;
        } else if (value.length < 8) {
          errorMessage = 'Password must be at least 8 characters';
          isValid = false;
        } else if (!passwordRegex.test(value)) {
          errorMessage = 'Password must contain uppercase, lowercase, number and special character';
          isValid = false;
        }
        break;
    }

    // Update UI based on validation
    if (errorElement) {
      if (isValid) {
        errorElement.classList.remove('show');
        if (successElement) successElement.classList.add('show');
        input.style.borderColor = 'var(--success)';
      } else {
        errorElement.textContent = errorMessage;
        errorElement.classList.add('show');
        if (successElement) successElement.classList.remove('show');
        input.style.borderColor = 'var(--danger)';
      }
    }

    return isValid;
  }

  handleSubmit(e) {
    const form = e.target;
    const inputs = form.querySelectorAll('.form-input');
    let isFormValid = true;

    inputs.forEach(input => {
      if (!this.validateField(input)) {
        isFormValid = false;
      }
    });

    if (!isFormValid) {
      e.preventDefault();
      this.showNotification('Please fix the errors in the form', 'error');
      return;
    }

    this.showLoading();
  }

  // Initialize charts with enhanced animations
  initializeCharts() {
    Chart.defaults.font.family = 'Segoe UI, system-ui, -apple-system, sans-serif';
    Chart.defaults.color = '#64748b';
    Chart.defaults.plugins.tooltip.backgroundColor = 'rgba(0, 0, 0, 0.8)';
    Chart.defaults.plugins.tooltip.cornerRadius = 8;
    Chart.defaults.plugins.tooltip.padding = 12;

    // User Type Distribution Chart
    const userTypeCtx = document.getElementById('userTypeChart').getContext('2d');
    new Chart(userTypeCtx, {
      type: 'doughnut',
      data: {
        labels: ['Students', 'Staff/Others'],
        datasets: [{
          data: [<?= $totalStudents ?>, <?= $totalOthers ?>],
          backgroundColor: [
            'rgba(245, 158, 11, 0.8)',
            'rgba(59, 130, 246, 0.8)'
          ],
          borderColor: [
            'rgba(245, 158, 11, 1)',
            'rgba(59, 130, 246, 1)'
          ],
          borderWidth: 2,
          hoverOffset: 10
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: {
            position: 'bottom',
            labels: {
              padding: 20,
              usePointStyle: true,
              font: { size: 14, weight: 'bold' }
            }
          },
          tooltip: {
            callbacks: {
              label: function(context) {
                const label = context.label || '';
                const value = context.parsed || 0;
                const total = context.dataset.data.reduce((a, b) => a + b, 0);
                const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : 0;
                return `${label}: ${value} (${percentage}%)`;
              }
            }
          }
        },
        animation: {
          animateRotate: true,
          animateScale: true,
          duration: 2000,
          easing: 'easeInOutQuart'
        }
      }
    });

    // Best Selling Foods Chart with gradient
    const bestSellingCtx = document.getElementById('bestSellingChart').getContext('2d');
    const gradient = bestSellingCtx.createLinearGradient(0, 0, 0, 400);
    gradient.addColorStop(0, 'rgba(16, 185, 129, 0.8)');
    gradient.addColorStop(1, 'rgba(16, 185, 129, 0.4)');

    new Chart(bestSellingCtx, {
      type: 'bar',
      data: {
        labels: [<?php echo "'" . implode("','", array_map(function($item) { return htmlspecialchars($item['food_name']); }, $bestSellingFoods)) . "'"; ?>],
        datasets: [{
          label: 'Quantity Sold',
          data: [<?php echo implode(',', array_column($bestSellingFoods, 'total_quantity')); ?>],
          backgroundColor: gradient,
          borderColor: 'rgba(16, 185, 129, 1)',
          borderWidth: 2,
          borderRadius: 8,
          borderSkipped: false,
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
          y: {
            beginAtZero: true,
            grid: {
              color: 'rgba(0, 0, 0, 0.05)'
            },
            ticks: {
              font: { weight: 'bold' }
            }
          },
          x: {
            grid: {
              display: false
            },
            ticks: {
              maxRotation: 45,
              font: { weight: 'bold' }
            }
          }
        },
        plugins: {
          legend: {
            display: false
          },
          tooltip: {
            callbacks: {
              afterLabel: function(context) {
                const total = context.dataset.data.reduce((a, b) => a + b, 0);
                const percentage = total > 0 ? ((context.parsed.y / total) * 100).toFixed(1) : 0;
                return `${percentage}% of total sales`;
              }
            }
          }
        },
        animation: {
          duration: 2000,
          easing: 'easeInOutQuart'
        }
      }
    });

    // Continue with other charts... (Monthly Orders, Registration Trends, etc.)
    this.initializeRemainingCharts();
  }

  initializeRemainingCharts() {
    // Monthly Orders Trend Chart
    const monthlyOrdersCtx = document.getElementById('monthlyOrdersChart').getContext('2d');
    const monthlyGradient = monthlyOrdersCtx.createLinearGradient(0, 0, 0, 400);
    monthlyGradient.addColorStop(0, 'rgba(37, 99, 235, 0.3)');
    monthlyGradient.addColorStop(1, 'rgba(37, 99, 235, 0.05)');

    new Chart(monthlyOrdersCtx, {
      type: 'line',
      data: {
        labels: [<?php echo "'" . implode("','", array_column($monthlyOrders, 'month')) . "'"; ?>],
        datasets: [{
          label: 'Orders',
          data: [<?php echo implode(',', array_column($monthlyOrders, 'count')); ?>],
          borderColor: 'rgba(37, 99, 235, 1)',
          backgroundColor: monthlyGradient,
          tension: 0.4,
          fill: true,
          borderWidth: 3,
          pointBackgroundColor: 'rgba(37, 99, 235, 1)',
          pointBorderColor: '#fff',
          pointBorderWidth: 2,
          pointRadius: 6,
          pointHoverRadius: 8
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
          y: {
            beginAtZero: true,
            grid: {
              color: 'rgba(0, 0, 0, 0.05)'
            }
          },
          x: {
            grid: {
              display: false
            }
          }
        },
        plugins: {
          legend: {
            display: false
          }
        },
        animation: {
          duration: 2000,
          easing: 'easeInOutQuart'
        }
      }
    });

    // User Registration Trends Chart
    const registrationTrendCtx = document.getElementById('registrationTrendChart').getContext('2d');
    const regGradient = registrationTrendCtx.createLinearGradient(0, 0, 0, 400);
    regGradient.addColorStop(0, 'rgba(139, 92, 246, 0.3)');
    regGradient.addColorStop(1, 'rgba(139, 92, 246, 0.05)');

    new Chart(registrationTrendCtx, {
      type: 'line',
      data: {
        labels: [<?php echo "'" . implode("','", array_column($userRegistrationTrends, 'month')) . "'"; ?>],
        datasets: [{
          label: 'New Users',
          data: [<?php echo implode(',', array_column($userRegistrationTrends, 'count')); ?>],
          borderColor: 'rgba(139, 92, 246, 1)',
          backgroundColor: regGradient,
          tension: 0.4,
          fill: true,
          borderWidth: 3,
          pointBackgroundColor: 'rgba(139, 92, 246, 1)',
          pointBorderColor: '#fff',
          pointBorderWidth: 2,
          pointRadius: 6,
          pointHoverRadius: 8
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
          y: {
            beginAtZero: true,
            grid: {
              color: 'rgba(0, 0, 0, 0.05)'
            }
          },
          x: {
            grid: {
              display: false
            }
          }
        },
        plugins: {
          legend: {
            display: false
          }
        },
        animation: {
          duration: 2000,
          easing: 'easeInOutQuart'
        }
      }
    });

    // Daily Orders Chart
    const dailyOrdersCtx = document.getElementById('dailyOrdersChart').getContext('2d');
    const dailyGradient = dailyOrdersCtx.createLinearGradient(0, 0, 0, 400);
    dailyGradient.addColorStop(0, 'rgba(6, 182, 212, 0.8)');
    dailyGradient.addColorStop(1, 'rgba(6, 182, 212, 0.4)');

    new Chart(dailyOrdersCtx, {
      type: 'bar',
      data: {
        labels: [<?php echo "'" . implode("','", array_map(function($item) { return date('M d', strtotime($item['order_date'])); }, $dailyOrders)) . "'"; ?>],
        datasets: [{
          label: 'Daily Orders',
          data: [<?php echo implode(',', array_column($dailyOrders, 'count')); ?>],
          backgroundColor: dailyGradient,
          borderColor: 'rgba(6, 182, 212, 1)',
          borderWidth: 2,
          borderRadius: 6,
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
          y: {
            beginAtZero: true,
            grid: {
              color: 'rgba(0, 0, 0, 0.05)'
            }
          },
          x: {
            grid: {
              display: false
            },
            ticks: {
              maxRotation: 45
            }
          }
        },
        plugins: {
          legend: {
            display: false
          }
        },
        animation: {
          duration: 2000,
          easing: 'easeInOutQuart'
        }
      }
    });

    // Top Rated Foods Chart
    const topRatedCtx = document.getElementById('topRatedChart').getContext('2d');
    new Chart(topRatedCtx, {
      type: 'bar',
      data: {
        labels: [<?php echo "'" . implode("','", array_map(function($item) { return htmlspecialchars($item['food_name']); }, $topRatedFoods)) . "'"; ?>],
        datasets: [{
          label: 'Average Rating',
          data: [<?php echo implode(',', array_map(function($item) { return round($item['avg_rating'], 1); }, $topRatedFoods)); ?>],
          backgroundColor: 'rgba(251, 191, 36, 0.8)',
          borderColor: 'rgba(251, 191, 36, 1)',
          borderWidth: 2,
          borderRadius: 6,
        }]
      },
      options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        scales: {
          x: {
            beginAtZero: true,
            max: 5,
            grid: {
              color: 'rgba(0, 0, 0, 0.05)'
            }
          },
          y: {
            grid: {
              display: false
            }
          }
        },
        plugins: {
          legend: {
            display: false
          }
        },
        animation: {
          duration: 2000,
          easing: 'easeInOutQuart'
        }
      }
    });
  }

  // Initialize animations
  initializeAnimations() {
    // Animate numbers on page load
    this.animateNumbers();
    
    // Intersection observer for chart animations
    const chartCards = document.querySelectorAll('.chart-card');
    const observer = new IntersectionObserver((entries) => {
      entries.forEach(entry => {
        if (entry.isIntersecting) {
          entry.target.style.animationDelay = '0.2s';
          entry.target.style.animation = 'slideInUp 0.6s ease forwards';
        }
      });
    });

    chartCards.forEach(card => observer.observe(card));
  }

  animateNumbers() {
    const statValues = document.querySelectorAll('.stat-value[data-target]');
    
    statValues.forEach(stat => {
      const target = parseInt(stat.getAttribute('data-target'));
      const increment = target / 100;
      let current = 0;
      
      const timer = setInterval(() => {
        current += increment;
        if (current >= target) {
          stat.textContent = target.toLocaleString();
          clearInterval(timer);
        } else {
          stat.textContent = Math.ceil(current).toLocaleString();
        }
      }, 20);
    });
  }

  setupEventListeners() {
    // Close modal when clicking outside
    window.onclick = function(event) {
      const modal = document.getElementById('addUserModal');
      if (event.target === modal) {
        closeAddUserModal();
      }
    }

    // Auto-refresh every 5 minutes
    setInterval(() => {
      location.reload();
    }, 300000);
  }

  showLoading() {
    document.getElementById('loadingOverlay').classList.add('show');
  }

  hideLoading() {
    document.getElementById('loadingOverlay').classList.remove('show');
  }

  showNotification(message, type = 'info') {
    // Create notification element
    const notification = document.createElement('div');
    notification.className = `message ${type}`;
    notification.innerHTML = `
      <i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-exclamation-triangle'}"></i>
      ${message}
    `;
    
    // Insert at the beginning of container
    const container = document.querySelector('.container');
    container.insertBefore(notification, container.firstChild);
    
    // Remove after 5 seconds
    setTimeout(() => {
      notification.remove();
    }, 5000);
  }
}

// PDF Generation function
function generatePDF() {
  const admin = window.cafeteriaAdmin;
  admin.showLoading();
  
  const { jsPDF } = window.jspdf;
  const pdf = new jsPDF('p', 'mm', 'a4');
  
  // Set document properties
  pdf.setProperties({
    title: 'ICBT Cafeteria Admin Dashboard Report',
    author: 'ICBT Cafeteria Management System',
    creator: 'ICBT Admin Dashboard'
  });

  // Add title
  pdf.setFontSize(20);
  pdf.setTextColor(37, 99, 235);
  pdf.text('ICBT Cafeteria Admin Dashboard Report', 20, 30);
  
  // Add generation date
  pdf.setFontSize(12);
  pdf.setTextColor(100, 116, 139);
  pdf.text(`Generated on: ${new Date().toLocaleDateString('en-US', { 
    year: 'numeric', 
    month: 'long', 
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit'
  })}`, 20, 40);

  let yPosition = 60;

  // Statistics Summary
  pdf.setFontSize(16);
  pdf.setTextColor(30, 41, 59);
  pdf.text('📊 Statistics Summary', 20, yPosition);
  yPosition += 15;

  pdf.setFontSize(11);
  pdf.setTextColor(75, 85, 99);
  
  const stats = [
    `Total Users: <?= $totalUsers ?>`,
    `Active Orders: <?= $totalOrders ?>`,
    `Students: <?= $totalStudents ?>`,
    `Staff/Others: <?= $totalOthers ?>`,
    `Active Menu Items: <?= $totalActiveFood ?>`,
    `Total Revenue: Rs <?= number_format($totalRevenue ?? 0, 0) ?>`
  ];

  stats.forEach(stat => {
    pdf.text(`• ${stat}`, 25, yPosition);
    yPosition += 7;
  });

  yPosition += 10;

  // Users Table
  pdf.setFontSize(14);
  pdf.setTextColor(30, 41, 59);
  pdf.text('👥 Users Overview', 20, yPosition);
  yPosition += 10;

  // Table headers
  pdf.setFontSize(10);
  pdf.setTextColor(75, 85, 99);
  const userHeaders = ['ID', 'Name', 'Type', 'Email', 'Phone', 'Created'];
  let xPosition = 20;
  const colWidths = [15, 35, 20, 45, 30, 25];
  
  userHeaders.forEach((header, index) => {
    pdf.text(header, xPosition, yPosition);
    xPosition += colWidths[index];
  });
  
  yPosition += 8;
  
  // Draw header line
  pdf.setDrawColor(226, 232, 240);
  pdf.line(20, yPosition - 2, 190, yPosition - 2);

  // User data (first 15 users)
  const usersToShow = <?= json_encode(array_slice($users, 0, 15)) ?>;
  usersToShow.forEach(user => {
    if (yPosition > 250) {
      pdf.addPage();
      yPosition = 30;
    }
    
    xPosition = 20;
    const userData = [
      user.user_id,
      user.name.substring(0, 20),
      user.user_type,
      user.email.substring(0, 25),
      user.phone,
      new Date(user.created_at).toLocaleDateString()
    ];
    
    userData.forEach((data, index) => {
      pdf.text(String(data), xPosition, yPosition);
      xPosition += colWidths[index];
    });
    
    yPosition += 6;
  });

  // Add new page for orders
  pdf.addPage();
  yPosition = 30;

  // Orders Table
  pdf.setFontSize(14);
  pdf.setTextColor(30, 41, 59);
  pdf.text('🛒 Recent Orders', 20, yPosition);
  yPosition += 10;

  // Order headers
  pdf.setFontSize(10);
  pdf.setTextColor(75, 85, 99);
  const orderHeaders = ['Order ID', 'Customer', 'Status', 'Date'];
  xPosition = 20;
  const orderColWidths = [25, 60, 30, 40];
  
  orderHeaders.forEach((header, index) => {
    pdf.text(header, xPosition, yPosition);
    xPosition += orderColWidths[index];
  });
  
  yPosition += 8;
  pdf.line(20, yPosition - 2, 175, yPosition - 2);

  // Order data (first 20 orders)
  const ordersToShow = <?= json_encode(array_slice($purchases, 0, 20)) ?>;
  ordersToShow.forEach(order => {
    if (yPosition > 250) {
      pdf.addPage();
      yPosition = 30;
    }
    
    xPosition = 20;
    const orderData = [
      `#${order.purchase_id}`,
      order.user_name.substring(0, 25),
      order.order_state,
      new Date(order.purchased_at).toLocaleDateString()
    ];
    
    orderData.forEach((data, index) => {
      pdf.text(String(data), xPosition, yPosition);
      xPosition += orderColWidths[index];
    });
    
    yPosition += 6;
  });

  // Add footer
  const pageCount = pdf.internal.getNumberOfPages();
  for (let i = 1; i <= pageCount; i++) {
    pdf.setPage(i);
    pdf.setFontSize(8);
    pdf.setTextColor(156, 163, 175);
    pdf.text(`Page ${i} of ${pageCount} | ICBT Cafeteria Management System`, 20, 285);
  }

  admin.hideLoading();
  
  // Save the PDF
  pdf.save(`ICBT_Cafeteria_Report_${new Date().toISOString().split('T')[0]}.pdf`);
  
  admin.showNotification('PDF report generated successfully!', 'success');
}

// Modal Functions
function openAddUserModal() {
  document.getElementById('addUserModal').classList.add('show');
  document.body.style.overflow = 'hidden';
}

function closeAddUserModal() {
  document.getElementById('addUserModal').classList.remove('show');
  document.body.style.overflow = '';
  document.getElementById('addUserForm').reset();
  
  // Reset validation states
  const inputs = document.querySelectorAll('.form-input');
  const errors = document.querySelectorAll('.form-error');
  const successes = document.querySelectorAll('.form-success');
  
  inputs.forEach(input => {
    input.style.borderColor = 'var(--border)';
  });
  
  errors.forEach(error => {
    error.classList.remove('show');
  });
  
  successes.forEach(success => {
    success.classList.remove('show');
  });
}

// Initialize the application
document.addEventListener('DOMContentLoaded', function() {
  window.cafeteriaAdmin = new CafeteriaAdmin();
  console.log('🎉 ICBT Cafeteria Admin Dashboard Loaded Successfully!');
});

// Add slide-in animation CSS
const style = document.createElement('style');
style.textContent = `
  @keyframes slideInUp {
    from {
      opacity: 0;
      transform: translateY(30px);
    }
    to {
      opacity: 1;
      transform: translateY(0);
    }
  }
  
  .opacity-25 {
    opacity: 0.25;
  }
`;
document.head.appendChild(style);
</script>
</body>
</html>