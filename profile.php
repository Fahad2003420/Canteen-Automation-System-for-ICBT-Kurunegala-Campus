<?php
session_start();
require_once 'config.php';
require_once 'vendor/autoload.php'; // Dompdf autoloader
use Dompdf\Dompdf;

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : $_SESSION['user_id'];

// Fetch user data for navbar
$userName = $_SESSION['name'] ?? 'User';

// Handle Cancel, Confirm, and Comment via AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'cancel_order') {
        $purchaseId = intval($_POST['purchase_id']);
        $stmt = $pdo->prepare("SELECT order_state FROM purchases WHERE purchase_id = ? AND user_id = ?");
        $stmt->execute([$purchaseId, $user_id]);
        $order = $stmt->fetch();
        if (!$order) {
            echo json_encode(['success' => false, 'message' => 'Order not found.']);
            exit;
        }
        if ($order['order_state'] !== 'pending') {
            echo json_encode(['success' => false, 'message' => 'Order cannot be cancelled.']);
            exit;
        }
        $update = $pdo->prepare("UPDATE purchases SET order_state = 'canceled' WHERE purchase_id = ? AND user_id = ?");
        $update->execute([$purchaseId, $user_id]);
        echo json_encode(['success' => true, 'message' => 'Order cancelled successfully.']);
        exit;
    }

    if ($action === 'confirm_order') {
        $purchaseId = intval($_POST['purchase_id']);
        $stmt = $pdo->prepare("SELECT order_state FROM purchases WHERE purchase_id = ? AND user_id = ?");
        $stmt->execute([$purchaseId, $user_id]);
        $order = $stmt->fetch();
        if (!$order) {
            echo json_encode(['success' => false, 'message' => 'Order not found.']);
            exit;
        }
        if ($order['order_state'] !== 'ready') {
            echo json_encode(['success' => false, 'message' => 'Order cannot be confirmed now.']);
            exit;
        }
        $update = $pdo->prepare("UPDATE purchases SET order_state = 'confirmed' WHERE purchase_id = ? AND user_id = ?");
        $update->execute([$purchaseId, $user_id]);
        echo json_encode(['success' => true, 'message' => 'Order confirmed']);
        exit;
    }

    if ($action === 'add_comment') {
        $purchaseId = intval($_POST['purchase_id']);
        $comment = trim($_POST['comment'] ?? '');
        $stmt = $pdo->prepare("SELECT purchase_id FROM purchases WHERE purchase_id = ? AND user_id = ?");
        $stmt->execute([$purchaseId, $user_id]);
        if (!$stmt->fetch()) {
            echo json_encode(['success' => false, 'message' => 'Order not found or permission denied.']);
            exit;
        }
        $update = $pdo->prepare("UPDATE purchases SET comment = ? WHERE purchase_id = ? AND user_id = ?");
        $update->execute([$comment, $purchaseId, $user_id]);
        echo json_encode(['success' => true, 'message' => 'Comment saved.']);
        exit;
    }
}

