<?php
session_start();
require_once 'config.php';

// Include Composer autoloader for Dompdf
require 'vendor/autoload.php';

use Dompdf\Dompdf;

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$user_id = $_SESSION['user_id'];
$successMsg = '';
$errorMsg = '';
$purchase_id = null;

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'buy') {
    $selectedItemsJson = $_POST['selected_items'] ?? '';
    $cardHolder = trim($_POST['card_holder'] ?? '');
    $cardNumber = trim($_POST['card_number'] ?? '');
    $cardCVV = trim($_POST['card_cvv'] ?? '');

    $errors = [];

    if ($cardHolder === '') $errors[] = "Card holder name is required.";
    if (!preg_match('/^\d{13,19}$/', $cardNumber)) $errors[] = "Card number is invalid.";
    if (!preg_match('/^\d{3,4}$/', $cardCVV)) $errors[] = "CVV is invalid.";

    $selectedItems = json_decode($selectedItemsJson, true);

    if (!is_array($selectedItems) || empty($selectedItems)) {
        $errors[] = "No valid items selected.";
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("INSERT INTO purchases (user_id, purchased_at) VALUES (?, NOW())");
            $stmt->execute([$user_id]);
            $purchase_id = $pdo->lastInsertId();

            $itemStmt = $pdo->prepare("INSERT INTO purchase_items (purchase_id, food_id, quantity, price, total_price) VALUES (?, ?, ?, ?, ?)");
            foreach ($selectedItems as $item) {
                $food_id = intval($item['food_id']);
                $quantity = intval($item['quantity']);

                $foodCheck = $pdo->prepare("SELECT price FROM foods WHERE id = ?");
                $foodCheck->execute([$food_id]);
                $food = $foodCheck->fetch();

                if (!$food) {
                    throw new Exception("Invalid Food Item ID: {$food_id}");
                }

                $price = $food['price'];
                $total_price = $price * $quantity;

                $itemStmt->execute([$purchase_id, $food_id, $quantity, $price, $total_price]);
            }

            $pdo->commit();

            $_SESSION['purchase_id'] = $purchase_id;
            $_SESSION['purchase_items'] = $selectedItems;

            $successMsg = "Purchase successful!";
        } catch (Exception $ex) {
            $pdo->rollBack();
            $errorMsg = "Purchase failed: " . $ex->getMessage();
        }
    } else {
        $errorMsg = implode(' ', $errors);
    }
}

// Handle PDF generation
if (isset($_GET['download_pdf']) && isset($_SESSION['purchase_id'])) {
    $purchase_id = $_SESSION['purchase_id'];

    $stmt = $pdo->prepare("SELECT p.purchase_id, p.purchased_at, u.name, u.student_id FROM purchases p JOIN users u ON p.user_id = u.user_id WHERE p.purchase_id = ?");
    $stmt->execute([$purchase_id]);
    $purchaseInfo = $stmt->fetch();

    $items = $_SESSION['purchase_items'] ?? [];
    $foodIDs = array_map(fn($i) => intval($i['food_id']), $items);

    if (empty($foodIDs)) {
        die("No purchase items found.");
    }

    $placeholders = implode(',', array_fill(0, count($foodIDs), '?'));
    $stmt = $pdo->prepare("SELECT * FROM foods WHERE id IN ($placeholders)");
    $stmt->execute($foodIDs);
    $foods = [];
    foreach ($stmt->fetchAll() as $food) {
        $foods[$food['id']] = $food;
    }

    $html = "<h1 style='text-align:center;color:#667eea;'><i class='fas fa-receipt'></i> ICBT Cafeteria Bill</h1>";
    $html .= "<p><strong>Customer:</strong> " . htmlspecialchars($purchaseInfo['name']) . "</p>";
    $html .= "<p><strong>Student ID:</strong> " . htmlspecialchars($purchaseInfo['student_id'] ?? '') . "</p>";
    $html .= "<p><strong>Purchase Date:</strong> " . htmlspecialchars($purchaseInfo['purchased_at']) . "</p>";

    $html .= "<table style='width:100%;border-collapse:collapse;margin-top:20px;'>";
    $html .= "<thead><tr style='background:#667eea;color:#fff;'>";
    $html .= "<th style='border:1px solid #ccc;padding:8px;'>Food</th>";
    $html .= "<th style='border:1px solid #ccc;padding:8px;'>Qty</th>";
    $html .= "<th style='border:1px solid #ccc;padding:8px;'>Unit Price</th>";
    $html .= "<th style='border:1px solid #ccc;padding:8px;'>Total</th>";
    $html .= "</tr></thead><tbody>";

    $totalAmount = 0;
    foreach ($items as $item) {
        $food_id = intval($item['food_id']);
        $qty = intval($item['quantity']);
        if (!isset($foods[$food_id])) continue;

        $unitPrice = $foods[$food_id]['price'];
        $lineTotal = $unitPrice * $qty;
        $totalAmount += $lineTotal;

        $html .= "<tr>";
        $html .= "<td style='border:1px solid #ccc;padding:8px;'>" . htmlspecialchars($foods[$food_id]['food_name']) . "</td>";
        $html .= "<td style='border:1px solid #ccc;padding:8px;text-align:center;'>" . $qty . "</td>";
        $html .= "<td style='border:1px solid #ccc;padding:8px;text-align:right;'>$" . number_format($unitPrice, 2) . "</td>";
        $html .= "<td style='border:1px solid #ccc;padding:8px;text-align:right;'>$" . number_format($lineTotal, 2) . "</td>";
        $html .= "</tr>";
    }
    $html .= "<tr style='font-weight:bold;'>";
    $html .= "<td colspan='3' style='border:1px solid #ccc;padding:8px;text-align:right;'>Grand Total</td>";
    $html .= "<td style='border:1px solid #ccc;padding:8px;text-align:right;'>$" . number_format($totalAmount, 2) . "</td>";
    $html .= "</tr></tbody></table>";

    $html .= "<p style='margin-top:20px;'>Please present this bill at the ICBT Cafeteria counter.</p>";
    $html .= "<p style='text-align:center;'>Thank you for your purchase!</p>";

    $dompdf = new Dompdf();
    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();
    $dompdf->stream("ICBT_Cafeteria_Bill_{$purchase_id}.pdf", ["Attachment" => true]);

    exit;
}

