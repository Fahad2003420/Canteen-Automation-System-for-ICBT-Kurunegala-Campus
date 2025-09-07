<?php
session_start();
require_once 'config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Set PDO error mode
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// For demo, assuming user_id corresponds to staff/admin viewing all orders
// You can add auth checks accordingly

// Handle AJAX state change
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $purchase_id = intval($_POST['purchase_id'] ?? 0);

    if (!$purchase_id) {
        echo json_encode(['success' => false, 'message' => 'Invalid purchase ID']);
        exit;
    }

    if ($action === 'mark_ready') {
        // Mark order as 'ready' only if currently 'pending'
        $stmt = $pdo->prepare("SELECT order_state FROM purchases WHERE purchase_id = ?");
        $stmt->execute([$purchase_id]);
        $order = $stmt->fetch();

        if (!$order) {
            echo json_encode(['success' => false, 'message' => 'Order not found']);
            exit;
        }

        if ($order['order_state'] === 'pending') {
            $update = $pdo->prepare("UPDATE purchases SET order_state = 'ready' WHERE purchase_id = ?");
            $update->execute([$purchase_id]);
            echo json_encode(['success' => true, 'new_state' => 'ready']);
            exit;
        } else {
            echo json_encode(['success' => false, 'message' => "Cannot mark 'ready' in current state"]);
            exit;
        }
    }
    elseif ($action === 'mark_claimed') {
        // Mark order as 'claimed' only if currently 'ready'
        $stmt = $pdo->prepare("SELECT order_state FROM purchases WHERE purchase_id = ?");
        $stmt->execute([$purchase_id]);
        $order = $stmt->fetch();

        if (!$order) {
            echo json_encode(['success' => false, 'message' => 'Order not found']);
            exit;
        }

        if ($order['order_state'] === 'ready') {
            $update = $pdo->prepare("UPDATE purchases SET order_state = 'claimed' WHERE purchase_id = ?");
            $update->execute([$purchase_id]);
            echo json_encode(['success' => true, 'new_state' => 'claimed']);
            exit;
        } else {
            echo json_encode(['success' => false, 'message' => "Cannot mark 'claimed' in current state"]);
            exit;
        }
    }

    echo json_encode(['success' => false, 'message' => 'Invalid action']);
    exit;
}