// Get cart total items count
$cartCount = 0;
try {
    $stmt = $pdo->prepare("SELECT SUM(quantity) FROM cart WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $cartCount = $stmt->fetchColumn() ?? 0;
} catch (PDOException $e) {
    error_log("Cart count error: " . $e->getMessage());
}

// Handle PDF download for a purchase
if (isset($_GET['purchase_id']) && isset($_GET['download_pdf'])) {
    $purchase_id = intval($_GET['purchase_id']);
    try {
        // Fetch purchase info and user info
        $stmt = $pdo->prepare("SELECT p.purchase_id, p.purchased_at, p.order_state, p.comment, u.name, u.student_id FROM purchases p JOIN users u ON p.user_id = u.user_id WHERE p.purchase_id = ? AND p.user_id = ?");
        $stmt->execute([$purchase_id, $user_id]);
        $purchase = $stmt->fetch();
        if (!$purchase) {
            die('Purchase not found or permission denied.');
        }
        // Fetch purchase items with food details
        $itemStmt = $pdo->prepare("SELECT pi.*, f.food_name FROM purchase_items pi JOIN foods f ON pi.food_id = f.id WHERE pi.purchase_id = ?");
        $itemStmt->execute([$purchase_id]);
        $items = $itemStmt->fetchAll();
        // Build HTML for Dompdf
        $html = "<h1 style='text-align:center; color:#667eea;'><i class='fas fa-receipt'></i> ICBT Cafeteria Bill</h1>";
        $html .= "<p><strong>Customer:</strong> " . htmlspecialchars($purchase['name']) . "</p>";
        $html .= "<p><strong>Student ID:</strong> " . htmlspecialchars($purchase['student_id'] ?? '') . "</p>";
        $html .= "<p><strong>Date:</strong> " . htmlspecialchars($purchase['purchased_at']) . "</p>";
        $html .= "<p><strong>Order State:</strong> " . htmlspecialchars(ucfirst($purchase['order_state'])) . "</p>";
        if (!empty($purchase['comment'])) {
            $html .= "<p><strong>Comment:</strong> " . nl2br(htmlspecialchars($purchase['comment'])) . "</p>";
        }
        $html .= "<table style='width:100%; border-collapse:collapse; margin-top:20px;'>";
        $html .= "<thead><tr style='background:#667eea; color:#fff;'>
                    <th style='border:1px solid #ccc; padding:8px;'>Food</th>
                    <th style='border:1px solid #ccc; padding:8px;'>Qty</th>
                    <th style='border:1px solid #ccc; padding:8px;'>Unit Price</th>
                    <th style='border:1px solid #ccc; padding:8px;'>Total</th>
                  </tr></thead><tbody>";
        $grandTotal = 0;
        foreach ($items as $item) {
            $total = $item['price'] * $item['quantity'];
            $grandTotal += $total;
            $html .= "<tr>
                        <td style='border:1px solid #ccc; padding:8px;'>" . htmlspecialchars($item['food_name']) . "</td>
                        <td style='border:1px solid #ccc; padding:8px; text-align:center;'>" . intval($item['quantity']) . "</td>
                        <td style='border:1px solid #ccc; padding:8px; text-align:right;'>$" . number_format($item['price'], 2) . "</td>
                        <td style='border:1px solid #ccc; padding:8px; text-align:right;'>$" . number_format($total, 2) . "</td>
                      </tr>";
        }
        $html .= "<tr style='font-weight:bold;'>
                    <td colspan='3' style='border:1px solid #ccc; padding:8px; text-align:right;'>Grand Total</td>
                    <td style='border:1px solid #ccc; padding:8px; text-align:right;'>$" . number_format($grandTotal, 2) . "</td>
                  </tr>";
        $html .= "</tbody></table>";
        $html .= "<p style='margin-top:20px;'>Please show this bill to ICBT Cafeteria Food counter.</p>";
        $html .= "<p style='text-align:center; color:#667eea;'>Thank you for your purchase!</p>";
        $dompdf = new Dompdf();
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        $dompdf->stream("ICBT_Cafeteria_Bill_{$purchase_id}.pdf", ["Attachment" => true]);
        exit;
    } catch (Exception $e) {
        die("Error generating PDF: " . $e->getMessage());
    }
}

// Fetch user details
$userStmt = $pdo->prepare("SELECT * FROM users WHERE user_id = ?");
$userStmt->execute([$user_id]);
$user = $userStmt->fetch();
if (!$user) die("User not found.");

// Fetch purchases for user
$purchasesStmt = $pdo->prepare("SELECT * FROM purchases WHERE user_id = ? ORDER BY purchased_at DESC");
$purchasesStmt->execute([$user_id]);
$purchases = $purchasesStmt->fetchAll();

function h($s) {
    return htmlspecialchars($s, ENT_QUOTES);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Profile & Orders - ICBT Cafeteria</title>
    <!-- Fonts & Icons -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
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
            
            /* Light theme colors */
            --bg-primary: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            --bg-secondary: #ffffff;
            --bg-card: rgba(255, 255, 255, 0.9);
            --bg-hover: #f1f5f9;
            
            --text-primary: #1e293b;
            --text-secondary: #475569;
            --text-muted: #64748b;
            
            --border-color: #e2e8f0;
            --shadow-light: 0 4px 6px -1px rgba(0, 0, 0, 0.08);
            --shadow-medium: 0 10px 15px -3px rgba(0, 0, 0, 0.12);
            --shadow-heavy: 0 25px 50px -12px rgba(0, 0, 0, 0.20);
            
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

        /* Navigation Bar */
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

        .nav-right {
            display: flex;
            align-items: center;
            gap: 1.5rem;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--text-secondary);
            font-weight: 500;
        }

        .nav-link {
            color: var(--text-secondary);
            text-decoration: none;
            padding: 0.75rem 1rem;
            border-radius: var(--radius-md);
            display: flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s ease;
            font-weight: 500;
            position: relative;
        }

        .nav-link:hover {
            background: var(--bg-hover);
            color: var(--text-primary);
            transform: translateY(-2px);
        }

        .nav-link.logout {
            color: #ef4444;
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
        }

        .nav-button:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-heavy);
        }

        .cart-badge {
            position: absolute;
            top: -8px;
            right: -8px;
            background: #ef4444;
            color: white;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            font-size: 0.75rem;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
        }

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

        /* Profile Section */
        .profile-section {
            margin-bottom: 3rem;
        }

        .section-title {
            font-size: 2rem;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .profile-card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-xl);
            padding: 2.5rem;
            box-shadow: var(--shadow-medium);
            backdrop-filter: blur(10px);
            transition: all 0.3s ease;
        }

        .profile-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-heavy);
        }

        .profile-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 2rem;
        }

        .profile-field {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .profile-label {
            font-weight: 600;
            color: var(--text-secondary);
            text-transform: uppercase;
            font-size: 0.875rem;
            letter-spacing: 0.5px;
        }

        .profile-value {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--text-primary);
            padding: 0.75rem;
            background: var(--bg-hover);
            border-radius: var(--radius-md);
            border-left: 4px solid #667eea;
        }

        /* Orders Section */
        .orders-section {
            margin-bottom: 2rem;
        }

        .orders-grid {
            display: grid;
            gap: 2rem;
        }

        .order-card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-xl);
            overflow: hidden;
            transition: all 0.3s ease;
            box-shadow: var(--shadow-light);
            backdrop-filter: blur(10px);
        }

        .order-card:hover {
            transform: translateY(-6px);
            box-shadow: var(--shadow-heavy);
        }

        .order-header {
            padding: 1.5rem 2rem;
            background: linear-gradient(135deg, var(--bg-hover) 0%, rgba(102, 126, 234, 0.05) 100%);
            border-bottom: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .order-info {
            display: flex;
            align-items: center;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .order-number {
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--text-primary);
        }

        .order-date {
            color: var(--text-secondary);
            font-size: 0.9rem;
        }

        .order-state {
            padding: 0.5rem 1rem;
            border-radius: var(--radius-xl);
            font-weight: 700;
            text-transform: uppercase;
            font-size: 0.8rem;
            letter-spacing: 0.5px;
            box-shadow: var(--shadow-light);
        }

        .state-pending {
            background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
            color: white;
        }

        .state-ready {
            background: linear-gradient(135deg, #06b6d4 0%, #0891b2 100%);
            color: white;
        }

        .state-claimed {
            background: linear-gradient(135deg, #64748b 0%, #475569 100%);
            color: white;
        }

        .state-confirmed {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
        }

        .state-canceled {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
        }

        .order-content {
            padding: 2rem;
        }

        .order-items {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .item-card {
            background: var(--bg-hover);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            padding: 1.5rem;
            transition: all 0.3s ease;
        }

        .item-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-medium);
        }

        .item-name {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--text-primary);
            margin-bottom: 1rem;
        }

        .item-details {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
            color: var(--text-secondary);
        }

        .item-detail {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        /* Order Actions */
        .order-actions {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            align-items: center;
        }

        .action-button {
            padding: 0.75rem 1.5rem;
            border-radius: var(--radius-xl);
            border: none;
            cursor: pointer;
            font-weight: 600;
            font-size: 0.9rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s ease;
            box-shadow: var(--shadow-light);
        }

        .action-button:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-medium);
        }

        .action-button:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none;
        }

        .btn-confirm {
            background: var(--success-gradient);
            color: white;
        }

        .btn-cancel {
            background: var(--danger-gradient);
            color: white;
        }

        .btn-download {
            background: var(--primary-gradient);
            color: white;
        }

        /* Cancel Notice */
        .cancel-notice {
            margin-top: 1rem;
            padding: 1rem 1.5rem;
            background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);
            border: 1px solid #fca5a5;
            border-radius: var(--radius-lg);
            color: #dc2626;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        /* Modal */
        .modal-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.6);
            backdrop-filter: blur(8px);
            justify-content: center;
            align-items: center;
            z-index: 9999;
            animation: fadeIn 0.3s ease;
        }

        .modal {
            background: var(--bg-secondary);
            border-radius: var(--radius-xl);
            padding: 2.5rem;
            max-width: 450px;
            width: 90%;
            text-align: center;
            position: relative;
            box-shadow: var(--shadow-heavy);
            animation: slideUp 0.3s ease;
        }

        .modal-close {
            position: absolute;
            top: 1rem;
            right: 1.5rem;
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--text-secondary);
            cursor: pointer;
            transition: color 0.3s ease;
        }

        .modal-close:hover {
            color: var(--text-primary);
        }

        .modal-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 1rem;
        }

        .modal-message {
            color: var(--text-secondary);
            margin-bottom: 2rem;
            line-height: 1.6;
        }

        .modal-button {
            background: var(--danger-gradient);
            color: white;
            border: none;
            padding: 1rem 2rem;
            border-radius: var(--radius-xl);
            font-weight: 600;
            cursor: pointer;
            width: 100%;
            transition: all 0.3s ease;
            box-shadow: var(--shadow-medium);
        }

        .modal-button:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-heavy);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            background: var(--bg-card);
            border-radius: var(--radius-xl);
            box-shadow: var(--shadow-light);
        }

        .empty-icon {
            font-size: 4rem;
            color: var(--text-muted);
            margin-bottom: 1rem;
        }

        .empty-message {
            font-size: 1.25rem;
            color: var(--text-secondary);
            margin-bottom: 0.5rem;
        }

        .empty-submessage {
            color: var(--text-muted);
        }

        /* Animations */
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @keyframes slideUp {
            from { 
                opacity: 0;
                transform: translateY(20px);
            }
            to { 
                opacity: 1;
                transform: translateY(0);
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

            .nav-right {
                flex-wrap: wrap;
                justify-content: center;
            }

            .profile-grid {
                grid-template-columns: 1fr;
            }

            .order-items {
                grid-template-columns: 1fr;
            }

            .order-header {
                flex-direction: column;
                align-items: flex-start;
            }

            .order-actions {
                flex-direction: column;
                width: 100%;
            }

            .action-button {
                width: 100%;
                justify-content: center;
            }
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
  position: absolute;
  left: 1rem;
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
        <div class="nav-container">
            <div class="nav-logo">
                <i class="fas fa-utensils"></i> ICBT Cafeteria
            </div>
            <div class="nav-right">
                <div class="user-info"><i class="fas fa-user-circle"></i> <?= h($userName) ?></div>
                <button class="nav-button" onclick="window.location.href='home.php'">
                    <i class="fas fa-home"></i> Back to Home
                </button>
                <a href="cart.php" class="nav-link">
                    <i class="fas fa-shopping-cart"></i>
                    <span class="cart-badge"><?= intval($cartCount) ?></span>
                </a>
                <a href="feedback.php" class="nav-link">Feedback</a>
                <a href="logout.php" class="nav-link logout">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>
    </nav>

    <div class="container">
        <!-- Page Header -->
        <div class="page-header">
            <h1 class="page-title">My Profile</h1>
            <p class="page-subtitle">Manage your account and track your orders</p>
        </div>

        <!-- Profile Section -->
        <div class="profile-section">
            <h2 class="section-title"><i class="fas fa-user"></i> Profile Information</h2>
            <div class="profile-card">
                <div class="profile-grid">
                    <div class="profile-field">
                        <label class="profile-label">Full Name</label>
                        <div class="profile-value"><?= h($user['name']) ?></div>
                    </div>
                    <div class="profile-field">
                        <label class="profile-label">Student ID</label>
                        <div class="profile-value"><?= h($user['student_id'] ?? 'N/A') ?></div>
                    </div>
                    <div class="profile-field">
                        <label class="profile-label">Email Address</label>
                        <div class="profile-value"><?= h($user['email'] ?? 'N/A') ?></div>
                    </div>
                    <div class="profile-field">
                        <label class="profile-label">Phone Number</label>
                        <div class="profile-value"><?= h($user['phone'] ?? 'N/A') ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Orders Section -->
        <div class="orders-section">
            <h2 class="section-title"><i class="fas fa-shopping-bag"></i> Order History</h2>

            <?php if (!$purchases): ?>
                <div class="empty-state">
                    <div class="empty-icon"><i class="fas fa-receipt"></i></div>
                    <div class="empty-message">No orders yet</div>
                    <div class="empty-submessage">Start browsing our delicious menu items!</div>
                </div>
            <?php else: ?>
                <div class="orders-grid">
                    <?php foreach ($purchases as $purchase):
                        $itemsStmt = $pdo->prepare("SELECT pi.*, f.food_name FROM purchase_items pi JOIN foods f ON pi.food_id = f.id WHERE pi.purchase_id = ?");
                        $itemsStmt->execute([$purchase['purchase_id']]);
                        $items = $itemsStmt->fetchAll();
                        $state = $purchase['order_state'];
                    ?>
                    <div class="order-card" data-purchase-id="<?= $purchase['purchase_id'] ?>">
                        <div class="order-header">
                            <div class="order-info">
                                <div class="order-number">
                                    <i class="fas fa-hashtag"></i> Order <?= $purchase['purchase_id'] ?>
                                </div>
                                <div class="order-date">
                                    <i class="fas fa-calendar-alt"></i>
                                    <?= date('d M Y, H:i', strtotime($purchase['purchased_at'])) ?>
                                </div>
                            </div>
                            <div class="order-state state-<?= h($state) ?>"><?= ucfirst(h($state)) ?></div>
                        </div>
                        <div class="order-content">
                            <div class="order-items">
                                <?php foreach ($items as $item): ?>
                                <div class="item-card">
                                    <div class="item-name"><i class="fas fa-utensils"></i> <?= h($item['food_name']) ?></div>
                                    <div class="item-details">
                                        <div class="item-detail">
                                            <span>Quantity:</span><strong><?= intval($item['quantity']) ?></strong>
                                        </div>
                                        <div class="item-detail">
                                            <span>Unit Price:</span><strong>Rs<?= number_format($item['price'], 2) ?></strong>
                                        </div>
                                        <div class="item-detail">
                                            <span>Total:</span><strong>Rs<?= number_format($item['total_price'], 2) ?></strong>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>

                            <div class="order-actions">
                                <?php if ($state === 'pending'): ?>
                                    <button class="action-button btn-cancel" onclick="openCancelModal(<?= $purchase['purchase_id'] ?>)">
                                        <i class="fas fa-times"></i> Cancel Order
                                    </button>
                                <?php endif; ?>
                                <?php if ($state === 'ready'): ?>
                                    <button class="action-button btn-confirm" onclick="confirmOrder(<?= $purchase['purchase_id'] ?>)">
                                        <i class="fas fa-check"></i> Confirm Order
                                    </button>
                                <?php endif; ?>
                                <button class="action-button btn-comment" onclick="openCommentModal(<?= $purchase['purchase_id'] ?>)">
                                    <i class="fas fa-comment"></i> Comment
                                </button>
                                <a href="profile.php?purchase_id=<?= $purchase['purchase_id'] ?>&download_pdf=1" target="_blank" class="action-button btn-download">
                                    <i class="fas fa-download"></i> Download PDF
                                </a>
                            </div>

                            <?php if ($state === 'canceled'): ?>
                            <div class="cancel-notice">
                                <i class="fas fa-exclamation-triangle"></i>
                                Order is canceled. Please show the receipt at the cafeteria for refund.
                            </div>
                            <?php endif; ?>

                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Cancel Modal -->
    <div id="cancelModal" class="modal-overlay">
        <div class="modal">
            <span class="modal-close" onclick="closeCancelModal()">&times;</span>
            <h3 class="modal-title"><i class="fas fa-exclamation-triangle"></i> Cancel Order</h3>
            <p class="modal-message">
                Are you sure you want to cancel this order?<br>
                Refund requires showing receipt at the cafeteria counter.
            </p>
            <button id="confirmCancelBtn" class="modal-button">
                <i class="fas fa-check"></i> Yes, Cancel Order
            </button>
        </div>
    </div>

    <!-- Comment Modal -->
    <div id="commentModal" class="modal-overlay">
        <div class="modal">
            <span class="modal-close" onclick="closeCommentModal()">&times;</span>
            <h3 class="modal-title"><i class="fas fa-comment"></i> Leave a Comment</h3>
            <textarea id="commentText" rows="5" style="width:100%; padding:1rem; border-radius:12px; border:1px solid #ccc;" placeholder="Your comment..."></textarea>
            <button id="submitCommentBtn" class="modal-button" style="margin-top:1rem; background:var(--accent);">
                <i class="fas fa-paper-plane"></i> Submit Comment
            </button>
        </div>
    </div>

    <script>
        let cancelPurchaseId = null;
        let commentPurchaseId = null;

        // Cancel modal controls
        function openCancelModal(purchaseId) {
            cancelPurchaseId = purchaseId;
            document.getElementById('cancelModal').style.display = 'flex';
            document.body.style.overflow = 'hidden';
        }
        function closeCancelModal() {
            cancelPurchaseId = null;
            document.getElementById('cancelModal').style.display = 'none';
            document.body.style.overflow = 'auto';
        }
        document.getElementById('confirmCancelBtn').addEventListener('click', function() {
            this.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Cancelling...';
            this.disabled = true;
            fetch('profile.php', {
                method: 'POST',
                headers: {'Content-Type':'application/x-www-form-urlencoded'},
                body: `action=cancel_order&purchase_id=${cancelPurchaseId}`
            })
            .then(res=>res.json()).then(data=>{
                alert(data.message);
                if(data.success) location.reload();
            }).finally(()=>{
                this.disabled = false;
                this.innerHTML = '<i class="fas fa-check"></i> Yes, Cancel Order';
                closeCancelModal();
            });
        });

        // Confirm order
        function confirmOrder(purchaseId) {
            const btn = event.currentTarget;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Confirming...';
            btn.disabled = true;
            fetch('profile.php', {
                method: 'POST',
                headers: {'Content-Type':'application/x-www-form-urlencoded'},
                body: `action=confirm_order&purchase_id=${purchaseId}`
            })
            .then(res=>res.json()).then(data=>{
                alert(data.message);
                if(data.success) location.reload();
            })
            .finally(()=>{ btn.disabled=false; btn.innerHTML='<i class="fas fa-check"></i> Confirm Order'; });
        }

        // Comment modal controls
        function openCommentModal(purchaseId) {
            commentPurchaseId = purchaseId;
            document.getElementById('commentText').value = '';
            document.getElementById('commentModal').style.display = 'flex';
            document.body.style.overflow = 'hidden';
        }
        function closeCommentModal() {
            commentPurchaseId = null;
            document.getElementById('commentModal').style.display = 'none';
            document.body.style.overflow = 'auto';
        }
        document.getElementById('submitCommentBtn').addEventListener('click', function() {
            const comment = encodeURIComponent(document.getElementById('commentText').value);
            if (!comment.trim()) {
                alert('Please enter a comment.');
                return;
            }
            this.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
            this.disabled = true;
            fetch('profile.php', {
                method: 'POST',
                headers: {'Content-Type':'application/x-www-form-urlencoded'},
                body: `action=add_comment&purchase_id=${commentPurchaseId}&comment=${comment}`
            })
            .then(res=>res.json()).then(data=>{
                alert(data.message);
                if(data.success) location.reload();
            })
            .finally(() => {
                this.disabled = false;
                this.innerHTML = '<i class="fas fa-paper-plane"></i> Submit Comment';
                closeCommentModal();
            });
        });

        // Close modals on outside click or Esc
        document.querySelectorAll('.modal-overlay').forEach(overlay => {
            overlay.addEventListener('click', e => {
                if (e.target === overlay) {
                    closeCancelModal();
                    closeCommentModal();
                }
            });
        });
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape') {
                closeCancelModal();
                closeCommentModal();
            }
        });

        // Stagger animation
        document.addEventListener('DOMContentLoaded', function() {
            const cards = document.querySelectorAll('.order-card');
            cards.forEach((card, i) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                setTimeout(() => {
                    card.style.transition = 'all 0.6s cubic-bezier(0.16,1,0.3,1)';
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, i * 100);
            });
        });
    </script>
</body>
</html>
