<?php
session_start();
require_once 'config.php';

// Fetch user data for display (for nav)
$user_name = $_SESSION['name'] ?? 'User';
$user_id   = $_SESSION['user_id'] ?? 0;

// Redirect if not logged in
if (!$user_id) {
    header("Location: login.php");
    exit;
}

// Handle Add to Cart logic
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_to_cart') {
    header('Content-Type: application/json');
    $food_id  = intval($_POST['food_id'] ?? 0);
    $quantity = max(1, intval($_POST['quantity'] ?? 1));
    try {
        // Get food price
        $stmt = $pdo->prepare("SELECT price FROM foods WHERE id = ? AND status = 'show'");
        $stmt->execute([$food_id]);
        $food = $stmt->fetch();
        if (!$food) {
            echo json_encode(['success' => false, 'message' => 'Food not found.']);
            exit();
        }
        $price       = $food['price'];
        $total_price = $price * $quantity;
        // Check if food already in cart
        $checkStmt = $pdo->prepare("SELECT cart_id, quantity FROM cart WHERE user_id = ? AND food_id = ?");
        $checkStmt->execute([$user_id, $food_id]);
        $exist = $checkStmt->fetch();
        if ($exist) {
            $newQuantity = $exist['quantity'] + $quantity;
            $newTotal    = $price * $newQuantity;
            $updateStmt  = $pdo->prepare("UPDATE cart SET quantity = ?, total_price = ?, updated_at = NOW() WHERE cart_id = ?");
            $updateStmt->execute([$newQuantity, $newTotal, $exist['cart_id']]);
        } else {
            $insertStmt = $pdo->prepare("INSERT INTO cart (user_id, food_id, quantity, price, total_price) VALUES (?, ?, ?, ?, ?)");
            $insertStmt->execute([$user_id, $food_id, $quantity, $price, $total_price]);
        }
        // Count total items in cart
        $countStmt = $pdo->prepare("SELECT SUM(quantity) FROM cart WHERE user_id = ?");
        $countStmt->execute([$user_id]);
        $cartCount = $countStmt->fetchColumn() ?: 0;
        echo json_encode(['success' => true, 'cartCount' => $cartCount]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'DB error: ' . $e->getMessage()]);
    }
    exit();
}