if (!isset($selectedItems) || !is_array($selectedItems)) {
    if (isset($_GET['food_id']) && isset($_GET['quantity'])) {
        $fid = intval($_GET['food_id']);
        $qty = intval($_GET['quantity']);
        $selectedItems = [ ['food_id' => $fid, 'quantity' => $qty] ];
    } elseif (isset($_GET['items'])) {
        $selectedItems = json_decode($_GET['items'], true);
    } else {
        die("No purchase items specified.");
    }
}

if (!$selectedItems || !is_array($selectedItems)) {
    die("Invalid purchase items.");
}

$foodIDs = array_column($selectedItems, 'food_id');
$placeholders = implode(',', array_fill(0, count($foodIDs), '?'));
$stmt = $pdo->prepare("SELECT * FROM foods WHERE id IN ($placeholders)");
$stmt->execute($foodIDs);
$foodsRaw = $stmt->fetchAll();
$foods = [];
foreach ($foodsRaw as $food) {
    $foods[$food['id']] = $food;
}

function h($s) {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Confirm Purchase - ICBT Cafeteria</title>
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet" />
<style>
/* body,html { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f8fa; margin:0; padding:0; color:#212529; }
.container { max-width:600px; margin:3rem auto; background:#fff; border-radius:15px; box-shadow:0 6px 25px rgba(0,0,0,0.1); padding:2rem; }
h1 { text-align:center; color:#667eea; margin-bottom:2rem; }
.food-list { margin-bottom:2rem; }
.food-item { display:flex; justify-content:space-between; border-bottom:1px solid #eee; padding:8px 0; font-weight:600; }
.food-name { color:#333; }
.food-qty-price { color:#555; }
.total-price { text-align:right; font-weight:700; font-size:1.2rem; margin-bottom:1.5rem; }
form label { display:block; margin-top:1rem; font-weight:600; }
form input { width:100%; padding:10px; margin-top:4px; font-size:1rem; border:1px solid #ced4da; border-radius:8px; outline:none; transition:border-color 0.3s ease; }
form input:focus { border-color:#667eea; box-shadow:0 0 8px rgba(102,126,234,0.4); }
.buy-btn { width:100%; padding:15px; margin-top:20px; background:linear-gradient(135deg,#667eea,#7642); border:none; border-radius:40px; font-size:1.2rem; color:#fff; font-weight:700; cursor:pointer; transition:box-shadow 0.3s ease; }
.buy-btn:hover { box-shadow:0 0 20px #667eea; }
.error { color:#dc3545; text-align:center; margin-bottom:15px; }
.success { color:#28a745; text-align:center; margin-bottom:15px; } */
/* Add these styles to your existing stylesheet */

body, html {
  margin: 0;
  padding: 0;
  background: linear-gradient(135deg, #667eea 0%, #ffffffff 100%);
  font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
  color: #2d3436;
}

.navbar {
  background: #ffffff;
  padding: 1rem 2rem;
  box-shadow: 0 4px 20px rgba(0,0,0,0.05);
  display: flex;
  align-items: center;
  justify-content: space-between;
  border-radius: 0 0 12px 12px;
}

.nav-logo {
  font-size: 1.75rem;
  font-weight: 700;
  color: #4e73df;
}

.nav-right a {
  margin-left: 1rem;
  color: #4e73df;
  text-decoration: none;
  font-weight: 500;
  padding: 0.5rem 1rem;
  border-radius: 8px;
  transition: background 0.3s;
}
.nav-right a:hover {
  background: rgba(78,115,223,0.1);
}

.container {
  max-width: 600px;
  margin: 3rem auto;
  background: #ffffff;
  padding: 2.5rem;
  border-radius: 12px;
  box-shadow: 0 8px 24px rgba(0,0,0,0.08);
}

.container h1 {
  text-align: center;
  color: #4e73df;
  margin-bottom: 2rem;
  font-size: 2rem;
  letter-spacing: 0.5px;
}

.food-list .food-item {
  display: flex;
  justify-content: space-between;
  padding: 0.75rem 0;
  border-bottom: 1px solid #e2e6ea;
  font-weight: 600;
}

.total-price {
  text-align: right;
  font-size: 1.25rem;
  font-weight: 700;
  margin: 1.5rem 0;
  color: #1f2e2e;
}

form label {
  display: block;
  margin-top: 1rem;
  font-weight: 600;
  color: #57606f;
}

form input {
  width: 100%;
  padding: 0.75rem 1rem;
  margin-top: 0.5rem;
  border: 1px solid #d1d5da;
  border-radius: 8px;
  font-size: 1rem;
  transition: border-color 0.3s, box-shadow 0.3s;
}
form input:focus {
  border-color: #4e73df;
  box-shadow: 0 0 0 4px rgba(78,115,223,0.1);
}

.buy-btn {
  width: 100%;
  margin-top: 2rem;
  padding: 0.75rem;
  background: linear-gradient(135deg,#4e73df,#2e59d9);
  border: none;
  border-radius: 40px;
  color: #ffffff;
  font-size: 1.1rem;
  font-weight: 700;
  cursor: pointer;
  transition: box-shadow 0.3s, transform 0.3s;
}
.buy-btn:hover {
  box-shadow: 0 8px 24px rgba(46,89,217,0.4);
  transform: translateY(-2px);
}

.error, .success {
  text-align: center;
  margin-bottom: 1rem;
  font-weight: 600;
}
.error { color: #e74a3b; }
.success { color: #1cc88a; }

/* \"Back to Home\" button */
.back-btn {
  display: inline-block;
  margin-bottom: 1.5rem;
  color: #ffffff;
  background: #858796;
  padding: 0.5rem 1rem;
  border-radius: 8px;
  text-decoration: none;
  font-weight: 600;
  transition: background 0.3s;
}
.back-btn:hover {
  background: #6c757d;
}

</style>
</head>
<body>

<div class="container">
    <h1>Confirm Purchase</h1>
    <?php if (!empty($errorMsg)): ?>
        <div class="error"><?= h($errorMsg) ?></div>
    <?php elseif (!empty($successMsg)): ?>
        <div class="success"><?= h($successMsg) ?></div>
        <div style="text-align:center; margin-top:20px;">
            <a href="?download_pdf=1" target="_blank" style="font-size:1.2rem; color:#667eea; text-decoration:none;">
                <i class="fas fa-file-pdf"></i> Download Your Bill (PDF)
            </a>
            <p style="color:#555; margin-top:10px;">Please show this bill at ICBT Cafeteria Counter</p>
            <p style="margin-top:10px;">
                Rate us at <a href="https://www.icbt_cafeteria.com" target="_blank" style="color:#667eea;">www.icbt_cafeteria.com</a>
            </p>
            <button onclick="window.location.href='home.php'" style="margin-top:20px; background:#7642a8; color:#fff; border:none; border-radius:40px; padding:10px 20px; cursor:pointer;">Close</button>
        </div>
    <?php else: ?>
        <div class="food-list">
        <?php
        $total = 0;
        foreach ($selectedItems as $item):
            $food = $foods[$item['food_id']] ?? null;
            if (!$food) continue;
            $qty = intval($item['quantity']);
            $lineTotal = $food['price'] * $qty;
            $total += $lineTotal;
        ?>
            <div class="food-item">
                <span><?= h($food['name'] ?? $food['food_name']) ?> x <?= $qty ?></span>
                <span>$<?= number_format($lineTotal, 2) ?></span>
            </div>
        <?php endforeach; ?>
        </div>
        <div class="total-price">Total: $<?= number_format($total, 2) ?></div>
        <form method="post" action="">
            <input type="hidden" name="action" value="buy" />
            <input type="hidden" name="selected_items" value="<?= h(json_encode($selectedItems)) ?>" />
            <label for="card_holder">Card Holder Name</label>
            <input type="text" id="card_holder" name="card_holder" required placeholder="John Doe" />
            <label for="card_number">Card Number</label>
            <input type="text" id="card_number" name="card_number" required placeholder="1234 5678 9012 3456" pattern="\d{13,19}" maxlength="19" />
            <label for="card_cvv">CVV</label>
            <input type="text" id="card_cvv" name="card_cvv" required placeholder="123" pattern="\d{3,4}" maxlength="4" />
            <button type="submit" class="buy-btn">Buy Now</button>
        </form>
    <?php endif; ?>
</div>

</body>
</html>
