<?php
session_start();
require_once 'config.php';

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Handle purchase form submission via AJAX (payment and saving)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'pay') {
    header('Content-Type: application/json');
    
    $itemsJson = $_POST['items'] ?? '';
    $cardHolder = trim($_POST['card_holder'] ?? '');
    $cardNumber = trim($_POST['card_number'] ?? '');
    $cardCVV = trim($_POST['card_cvv'] ?? '');

    // Validate card info locally (basic)
    $errors = [];
    if ($cardHolder === '') $errors[] = "Card holder name is required.";
    if (!preg_match('/^\d{13,19}$/', $cardNumber)) $errors[] = "Card number is invalid.";
    if (!preg_match('/^\d{3,4}$/', $cardCVV)) $errors[] = "CVV is invalid.";

    if ($errors) {
        echo json_encode(['success' => false, 'message' => implode(' ', $errors)]);
        exit();
    }

    $items = json_decode($itemsJson, true);
    if (!is_array($items) || empty($items)) {
        echo json_encode(['success' => false, 'message' => 'No items selected to purchase.']);
        exit();
    }

    try {
        $pdo->beginTransaction();

        // Insert purchase record
        $purchaseStmt = $pdo->prepare("INSERT INTO purchases (user_id, purchased_at) VALUES (?, NOW())");
        $purchaseStmt->execute([$user_id]);
        $purchase_id = $pdo->lastInsertId();

        // Prepare insert for purchase_items and delete from cart
        $purchaseItemStmt = $pdo->prepare("INSERT INTO purchase_items (purchase_id, food_id, quantity, price, total_price) VALUES (?, ?, ?, ?, ?)");
        $deleteCartStmt = $pdo->prepare("DELETE FROM cart WHERE cart_id = ? AND user_id = ?");

        foreach ($items as $item) {
            $cart_id = intval($item['cart_id']);
            $food_id = intval($item['food_id']);
            $quantity = intval($item['quantity']);

            // Fetch price from foods for validation
            $foodStmt = $pdo->prepare("SELECT price FROM foods WHERE id = ?");
            $foodStmt->execute([$food_id]);
            $food = $foodStmt->fetch();

            if (!$food) {
                throw new Exception("Food item ID $food_id does not exist.");
            }

            $price = $food['price'];
            $total_price = $price * $quantity;

            // Insert purchased item
            $purchaseItemStmt->execute([$purchase_id, $food_id, $quantity, $price, $total_price]);

            // Remove from cart
            $deleteCartStmt->execute([$cart_id, $user_id]);
        }

        $pdo->commit();
        echo json_encode(['success' => true, 'message' => 'Payment successful and order placed!']);
    } catch (Exception $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Error processing purchase: ' . $e->getMessage()]);
    }
    exit();
}