// Get cart total items count
$cartCount = 0;
try {
    $stmt = $pdo->prepare("SELECT SUM(quantity) FROM cart WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $cartCount = $stmt->fetchColumn() ?: 0;
} catch (PDOException $e) {
    error_log("Cart count error: " . $e->getMessage());
}

// Fetch all foods (visible only)
$foods = [];
try {
    $stmt = $pdo->prepare("SELECT * FROM foods WHERE status = 'show' ORDER BY meal_type, food_name");
    $stmt->execute();
    $foods = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Fetch foods error: " . $e->getMessage());
}


// // Fetch all feedback for footer
// $allFeedback = [];
// try {
//     $fbStmt = $pdo->query("
//         SELECT fb.feedback_id, u.name AS user_name, f.food_name, fb.feedback, fb.rating, fb.created_at
//         FROM feedback fb
//         JOIN users u ON fb.user_id = u.user_id
//         JOIN foods f ON fb.food_id = f.id
//         ORDER BY fb.created_at DESC
//     ");
//     $allFeedback = $fbStmt->fetchAll();
// } catch (PDOException $e) {
//     error_log("Fetch feedback error: " . $e->getMessage());
// }

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>ICBT Cafeteria - Home</title>
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet" />
<link href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css" rel="stylesheet"/>

  <!-- bootstrap core css -->
  <link rel="stylesheet" type="text/css" href="css/bootstrap.css" />

  <!--owl slider stylesheet -->
  <link rel="stylesheet" type="text/css" href="https://cdnjs.cloudflare.com/ajax/libs/OwlCarousel2/2.3.4/assets/owl.carousel.min.css" />
  <!-- nice select  -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/jquery-nice-select/1.1.0/css/nice-select.min.css" integrity="sha512-CruCP+TD3yXzlvvijET8wV5WxxEh5H8P4cmz0RFbKK6FlZ2sYl3AEsKlLPHbniXKSrDdFewhbmBK5skbdsASbQ==" crossorigin="anonymous" />
  <!-- font awesome style -->
  <link href="css/font-awesome.min.css" rel="stylesheet" />

  <!-- Custom styles for this template -->
  <link href="css/style.css" rel="stylesheet" />
  <!-- responsive style -->
  <link href="css/responsive.css" rel="stylesheet" />
<style>
:root {
  --bg-gradient: linear-gradient(135deg,#f8fafc 0%,#e2e8f0 100%);
  --card-bg: #ffffff;
  --text-primary: #1e293b;
  --text-secondary: #475569;
  --accent: #667eea;
  --accent-dark: #764ba2;
  --success: #28a745;
  --danger: #dc3545;
  --radius: 12px;
  --shadow: 0 4px 12px rgba(0,0,0,0.1);
}


.food-container {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
  gap: 2rem;
  padding: 0 2rem 2rem;
  max-width: 1200px;    /* constrain width */
  margin: 3rem auto 0;  /* top margin and auto horizontal centering */
}



*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Segoe UI',sans-serif;background: linear-gradient(135deg, #667eea 0%, #ffffffff 100%);

.navbar{background:rgba(255, 255, 255, 0.9);backdrop-filter:blur(10px);box-shadow:var(--shadow);position:sticky;top:0;z-index:1000;padding:1rem 2rem;display:flex;justify-content:space-between;align-items:center}
.nav-logo{font-size:1.5rem;font-weight:700;color:var(--accent);display:flex;align-items:center;gap:0.5rem}
.nav-right{display:flex;align-items:center;gap:1.5rem}
.user{color:var(--text-secondary);font-weight:500}
.cart-icon{position:relative;font-size:1.4rem;color:var(--accent);cursor:pointer}
.cart-badge{position:absolute;top:-6px;right:-10px;background:var(--danger);color:#fff;width:18px;height:18px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:0.75rem;font-weight:600}
.slider_section{margin-bottom:2rem}
.slider_section {
  background: transparent !important;
}
.slider_section .carousel-item {
  background: transparent !important;
}

.carousel-item{height:60vh;min-height:350px;background:var(--bg-gradient);display:flex;align-items:center}
.detail-box{padding:2rem;background:rgba(255,255,255,0.8);border-radius:var(--radius);box-shadow:var(--shadow)}
.detail-box h1{font-size:2.5rem;color:var(--accent);margin-bottom:1rem}
.detail-box p{color:var(--text-secondary);margin-bottom:1.5rem}
.btn1{background:var(--accent);color:#fff;padding:0.75rem 1.5rem;border-radius:var(--radius);text-decoration:none;font-weight:600;transition:background 0.3s}
.btn1:hover{background:var(--accent-dark)}
.food-container{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:2rem;padding:0 2rem 2rem}
.food-card{background:var(--card-bg);border-radius:var(--radius);box-shadow:var(--shadow);overflow:hidden;display:flex;flex-direction:column;transition:transform .3s}
.food-card:hover{transform:translateY(-5px)}
.food-image{height:200px;position:relative;overflow:hidden}
.food-image img{width:100%;height:100%;object-fit:cover;transition:transform .3s}
.food-card:hover .food-image img{transform:scale(1.05)}
.health-badge{position:absolute;top:1rem;left:1rem;padding:0.25rem .75rem;border-radius:var(--radius);background:var(--success);color:#fff;font-weight:600;font-size:.85rem;text-transform:uppercase}
.health-badge.not_healthy{background:var(--danger)}
.food-info{padding:1.5rem;flex:1;display:flex;flex-direction:column}
.food-name{font-size:1.25rem;font-weight:700;margin-bottom:0.5rem;color:var(--text-primary)}
.food-price-cal{display:flex;justify-content:space-between;margin-bottom:1rem;color:var(--text-secondary)}
.food-price, .food-calories{display:flex;align-items:center;gap:0.3rem;font-weight:600}
.actions{margin-top:auto;display:flex;gap:0.5rem}
.btn{flex:1;padding:0.75rem;border:none;border-radius:var(--radius);font-weight:600;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:0.5rem;transition:transform .3s,box-shadow .3s}
.btn-buy{background:var(--success);color:#fff}
.btn-buy:hover{transform:translateY(-3px);box-shadow:0 6px 20px rgba(40,167,69,0.4)}
.btn-cart{background:var(--accent);color:#fff}
.btn-cart:hover{transform:translateY(-3px);box-shadow:0 6px 20px rgba(102,126,234,0.4)}
.feedback-footer{background:var(--card-bg);padding:2rem;margin-top:4rem;border-radius:var(--radius);box-shadow:var(--shadow);max-width:1200px;margin:4rem auto;}
.feedback-footer h2{color:var(--accent);margin-bottom:1rem}
.feedback-list{max-height:300px;overflow-y:auto;margin-bottom:1rem}
.feedback-item{padding:1rem;border-bottom:1px solid #e5e7eb}
.feedback-item:last-child{border-bottom:none}
.feedback-item .stars{color:#fbbf24;margin-bottom:.5rem;display:block}
.rate-btn{display:block;margin:0 auto;padding:1rem 2rem;background:var(--accent);color:#fff;border:none;border-radius:var(--radius);font-size:1.1rem;cursor:pointer;transition:background .3s}
.rate-btn:hover{background:var(--accent-dark)}
@media(max-width:600px){.food-container{grid-template-columns:1fr;padding:0 1rem}}

/* ensure only one slide is visible & enable sliding */
.slider_section .carousel-inner {
  display: flex;
  overflow: hidden;
}

.slider_section .carousel-item {
  flex: 0 0 100%;
  max-width: 100%;
  transition: transform 0.5s ease-in-out;
}

/* optional: make indicators inline and centered */
.slider_section .carousel-indicators {
  display: flex !important;
  justify-content: center;
  gap: 0.5rem;
  bottom: 1rem;
}
.slider_section .carousel-indicators li {
  width: 12px;
  height: 12px;
  border-radius: 50%;
  background: rgba(255,255,255,0.8);
  border: none;
}
.slider_section .carousel-indicators .active {
  background: #fff;
}

.feedback-footer {
  background: #fafafa;           /* light background */
  color: #333;                   /* dark text */
  padding: 3rem 1.5rem;
  border-radius: 12px;
  box-shadow: 0 4px 12px rgba(0,0,0,0.1);
  max-width: 1000px;             /* constrain width */
  margin: 4rem auto 2rem;        /* center and vertical spacing */
}
.feedback-footer .inner {
  margin: 0 auto;
}
.feedback-footer h2 {
  text-align: center;
  font-size: 2rem;
  margin-bottom: 1.5rem;
  color: var(--accent);
}
.feedback-list {
  max-height: 280px;
  overflow-y: auto;
  margin-bottom: 2rem;
  border-top: 1px solid #ddd;
  padding-top: 1rem;
}
.feedback-item {
  padding: 1rem 0;
  border-bottom: 1px solid #ddd;
  transition: background 0.3s;
}
.feedback-item:hover {
  background: rgba(0,0,0,0.03);
}
.feedback-item .stars {
  color: #f1c40f;
  font-size: 1.2rem;
  margin-bottom: 0.5rem;
}
.feedback-item .meta {
  font-size: 0.875rem;
  color: #666;
  margin-bottom: 0.5rem;
}
.feedback-item .meta .user,
.feedback-item .meta .food {
  color: #333;
  font-weight: bold;
}
.feedback-item .meta time {
  float: right;
  color: #999;
}
.feedback-item .comment {
  line-height: 1.5;
  color: #444;
}
.rate-btn {
  display: block;
  margin: 0 auto;
  padding: 1rem 2rem;
  background: var(--accent);
  color: #fff;
  border: none;
  border-radius: 8px;
  font-size: 1.125rem;
  font-weight: 600;
  cursor: pointer;
  transition: background 0.3s, transform 0.3s;
}
.rate-btn i {
  margin-right: 0.5rem;
}
.rate-btn:hover {
  background: var(--accent-dark);
  transform: translateY(-2px);
}
.no-feedback {
  text-align: center;
  color: #666;
  font-size: 1rem;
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

<nav class="navbar">
  <div class="nav-logo"><i class="fas fa-utensils"></i> ICBT Cafeteria</div>
  <div class="nav-right">
    <div class="user"><i class="fas fa-user"></i> <?= htmlspecialchars($user_name) ?></div>
    <a href="Home.php"><i class=""></i>Home</a>
    <div class="cart-icon" onclick="location.href='cart.php'">
      <i class="fas fa-shopping-cart"></i>
      <span class="cart-badge" id="cart-count"><?= intval($cartCount) ?></span>
    </div>
    <a href="profile.php"><i class="fas fa-user"></i> Profile</a>
    <a href="feedback.php"><i class="fas fa-comment-dots"></i> Feedback</a>
    <a href="logout.php" style="color:var(--danger);font-weight:600;"><i class="fas fa-sign-out-alt"></i> Logout</a>
  </div>
</nav>

  <div class="hero_area">
    <div class="bg-box">
      <img src="images/hero-bg.jpg" alt="">
    </div>
  <!-- slider section -->
    <section class="slider_section ">
      <div id="customCarousel1" class="carousel slide" data-ride="carousel">
        <div class="carousel-inner">
          <div class="carousel-item active">
            <div class="container ">
              <div class="row">
                <div class="col-md-7 col-lg-6 ">
                  <div class="detail-box">
                    <h1>
                      Healthy Choices for a Healthy Campus
                    </h1>
                    <p>
                     At the ICBT Cafeteria, we believe that great ideas start with great food. Our mission is to provide a welcoming space where students and staff can recharge, connect, and enjoy fresh, delicious meals that fuel both body and mind. Because powering your day means more than just eating – it’s about creating moments that inspire success
                    </p>
                    <div class="btn-box">
                      <a href="" class="btn1">
                        Order Now
                      </a>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
          
      </div>

    </section>
    <!-- end slider section -->
  </div>

<main class="food-container" id="food-container">
  <?php foreach ($foods as $food): ?>
    <div class="food-card" data-id="<?= $food['id'] ?>">
      <div class="food-image">
        <?php if ($food['image_path'] && file_exists($food['image_path'])): ?>
          <img src="<?= htmlspecialchars($food['image_path']) ?>" alt="<?= htmlspecialchars($food['food_name']) ?>">
        <?php else: ?>
          <div class="no-image"><i class="fas fa-image"></i></div>
        <?php endif; ?>
        <div class="health-badge <?= $food['health_status'] ?>">
          <?= ucfirst(str_replace('_',' ',$food['health_status'])) ?>
        </div>
      </div>
      <div class="food-info">
        <h3 class="food-name"><?= htmlspecialchars($food['food_name']) ?></h3>
        <div class="food-price-cal">
          <div class="food-price"><i class="fas fa-rupee-sign"></i> <?= number_format($food['price'],2) ?></div>
          <div class="food-calories"><i class="fas fa-fire"></i> <?= $food['calories'] ?> cal</div>
        </div>
        <div class="actions">
          <button class="btn btn-buy" onclick="buyNow(<?= $food['id'] ?>)">
            <i class="fas fa-credit-card"></i> Buy Now
          </button>
          <button class="btn btn-cart" onclick="addToCart(<?= $food['id'] ?>)">
            <i class="fas fa-shopping-cart"></i> Add to Cart
          </button>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</main>

<!-- Feedback Footer -->
<div class="feedback-footer">
  <div class="inner">
    <h2>What Our Community Says</h2>
    <div class="feedback-list">
      <?php
      // Fetch all feedback without filtering by user
      $allFeedback = $pdo->query("
        SELECT u.name AS user_name, f.food_name, fb.feedback, fb.rating, fb.created_at
        FROM feedback fb
        JOIN users u ON fb.user_id = u.user_id
        JOIN foods f ON fb.food_id = f.id
        ORDER BY fb.created_at DESC
      ")->fetchAll();

      if (empty($allFeedback)): ?>
        <p class="no-feedback">No feedback yet. Be the first to share!</p>
      <?php else: foreach ($allFeedback as $fb): ?>
        <div class="feedback-item">
          <div class="stars"><?= str_repeat('★',$fb['rating']) . str_repeat('☆',5-$fb['rating']) ?></div>
          <div class="meta">
            <span class="user"><?= htmlspecialchars($fb['user_name']) ?></span>
            <span class="on">on</span>
            <em class="food"><?= htmlspecialchars($fb['food_name']) ?></em>
            <time class="date"><?= htmlspecialchars($fb['created_at']) ?></time>
          </div>
          <p class="comment"><?= htmlspecialchars($fb['feedback']) ?></p>
        </div>
      <?php endforeach; endif; ?>
    </div>
    <button class="rate-btn" onclick="location.href='feedback.php'">
      <i class="fas fa-star"></i> Rate Our Foods
    </button>
  </div>
</div>

<script src="https://code.jquery.com/jquery-3.5.1.slim.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.5.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function addToCart(foodId) {
    const fd = new FormData();
    fd.append('action','add_to_cart');
    fd.append('food_id',foodId);
    fetch('home.php',{method:'POST',body:fd})
      .then(r=>r.json()).then(data=>{
        if(data.success){
          document.getElementById('cart-count').textContent=data.cartCount;
          alert('Added to cart!');
        } else alert('Error: '+data.message);
      }).catch(()=>alert('Network error.'));
}
function buyNow(foodId){
  window.location.href=`buy.php?food_id=${foodId}&quantity=1`;
}
</script>
</body>
</html>