// Fetch all purchases with user info
$stmt = $pdo->prepare("
    SELECT p.*, u.name
    FROM purchases p
    JOIN users u ON p.user_id = u.user_id
    ORDER BY p.purchased_at DESC
");
$stmt->execute();
$purchases = $stmt->fetchAll();

function h($s) {
    return htmlspecialchars($s, ENT_QUOTES);
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Cafeteria Management - ICBT Cafeteria</title>
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet" />
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet" />
<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: "Inter", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    background: linear-gradient(135deg, #667eea 0%, #ffffffff 100%);
    min-height: 100vh;
    color: #2d3748;
    line-height: 1.6;
}

.navbar {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(10px);
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
    position: sticky;
    top: 0;
    z-index: 1000;
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 1rem 2rem;
    margin-bottom: 2rem;
    border-bottom: 1px solid rgba(255, 255, 255, 0.2);
}

.navbar .logo {
    font-size: 1.75rem;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    font-weight: 700;
    display: flex;
    align-items: center;
    gap: 0.75rem;
    letter-spacing: -0.02em;
}

.navbar .logo i {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}

.navbar .nav-links {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.navbar .nav-links a {
    color: #4a5568;
    font-weight: 500;
    text-decoration: none;
    padding: 0.75rem 1.5rem;
    border-radius: 50px;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
    text-transform: capitalize;
    letter-spacing: 0.025em;
}

.navbar .nav-links a::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    transition: left 0.3s ease;
    z-index: -1;
}

.navbar .nav-links a:hover::before {
    left: 0;
}

.navbar .nav-links a:hover {
    color: white;
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(102, 126, 234, 0.3);
}

.container {
    max-width: 1200px;
    margin: auto;
    padding: 2rem;
}

.container h1 {
    font-size: 2.5rem;
    font-weight: 700;
    color: #2d3748;
    text-align: center;
    margin-bottom: 3rem;
    background: linear-gradient(135deg, #2d3748 0%, #4a5568 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    letter-spacing: -0.02em;
}

.purchase-card {
    background: rgba(255, 255, 255, 0.9);
    backdrop-filter: blur(10px);
    border-radius: 24px;
    box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
    margin-bottom: 2rem;
    padding: 2rem;
    border: 1px solid rgba(255, 255, 255, 0.2);
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.purchase-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(90deg, #667eea 0%, #764ba2 100%);
}

.purchase-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 25px 50px rgba(0, 0, 0, 0.15);
}

.purchase-header {
    display: flex;
    justify-content: space-between;
    flex-wrap: wrap;
    align-items: center;
    margin-bottom: 1.5rem;
    padding-bottom: 1rem;
    border-bottom: 2px solid #f7fafc;
}

.purchase-info {
    font-weight: 600;
    color: #2d3748;
    font-size: 1.1rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.purchase-info::before {
    content: '#';
    color: #667eea;
    font-weight: 700;
}

.purchase-state {
    padding: 0.5rem 1.2rem;
    border-radius: 50px;
    font-weight: 600;
    color: white;
    text-transform: uppercase;
    font-size: 0.85rem;
    letter-spacing: 0.05em;
    user-select: none;
    position: relative;
    overflow: hidden;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
}

.state-pending {
    background: linear-gradient(135deg, #ffd700 0%, #ffed4e 100%);
    color: #744210;
    box-shadow: 0 4px 15px rgba(255, 215, 0, 0.3);
}

.state-ready {
    background: linear-gradient(135deg, #38b2ac 0%, #4fd1c7 100%);
    box-shadow: 0 4px 15px rgba(56, 178, 172, 0.3);
}

.state-claimed {
    background: linear-gradient(135deg, #718096 0%, #a0aec0 100%);
    box-shadow: 0 4px 15px rgba(113, 128, 150, 0.3);
}

.state-confirmed {
    background: linear-gradient(135deg, #48bb78 0%, #68d391 100%);
    box-shadow: 0 4px 15px rgba(72, 187, 120, 0.3);
}

.state-canceled {
    background: linear-gradient(135deg, #f56565 0%, #fc8181 100%);
    box-shadow: 0 4px 15px rgba(245, 101, 101, 0.3);
}

.purchase-items {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 1.5rem;
    margin-bottom: 1.5rem;
}

.item-card {
    background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
    border-radius: 16px;
    padding: 1.5rem;
    border: 1px solid rgba(255, 255, 255, 0.5);
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.item-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 3px;
    background: linear-gradient(90deg, #667eea 0%, #764ba2 100%);
    transform: scaleX(0);
    transition: transform 0.3s ease;
}

.item-card:hover::before {
    transform: scaleX(1);
}

.item-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
}

.item-card h4 {
    margin: 0 0 1rem;
    font-size: 1.2rem;
    color: #2d3748;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.item-card h4::before {
    content: '🍽️';
    font-size: 1rem;
}

.item-details {
    font-size: 0.95rem;
    color: #4a5568;
    line-height: 1.8;
}

.item-details strong {
    color: #2d3748;
    font-weight: 600;
}

.button-group {
    display: flex;
    gap: 1rem;
    flex-wrap: wrap;
    justify-content: flex-start;
}

.button {
    cursor: pointer;
    padding: 0.875rem 2rem;
    border: none;
    border-radius: 50px;
    font-weight: 600;
    font-size: 0.95rem;
    color: white;
    user-select: none;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    min-width: 120px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
}

.button::before {
    content: '';
    position: absolute;
    top: 50%;
    left: 50%;
    width: 0;
    height: 0;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.2);
    transition: all 0.3s ease;
    transform: translate(-50%, -50%);
}

.button:hover::before {
    width: 100%;
    height: 100%;
}

.button:hover:not(:disabled) {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(0, 0, 0, 0.2);
}

.button:active:not(:disabled) {
    transform: translateY(0);
}

.button:disabled {
    opacity: 0.6;
    cursor: not-allowed;
    transform: none !important;
    box-shadow: none !important;
}

.btn-ready {
    background: linear-gradient(135deg, #38b2ac 0%, #4fd1c7 100%);
    box-shadow: 0 4px 15px rgba(56, 178, 172, 0.3);
}

.btn-ready::after {
    content: '✓';
    margin-left: 0.25rem;
}

.btn-claimed {
    background: linear-gradient(135deg, #718096 0%, #a0aec0 100%);
    box-shadow: 0 4px 15px rgba(113, 128, 150, 0.3);
}

.btn-claimed::after {
    content: '📦';
    margin-left: 0.25rem;
}

.btn-disabled {
    background: linear-gradient(135deg, #cbd5e0 0%, #e2e8f0 100%);
    color: #a0aec0;
}

.btn-pdf {
    background: linear-gradient(135deg, #3182ce 0%, #63b3ed 100%);
    box-shadow: 0 4px 15px rgba(49, 130, 206, 0.3);
}

.btn-pdf::after {
    content: '📄';
    margin-left: 0.25rem;
}

.comment {
    margin-top: 1.5rem;
    font-size: 0.95rem;
    font-style: italic;
    color: #4a5568;
    background: linear-gradient(135deg, #f8fafc 0%, #edf2f7 100%);
    padding: 1rem 1.5rem;
    border-radius: 12px;
    border-left: 4px solid #667eea;
    position: relative;
}

.comment::before {
    content: '💬';
    position: absolute;
    top: 1rem;
    right: 1rem;
    opacity: 0.7;
}

/* Responsive Design */
@media (max-width: 768px) {
    .navbar {
        padding: 1rem;
        flex-direction: column;
        gap: 1rem;
    }
    
    .navbar .logo {
        font-size: 1.5rem;
    }
    
    .container {
        padding: 1rem;
    }
    
    .container h1 {
        font-size: 2rem;
        margin-bottom: 2rem;
    }
    
    .purchase-card {
        padding: 1.5rem;
    }
    
    .purchase-items {
        grid-template-columns: 1fr;
    }
    
    .purchase-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 1rem;
    }
    
    .button-group {
        flex-direction: column;
    }
    
    .button {
        width: 100%;
    }
}

/* Loading Animation */
.button.loading {
    pointer-events: none;
    opacity: 0.7;
}

.button.loading::after {
    content: '';
    width: 16px;
    height: 16px;
    border: 2px solid transparent;
    border-top: 2px solid currentColor;
    border-radius: 50%;
    animation: spin 1s linear infinite;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

/* Scroll Animation */
.purchase-card {
    animation: slideInUp 0.6s ease-out;
}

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

/* Success Message */
.success-message {
    position: fixed;
    top: 20px;
    right: 20px;
    background: linear-gradient(135deg, #48bb78 0%, #68d391 100%);
    color: white;
    padding: 1rem 1.5rem;
    border-radius: 12px;
    font-weight: 600;
    z-index: 10000;
    transform: translateX(100%);
    transition: transform 0.3s ease;
}

.success-message.show {
    transform: translateX(0);
}
/* Navigation Bar */
        .navbar {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            box-shadow: 0 2px 20px rgba(0, 0, 0, 0.1);
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .nav-container {
            max-width: 1200px;
            margin: 0 auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 2rem;
        }

        .nav-logo h2 {
            color: #667eea;
            font-size: 1.5rem;
        }

        .nav-menu {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .nav-link {
            color: #666;
            text-decoration: none;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .nav-link:hover {
            background-color: #f0f0f0;
            color: #667eea;
        }

        .nav-link.logout {
            color: #e74c3c;
        }



</style>
</head>
<body>

<nav class="navbar">
    <div class="logo">
        <i class="fas fa-utensils"></i> Cafeteria Management - ICBT Cafeteria
    </div>
    <div class="nav-links">
        <a href="cafeteria.php">Home</a>
        
        <a href="analytics.php">Analytics</a>
                        <a href="Cafeteria_profile.php" class="btn cafeteria-btn">
  <i class="fas fa-utensils"></i> Cafeteria
</a>





                <a href="logout.php" class="nav-link logout">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
    </div>
</nav>

<div class="container">
    <h1>Order Management Dashboard</h1>

    <?php if (!$purchases): ?>
        <div style="text-align: center; padding: 3rem; color: #4a5568; font-size: 1.1rem;">
            <i class="fas fa-inbox" style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.5;"></i>
            <p>No orders found yet.</p>
        </div>
    <?php else: ?>
        <?php foreach ($purchases as $purchase):

            $purchase_id = $purchase['purchase_id'];
            $state = $purchase['order_state'];

            $itemsStmt = $pdo->prepare("SELECT pi.*, f.food_name FROM purchase_items pi JOIN foods f ON pi.food_id = f.id WHERE pi.purchase_id = ?");
            $itemsStmt->execute([$purchase_id]);
            $items = $itemsStmt->fetchAll();

            ?>

            <div class="purchase-card" data-purchase-id="<?= $purchase_id ?>">
                <div class="purchase-header">
                    <div class="purchase-info">Order <?= $purchase_id ?> - <?= date('d M Y H:i', strtotime($purchase['purchased_at'])) ?></div>
                    <div class="purchase-state state-<?= $state ?>"><?= ucfirst($state) ?></div>
                </div>

                <div class="purchase-items">
                    <?php foreach ($items as $item): ?>
                        <div class="item-card">
                            <h4><?= h($item['food_name']) ?></h4>
                            <div class="item-details">
                                <strong>Quantity:</strong> <?= intval($item['quantity']) ?><br>
                                <strong>Unit Price:</strong> Rs<?= number_format($item['price'], 2) ?><br>
                                <strong>Total:</strong> Rs<?= number_format($item['total_price'], 2) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if (!empty($purchase['comment'])): ?>
                    <div class="comment"><?= nl2br(h($purchase['comment'])) ?></div>
                <?php endif; ?>

                <div class="button-group">
                    <?php if ($state === 'pending'): ?>
                        <button class="button btn-ready" onclick="changeState(<?= $purchase_id ?>, 'ready', this)">Mark Ready</button>
                    <?php elseif ($state === 'ready'): ?>
                        <button class="button btn-claimed" onclick="changeState(<?= $purchase_id ?>, 'claimed', this)">Mark Claimed</button>
                    <?php endif; ?>

                    <!-- <a href="Cafe_admin_profile.php?purchase_id=<?= $purchase_id ?>&download_pdf=1" target="_blank" class="button btn-pdf">Download PDF</a> -->
                </div>

            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script>
function showSuccessMessage(message) {
    const successEl = document.createElement('div');
    successEl.className = 'success-message';
    successEl.textContent = message;
    document.body.appendChild(successEl);
    
    setTimeout(() => successEl.classList.add('show'), 100);
    setTimeout(() => {
        successEl.classList.remove('show');
        setTimeout(() => document.body.removeChild(successEl), 300);
    }, 3000);
}

function changeState(purchaseId, newState, btn) {
    btn.disabled = true;
    btn.classList.add('loading');
    
    fetch('Cafeteria_profile.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: `action=${newState === 'ready' ? 'mark_ready' : 'mark_claimed'}&purchase_id=${purchaseId}`
    }).then(res => res.json())
      .then(data => {
          btn.classList.remove('loading');
          if (data.success) {
              btn.style.display = 'none';
              showSuccessMessage(`Order #${purchaseId} marked as ${newState}!`);
              
              if (newState === 'ready') {
                  // Show claimed button
                  const claimedBtn = document.createElement('button');
                  claimedBtn.textContent = 'Mark Claimed';
                  claimedBtn.className = 'button btn-claimed';
                  claimedBtn.onclick = () => changeState(purchaseId, 'claimed', claimedBtn);
                  btn.parentNode.appendChild(claimedBtn);
              }
              // Update order state label color and text
              const card = btn.closest('.purchase-card');
              const stateElem = card.querySelector('.purchase-state');
              stateElem.textContent = newState.charAt(0).toUpperCase() + newState.slice(1);
              stateElem.className = `purchase-state state-${newState}`;
          } else {
              alert(data.message || 'Failed to update state');
              btn.disabled = false;
          }
      }).catch(() => {
          btn.classList.remove('loading');
          alert('Network error');
          btn.disabled = false;
      });
}
</script>

</body>
</html>