// Fetch all cart items for the logged-in user with food details
$cartItems = [];
try {
    $stmt = $pdo->prepare("
        SELECT c.cart_id, c.food_id, c.quantity, c.price, c.total_price, f.food_name, f.image_path 
        FROM cart c 
        JOIN foods f ON c.food_id = f.id 
        WHERE c.user_id = ? 
        ORDER BY c.added_at DESC
    ");
    $stmt->execute([$user_id]);
    $cartItems = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching cart items: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Your Cart - ICBT Cafeteria</title>
    
    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Icons -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    
    <style>
        * {
            margin: 0;
          
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            --secondary-gradient: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            --success-gradient: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            --warning-gradient: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%);
            --danger-gradient: linear-gradient(135deg, #fa709a 0%, #fee140 100%);
            --gold-gradient: linear-gradient(135deg, #ffd700 0%, #ffed4e 100%);
            
            /* Light theme colors */
            --bg-primary: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            --bg-secondary: #ffffff;
            --bg-card: rgba(255, 255, 255, 0.9);
            --bg-hover: #f1f5f9;
            --bg-selected: rgba(102, 126, 234, 0.1);
            
            --text-primary: #1e293b;
            --text-secondary: #475569;
            --text-muted: #64748b;
            --text-success: #059669;
            
            --border-color: #e2e8f0;
            --border-selected: #667eea;
            --shadow-light: 0 4px 6px -1px rgba(0, 0, 0, 0.08);
            --shadow-medium: 0 10px 15px -3px rgba(0, 0, 0, 0.12);
            --shadow-heavy: 0 25px 50px -12px rgba(0, 0, 0, 0.20);
            --shadow-selected: 0 20px 40px -8px rgba(102, 126, 234, 0.3);
            
            --radius-sm: 8px;
            --radius-md: 12px;
            --radius-lg: 16px;
            --radius-xl: 24px;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #ffffffff 100%);
            color: var(--text-primary);
            line-height: 1.6;
            min-height: 100vh;
        }
/* 
        Navigation Bar
        .navbar {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-bottom: 1px solid var(--border-color);
            position: sticky;
            top: 0;
            z-index: 1000;
            box-shadow: var(--shadow-light);
        }

        .nav-container {
            max-width: 1200px;
            margin: 0 auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 2rem;
        }

        .nav-logo {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            color: #667eea;
            font-size: 1.5rem;
            font-weight: 800;
        }

        .nav-button {
            background: var(--primary-gradient);
            color: white;
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: var(--radius-xl);
            cursor: pointer;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s ease;
            box-shadow: var(--shadow-medium);
            font-size: 1rem;
        }

        .nav-button:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-heavy);
        } */

        /* Main Container */
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 2rem;
        }

        .page-header {
            text-align: center;
            margin-bottom: 3rem;
            padding: 2rem;
            background: var(--bg-card);
            border-radius: var(--radius-xl);
            box-shadow: var(--shadow-medium);
            backdrop-filter: blur(10px);
        }

        .page-title {
            font-size: 3rem;
            font-weight: 800;
            background: var(--primary-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 0.5rem;
        }

        .page-subtitle {
            color: var(--text-secondary);
            font-size: 1.125rem;
        }

        /* Empty Cart State */
        .empty-cart {
            text-align: center;
            padding: 4rem 2rem;
            background: var(--bg-card);
            border-radius: var(--radius-xl);
            box-shadow: var(--shadow-light);
            backdrop-filter: blur(10px);
        }

        .empty-icon {
            font-size: 5rem;
            color: var(--text-muted);
            margin-bottom: 2rem;
            opacity: 0.6;
        }

        .empty-message {
            font-size: 1.5rem;
            color: var(--text-secondary);
            margin-bottom: 1rem;
            font-weight: 600;
        }

        .empty-submessage {
            color: var(--text-muted);
            margin-bottom: 2rem;
        }

        .order-more-btn {
            background: var(--success-gradient);
            color: white;
            border: none;
            padding: 1rem 2rem;
            border-radius: var(--radius-xl);
            cursor: pointer;
            font-weight: 600;
            font-size: 1.125rem;
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            transition: all 0.3s ease;
            box-shadow: var(--shadow-medium);
        }

        .order-more-btn:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-heavy);
        }

        /* Cart Grid */
        .cart-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 2rem;
            margin-bottom: 3rem;
        }

        .cart-card {
            background: var(--bg-card);
            border: 2px solid var(--border-color);
            border-radius: var(--radius-xl);
            overflow: hidden;
            cursor: pointer;
            transition: all 0.4s cubic-bezier(0.16, 1, 0.3, 1);
            box-shadow: var(--shadow-light);
            backdrop-filter: blur(10px);
            position: relative;
        }

        .cart-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--primary-gradient);
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .cart-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-medium);
        }

        .cart-card.selected {
            border-color: var(--border-selected);
            background: var(--bg-selected);
            transform: translateY(-8px);
            box-shadow: var(--shadow-selected);
        }

        .cart-card.selected::before {
            opacity: 1;
        }

        .cart-image {
            height: 220px;
            overflow: hidden;
            position: relative;
        }

        .cart-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.3s ease;
        }

        .cart-card:hover .cart-image img {
            transform: scale(1.05);
        }

        .no-image {
            height: 220px;
            background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-muted);
            font-size: 4rem;
        }

        .selected-badge {
            position: absolute;
            top: 1rem;
            right: 1rem;
            background: var(--success-gradient);
            color: white;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.875rem;
            font-weight: 600;
            opacity: 0;
            transform: scale(0);
            transition: all 0.3s ease;
            box-shadow: var(--shadow-medium);
        }

        .cart-card.selected .selected-badge {
            opacity: 1;
            transform: scale(1);
        }

        .cart-info {
            padding: 2rem;
        }

        .cart-info h3 {
            font-size: 1.375rem;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 1rem;
        }

        .cart-details {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.5rem;
            background: var(--bg-hover);
            border-radius: var(--radius-md);
        }

        .detail-label {
            color: var(--text-secondary);
            font-weight: 500;
        }

        .detail-value {
            font-weight: 600;
            color: var(--text-primary);
        }

        .detail-value.price {
            color: var(--text-success);
            font-size: 1.125rem;
        }

        /* Cart Summary */
        .cart-summary {
            background: var(--bg-card);
            border-radius: var(--radius-xl);
            padding: 2.5rem;
            box-shadow: var(--shadow-medium);
            backdrop-filter: blur(10px);
            position: sticky;
            top: 120px;
        }

        .summary-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .total-selected {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.5rem;
            background: var(--bg-hover);
            border-radius: var(--radius-lg);
            margin-bottom: 2rem;
            border-left: 4px solid #667eea;
        }

        .total-label {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--text-secondary);
        }

        .total-value {
            font-size: 2rem;
            font-weight: 800;
            color: var(--text-success);
        }

        .buy-btn {
            width: 100%;
            padding: 1rem 2rem;
            background: var(--primary-gradient);
            color: white;
            border: none;
            border-radius: var(--radius-xl);
            font-size: 1.25rem;
            font-weight: 700;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
            transition: all 0.3s ease;
            box-shadow: var(--shadow-medium);
        }

        .buy-btn:hover:not(:disabled) {
            transform: translateY(-3px);
            box-shadow: var(--shadow-heavy);
        }

        .buy-btn:disabled {
            background: #9ca3af;
            cursor: not-allowed;
            transform: none;
            box-shadow: var(--shadow-light);
        }

        /* Payment Modal */
        .modal {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.6);
            backdrop-filter: blur(12px);
            z-index: 9999;
            align-items: center;
            justify-content: center;
            animation: fadeIn 0.3s ease;
        }

        .modal-content {
            background: var(--bg-secondary);
            border-radius: var(--radius-xl);
            padding: 3rem;
            max-width: 600px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
            position: relative;
            box-shadow: var(--shadow-heavy);
            animation: slideUp 0.3s ease;
        }

        .close {
            position: absolute;
            top: 1.5rem;
            right: 2rem;
            color: var(--text-muted);
            font-size: 2rem;
            font-weight: 700;
            cursor: pointer;
            transition: color 0.3s ease;
        }

        .close:hover {
            color: var(--text-primary);
        }

        .modal-title {
            font-size: 2rem;
            font-weight: 800;
            color: var(--text-primary);
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .payment-summary {
            background: var(--bg-hover);
            border-radius: var(--radius-lg);
            padding: 2rem;
            margin-bottom: 2rem;
        }

        .summary-header {
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 1.5rem;
        }

        .summary-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.75rem 0;
            border-bottom: 1px solid var(--border-color);
        }

        .summary-item:last-child {
            border-bottom: none;
            font-weight: 700;
            font-size: 1.125rem;
            color: var(--text-success);
            margin-top: 1rem;
            padding-top: 1.5rem;
            border-top: 2px solid var(--border-color);
        }

        .payment-form {
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .form-label {
            font-weight: 600;
            color: var(--text-secondary);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .form-input {
            padding: 1rem 1.25rem;
            border: 2px solid var(--border-color);
            border-radius: var(--radius-lg);
            font-size: 1rem;
            transition: all 0.3s ease;
            background: var(--bg-secondary);
        }

        .form-input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
            background: white;
        }

        .pay-btn {
            width: 100%;
            padding: 1.25rem 2rem;
            background: var(--success-gradient);
            color: white;
            border: none;
            border-radius: var(--radius-xl);
            font-size: 1.25rem;
            font-weight: 700;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
            transition: all 0.3s ease;
            box-shadow: var(--shadow-medium);
            margin-top: 1rem;
        }

        .pay-btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-heavy);
        }

        .payment-message {
            margin-top: 1.5rem;
            padding: 1rem;
            border-radius: var(--radius-lg);
            text-align: center;
            font-weight: 600;
        }

        /* Grid Layout for larger screens */
        @media (min-width: 1024px) {
            .cart-container {
                display: grid;
                grid-template-columns: 1fr 400px;
                gap: 3rem;
                align-items: start;
            }
        }

        /* Animations */
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @keyframes slideUp {
            from { 
                opacity: 0;
                transform: translateY(40px) scale(0.95);
            }
            to { 
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .container {
                padding: 1rem;
            }

            .page-title {
                font-size: 2rem;
            }

            .nav-container {
                padding: 1rem;
                flex-direction: column;
                gap: 1rem;
            }

            .cart-grid {
                grid-template-columns: 1fr;
                gap: 1.5rem;
            }

            .cart-container {
                grid-template-columns: 1fr;
            }

            .cart-summary {
                position: static;
            }

            .modal-content {
                padding: 2rem;
                margin: 1rem;
            }
        }

        /* Custom Scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
        }

        ::-webkit-scrollbar-track {
            background: var(--bg-hover);
        }

        ::-webkit-scrollbar-thumb {
            background: var(--border-color);
            border-radius: var(--radius-sm);
        }

        ::-webkit-scrollbar-thumb:hover {
            background: var(--text-muted);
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
      color: var(--primary);
      font-size: 1.7rem;
    }
    .nav-right {
      display: flex;
      align-items: center;
      gap: 1.5rem;
      font-weight: 500;
    }
    .nav-right a {
      color: var(--secondary);
      text-decoration: none;
      font-size: 1rem;
      padding: 0.3rem 0.6rem;
      border-radius: var(--radius);
      transition: background 0.3s, color 0.3s;
    }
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
      display: flex;
      align-items: center;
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
    <!-- Navigation -->
  <nav class="navbar">
    <div class="nav-logo"><i class="fas fa-utensils"></i> ICBT Cafeteria</div>
    <div class="nav-right">
      
      <a href="Home.php">Home</a>
      <a href="profile.php"><i class="fas fa-user"></i> Profile</a>
      <a href="feedback.php">Feedback</a>
      <a href="logout.php" style="color:var(--danger);font-weight:600;">
        <i class="fas fa-sign-out-alt"></i> Logout
      </a>
    </div>
  </nav>

    <div class="container">
        <!-- Page Header -->
        <div class="page-header">
            <h1 class="page-title">Your Cart</h1>
            <p class="page-subtitle">Review and purchase your selected items</p>
        </div>

        <?php if (empty($cartItems)): ?>
            <!-- Empty Cart State -->
            <div class="empty-cart">
                <div class="empty-icon">
                    <i class="fas fa-shopping-cart"></i>
                </div>
                <div class="empty-message">Your cart is empty</div>
                <div class="empty-submessage">Discover our delicious menu and add some items to get started!</div>
                <button class="order-more-btn" onclick="window.location.href='home.php'">
                    <i class="fas fa-utensils"></i>
                    Browse Menu
                </button>
            </div>
        <?php else: ?>
            <div class="cart-container">
                <!-- Cart Items -->
                <div class="cart-content">
                    <div class="cart-grid" id="cartGrid">
                        <?php foreach ($cartItems as $item): ?>
                            <div class="cart-card" 
                                 data-cart-id="<?php echo $item['cart_id']; ?>"
                                 data-food-id="<?php echo $item['food_id']; ?>"
                                 data-price="<?php echo $item['price']; ?>"
                                 data-quantity="<?php echo $item['quantity']; ?>"
                                 onclick="toggleSelect(this)">
                                
                                <div class="selected-badge">
                                    <i class="fas fa-check"></i>
                                </div>

                                <div class="cart-image">
                                    <?php if ($item['image_path'] && file_exists($item['image_path'])): ?>
                                        <img src="<?php echo htmlspecialchars($item['image_path']); ?>" 
                                             alt="<?php echo htmlspecialchars($item['food_name']); ?>">
                                    <?php else: ?>
                                        <div class="no-image">
                                            <i class="fas fa-utensils"></i>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="cart-info">
                                    <h3><?php echo htmlspecialchars($item['food_name']); ?></h3>
                                    <div class="cart-details">
                                        <div class="detail-row">
                                            <span class="detail-label">
                                                <i class="fas fa-hashtag"></i>
                                                Quantity
                                            </span>
                                            <span class="detail-value"><?php echo $item['quantity']; ?></span>
                                        </div>
                                        <div class="detail-row">
                                            <span class="detail-label">
                                                <i class="fas fa-tag"></i>
                                                Unit Price
                                            </span>
                                            <span class="detail-value price">Rs<?= number_format($item['price'], 2); ?></span>

                                        </div>
                                        <div class="detail-row">
                                            <span class="detail-label">
                                                <i class="fas fa-calculator"></i>
                                                Total
                                            </span>
                                            <span class="detail-value price">Rs<?php echo number_format($item['total_price'], 2); ?></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Cart Summary -->
                <div class="cart-summary">
                    <div class="summary-title">
                        <i class="fas fa-receipt"></i>
                        Order Summary
                    </div>
                    
                    <div class="total-selected" id="totalSelectedPrice">
                        <span class="total-label">Total Selected:</span>
                        <span class="total-value">Rs0.00</span>
                    </div>

                    <button class="buy-btn" id="buyButton" disabled onclick="openPaymentModal()">
                        <i class="fas fa-credit-card"></i>
                        Purchase Selected Items
                    </button>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Payment Modal -->
    <div id="paymentModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closePaymentModal()">&times;</span>
            
            <h2 class="modal-title">
                <i class="fas fa-credit-card"></i>
                Confirm & Pay
            </h2>

            <div class="payment-summary" id="paymentSummary">
                <div class="summary-header">Selected Items:</div>
                <!-- Dynamic content will be inserted here -->
            </div>

            <form id="paymentForm" class="payment-form">
                <div class="form-group">
                    <label class="form-label" for="card_holder">
                        <i class="fas fa-user"></i>
                        Card Holder Name
                    </label>
                    <input type="text" 
                           id="card_holder" 
                           name="card_holder" 
                           class="form-input" 
                           required 
                           placeholder="John Doe">
                </div>

                <div class="form-group">
                    <label class="form-label" for="card_number">
                        <i class="fas fa-credit-card"></i>
                        Card Number
                    </label>
                    <input type="text" 
                           id="card_number" 
                           name="card_number" 
                           class="form-input" 
                           required 
                           maxlength="19" 
                           placeholder="1234 5678 9012 3456">
                </div>

                <div class="form-group">
                    <label class="form-label" for="card_cvv">
                        <i class="fas fa-lock"></i>
                        CVV
                    </label>
                    <input type="text" 
                           id="card_cvv" 
                           name="card_cvv" 
                           class="form-input" 
                           required 
                           maxlength="4" 
                           placeholder="123">
                </div>

                <button type="submit" class="pay-btn">
                    <i class="fas fa-lock"></i>
                    Pay Securely
                </button>
            </form>

            <div id="paymentMessage" class="payment-message"></div>
        </div>
    </div>

    <script>
        let selectedCards = new Set();

        function toggleSelect(card) {
            const cartId = card.getAttribute('data-cart-id');
            if(selectedCards.has(cartId)) {
                selectedCards.delete(cartId);
                card.classList.remove('selected');
            } else {
                selectedCards.add(cartId);
                card.classList.add('selected');
            }
            updateTotalPrice();
        }

        function updateTotalPrice() {
            let total = 0;
            selectedCards.forEach(cartId => {
                const card = [...document.querySelectorAll('.cart-card')].find(c => c.getAttribute('data-cart-id') === cartId);
                if(card) {
                    const price = parseFloat(card.getAttribute('data-price'));
                    const qty = parseInt(card.getAttribute('data-quantity'));
                    total += price * qty;
                }
            });
            
            const totalElement = document.querySelector('.total-value');
            if (totalElement) {
                totalElement.textContent = 'Rs' + total.toFixed(2);
            }
            
            document.getElementById('buyButton').disabled = selectedCards.size === 0;
        }

        function openPaymentModal() {
            if(selectedCards.size === 0) {
                alert('Please select at least one item to buy.');
                return;
            }

            // Build payment summary
            const summaryDiv = document.getElementById('paymentSummary');
            let html = '<div class="summary-header">Selected Items:</div>';
            let grandTotal = 0;
            
            selectedCards.forEach(cartId => {
                const card = [...document.querySelectorAll('.cart-card')].find(c => c.getAttribute('data-cart-id') === cartId);
                if(card) {
                    const name = card.querySelector('h3').textContent;
                    const price = parseFloat(card.getAttribute('data-price'));
                    const qty = parseInt(card.getAttribute('data-quantity'));
                    const total = price * qty;
                    grandTotal += total;
                    
                    html += `<div class="summary-item">
                        <span>${name} (×${qty})</span>
                        <span>$${total.toFixed(2)}</span>
                    </div>`;
                }
            });
            
            html += `<div class="summary-item">
                <span><strong>Grand Total</strong></span>
                <span><strong>Rs${grandTotal.toFixed(2)}</strong></span>
            </div>`;
            
            summaryDiv.innerHTML = html;

            // Clear previous messages and form
            document.getElementById('paymentMessage').innerHTML = '';
            document.getElementById('paymentForm').reset();
            document.getElementById('paymentModal').style.display = 'flex';
            document.body.style.overflow = 'hidden';
        }

        function closePaymentModal() {
            document.getElementById('paymentModal').style.display = 'none';
            document.body.style.overflow = 'auto';
        }

        // Handle payment form submission
        document.getElementById('paymentForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const submitBtn = this.querySelector('.pay-btn');
            const originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
            submitBtn.disabled = true;
            
            const items = [];
            selectedCards.forEach(cartId => {
                const card = [...document.querySelectorAll('.cart-card')].find(c => c.getAttribute('data-cart-id') === cartId);
                if(card) {
                    items.push({
                        cart_id: cartId,
                        food_id: card.getAttribute('data-food-id'),
                        quantity: card.getAttribute('data-quantity')
                    });
                }
            });

            const formData = new FormData(this);
            formData.append('action', 'pay');
            formData.append('items', JSON.stringify(items));

            fetch('cart.php', {
                method: 'POST',
                body: formData
            }).then(r => r.json()).then(data => {
                const msgDiv = document.getElementById('paymentMessage');
                if(data.success) {
                    msgDiv.style.color = '#059669';
                    msgDiv.style.background = 'rgba(5, 150, 105, 0.1)';
                    msgDiv.style.border = '1px solid rgba(5, 150, 105, 0.2)';
                    msgDiv.textContent = data.message;
                    
                    // Remove paid items from UI
                    selectedCards.forEach(cartId => {
                        const el = [...document.querySelectorAll('.cart-card')].find(c => c.getAttribute('data-cart-id') === cartId);
                        if(el) {
                            el.style.transition = 'all 0.5s ease';
                            el.style.opacity = '0';
                            el.style.transform = 'scale(0.8)';
                            setTimeout(() => el.remove(), 500);
                        }
                    });
                    
                    selectedCards.clear();
                    updateTotalPrice();
                    
                    setTimeout(() => {
                        closePaymentModal();
                        if (document.querySelectorAll('.cart-card').length === 0) {
                            location.reload();
                        }
                    }, 2000);
                } else {
                    msgDiv.style.color = '#dc2626';
                    msgDiv.style.background = 'rgba(220, 38, 38, 0.1)';
                    msgDiv.style.border = '1px solid rgba(220, 38, 38, 0.2)';
                    msgDiv.textContent = data.message || 'Payment failed.';
                    
                    submitBtn.innerHTML = originalText;
                    submitBtn.disabled = false;
                }
            }).catch(() => {
                const msgDiv = document.getElementById('paymentMessage');
                msgDiv.style.color = '#dc2626';
                msgDiv.style.background = 'rgba(220, 38, 38, 0.1)';
                msgDiv.style.border = '1px solid rgba(220, 38, 38, 0.2)';
                msgDiv.textContent = 'Network error occurred.';
                
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
            });
        });

        // Close modal on outside click
        window.onclick = function(event) {
            const modal = document.getElementById('paymentModal');
            if (event.target === modal) {
                closePaymentModal();
            }
        };

        // Close modal on escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closePaymentModal();
            }
        });

        // Add stagger animation to cart cards on page load
        document.addEventListener('DOMContentLoaded', function() {
            const cards = document.querySelectorAll('.cart-card');
            cards.forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                
                setTimeout(() => {
                    card.style.transition = 'all 0.6s cubic-bezier(0.16, 1, 0.3, 1)';
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, index * 100);
            });
        });
    </script>
</body>
</html>
