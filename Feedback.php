<?php
session_start();
require_once 'config.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
$user_id = $_SESSION['user_id'];
// Assume user_name & cartCount are fetched similarly
$user_name = $_SESSION['user_name'] ?? 'User';
$cartCount = 0; // Example
// Handle AJAX feedback submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_feedback') {
    header('Content-Type: application/json');
    $food_id  = intval($_POST['food_id'] ?? 0);
    $feedback = trim($_POST['feedback'] ?? '');
    $rating   = intval($_POST['rating'] ?? 0);
    if ($food_id < 1 || $rating < 1 || $rating > 5 || $feedback === '') {
        echo json_encode(['success'=>false,'message'=>'Invalid input.']);
        exit;
    }
    try {
        $stmt = $pdo->prepare("
            INSERT INTO feedback (user_id, food_id, feedback, rating)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$user_id, $food_id, $feedback, $rating]);
        echo json_encode(['success'=>true]);
    } catch (PDOException $e) {
        echo json_encode(['success'=>false,'message'=>'DB error.']);
    }
    exit;
}
// Fetch visible foods
$foods = $pdo->query("
    SELECT * FROM foods 
    WHERE status='show' 
    ORDER BY meal_type, food_name
")->fetchAll();
// Fetch feedback grouped
$ids = array_column($foods,'id');
if ($ids) {
    $in = implode(',', array_map('intval',$ids));
    $fbStmt = $pdo->query("
      SELECT fb.food_id, fb.feedback_id, fb.user_id, fb.feedback, fb.rating, fb.created_at, u.name
      FROM feedback fb
      JOIN users u ON fb.user_id=u.user_id
      WHERE fb.food_id IN($in)
      ORDER BY fb.created_at DESC
    ")->fetchAll();
    foreach ($fbStmt as $r) {
        $feedbacks[$r['food_id']][] = $r;
    }
} else {
    $feedbacks = [];
}


?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>ICBT Cafeteria Feedback</title>
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet" />
  <style>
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
    * {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
    }
    body {
      font-family: var(--font);
      background: linear-gradient(135deg, #667eea 0%, #ffffffff 100%);
      color: var(--secondary);
      min-height: 100vh;
      display: flex;
      flex-direction: column;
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

.food-container {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 2rem;
  padding: 0 2rem 2rem;
  margin-top: 2rem;
  max-width: calc(4 * 280px + 3 * 2rem); /* 4 cards width + gaps */
  margin-left: auto;
  margin-right: auto;
  flex: none;  /* Disable flex-grow to fix container size */
}

    .food-card {
      background: var(--card-bg);
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      overflow: hidden;
      display: flex;
      flex-direction: column;
      transition: transform 0.3s ease;
      cursor: default;
      position: relative;
    }
    .food-card:hover {
      transform: translateY(-7px);
      box-shadow: 0 14px 25px rgba(0,0,0,0.2);
    }
    .food-image {
      height: 200px;
      position: relative;
      overflow: hidden;
      border-bottom: 1px solid #e9ecef;
    }
    .food-image img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      transition: transform 0.3s ease;
    }
    .food-card:hover .food-image img {
      transform: scale(1.05);
    }
    .health-badge {
      position: absolute;
      top: 1rem;
      left: 1rem;
      padding: 0.25rem 0.75rem;
      border-radius: var(--radius);
      background: var(--success);
      color: #fff;
      font-weight: 600;
      font-size: 0.85rem;
      text-transform: uppercase;
      box-shadow: 0 2px 8px rgba(0,0,0,0.15);
      user-select: none;
    }
    .health-badge.not_healthy {
      background: var(--danger);
    }
    .food-info {
      padding: 1.5rem;
      flex: 1;
      display: flex;
      flex-direction: column;
    }
    .food-name {
      font-size: 1.3rem;
      font-weight: 700;
      margin-bottom: 0.3rem;
      color: var(--text-primary);
      user-select: text;
    }
    .food-price-cal {
      display: flex;
      justify-content: space-between;
      margin-bottom: 1rem;
      color: var(--text-secondary);
      font-weight: 600;
      font-size: 0.95rem;
      user-select: none;
    }
    .food-price, .food-calories, .food-mealtype {
      display: flex;
      align-items: center;
      gap: 0.3rem;
    }
    .btn-feedback {
      background: var(--primary);
      color: var(--white);
      border: none;
      padding: 0.6rem 1rem;
      border-radius: var(--radius);
      font-weight: 600;
      cursor: pointer;
      margin-top: auto;
      align-self: flex-start;
      transition: background 0.3s ease;
      box-shadow: 0 4px 10px rgba(0,123,255,0.3);
    }
    .btn-feedback:hover {
      background: var(--accent);
      box-shadow: 0 6px 15px rgba(0,86,179,0.6);
    }
    .fb-list {
      margin-top: 1rem;
      border-top: 1px solid #dee2e6;
      padding-top: 1rem;
      max-height: 200px;
      overflow-y: auto;
      scroll-behavior: smooth;
      display: none;
      font-size: 0.9rem;
    }
    .fb-item {
      margin-bottom: 1rem;
      padding-bottom: 0.5rem;
      border-bottom: 1px solid #e9ecef;
    }
    .fb-item:last-child {
      border-bottom: none;
    }
    .fb-item .stars {
      color: gold;
      font-size: 1rem;
      user-select: none;
    }
    .fb-item small {
      color: var(--secondary);
      font-size: 0.8rem;
      display: block;
      margin-bottom: 0.25rem;
      font-style: italic;
    }
    .fb-item p {
      font-size: 0.95rem;
      line-height: 1.3;
      user-select: text;
    }
    .footer {
      background: var(--primary);
      color: var(--white);
      padding: 1rem 2rem;
      text-align: center;
      font-weight: 600;
      font-size: 0.95rem;
      margin-top: auto;
      position: relative;
      bottom: 0;
      width: 100%;
    }
    .modal-bg {
      display: none;
      position: fixed;
      inset: 0;
      background: rgba(0,0,0,0.5);
      align-items: center;
      justify-content: center;
      z-index: 1200;
    }
    .modal {
      background: var(--white);
      padding: 2rem 1.5rem;
      border-radius: var(--radius);
      max-width: 400px;
      width: 90%;
      box-shadow: var(--shadow);
      position: relative;
    }
    .modal .close {
      position: absolute;
      top: 0.6rem;
      right: 1rem;
      font-size: 1.5rem;
      color: #adb5bd;
      cursor: pointer;
      transition: color 0.3s;
    }
    .modal .close:hover {
      color: var(--danger);
    }
    .stars-input {
      display: flex;
      gap: 0.5rem;
      margin: 1rem 0;
      font-size: 1.5rem;
      cursor: pointer;
      user-select: none;
      justify-content: center;
    }
    .stars-input .fa-star {
      color: #ced4da;
      transition: color 0.3s;
    }
    .stars-input .fa-star.lit {
      color: gold;
    }
    textarea {
      width: 100%;
      height: 90px;
      padding: 0.75rem;
      border: 1px solid #ced4da;
      border-radius: var(--radius);
      resize: none;
      font-size: 1rem;
    }
    .show-hide-button {
      display: flex;
      justify-content: center;
      margin: 1rem 0 0 0;
      cursor: pointer;
      font-size: 1.4rem;
      color: var(--primary);
      user-select: none;
    }
  </style>
</head>
<body>
  <nav class="navbar">
    <div class="nav-logo"><i class="fas fa-utensils"></i> ICBT Cafeteria</div>
    <div class="nav-right">
      
      <a href="Home.php">Home</a>
      <div class="cart-icon" onclick="location.href='cart.php'">
        <i class="fas fa-shopping-cart"></i>
        <span class="cart-badge" id="cart-count"><?= intval($cartCount) ?></span>
      </div>
      <a href="profile.php"><i class="fas fa-user"></i> Profile</a>
      <a href="feedback.php">Feedback</a>
      <a href="logout.php" style="color:var(--danger);font-weight:600;">
        <i class="fas fa-sign-out-alt"></i> Logout
      </a>
    </div>
  </nav>
  <main class="food-container">
    <?php foreach ($foods as $f): ?>
      <div class="food-card" data-id="<?= $f['id'] ?>">
        <div class="food-image">
          <?php if ($f['image_path'] && file_exists($f['image_path'])): ?>
            <img src="<?= htmlspecialchars($f['image_path']) ?>" alt="<?= htmlspecialchars($f['food_name']) ?>" />
          <?php else: ?>
            <img src="default-food.jpg" alt="<?= htmlspecialchars($f['food_name']) ?>" />
          <?php endif; ?>
          <div class="health-badge <?= strtolower($f['health_status']) === 'healthy' ? '' : 'not_healthy' ?>">
            <?= htmlspecialchars($f['health_status']) ?>
          </div>
        </div>
        <div class="food-info">
          <div class="food-name"><?= htmlspecialchars($f['food_name']) ?></div>
          <div class="food-price-cal">
            <div class="food-price"><i class="fas fa-money-bill-wave"></i> Rs <?= number_format($f['price'], 2) ?></div>
            <div class="food-calories"><i class="fas fa-fire"></i> <?= intval($f['calories']) ?> cal</div>
            <div class="food-mealtype"><i class="fas fa-utensils"></i> <?= htmlspecialchars($f['meal_type']) ?></div>
          </div>
          <button class="btn-feedback" onclick="openModal(<?= $f['id'] ?>)">Add Feedback</button>
          <div class="show-hide-button" onclick="toggleFeedback(<?= $f['id'] ?>)" title="Show/Hide Feedback">👁</div>
          <div class="fb-list" id="fb-<?= $f['id'] ?>">
            <?php if (!empty($feedbacks[$f['id']])): foreach ($feedbacks[$f['id']] as $fb): ?>
              <div class="fb-item">
                <div class="stars"><?= str_repeat('★', $fb['rating']) . str_repeat('☆', 5 - $fb['rating']) ?></div>
                <small><?= htmlspecialchars($fb['name']) ?> @ <?= $fb['created_at'] ?></small>
                <p><?= htmlspecialchars($fb['feedback']) ?></p>
              </div>
            <?php endforeach; endif; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </main>
  <footer class="footer">
    ICBT Cafeteria Kurunagala &copy; <?= date('Y') ?>
  </footer>
  <div class="modal-bg" id="modalBg">
    <div class="modal">
      <div class="close" onclick="closeModal()">&times;</div>
      <h2>Submit Feedback</h2>
      <div class="stars-input" id="starsInput">
        <?php for ($i = 1; $i <= 5; $i++): ?>
          <i class="fa-star fa" data-value="<?= $i ?>"></i>
        <?php endfor; ?>
      </div>
      <textarea id="fbText" placeholder="Write your feedback..."></textarea>
      <button class="btn-feedback" style="width: 100%; margin-top: 1rem;" onclick="submitFeedback()">Submit</button>
    </div>
  </div>
  <script>
    let currentFood = 0, currentRating = 0;
    // Star rating click behavior
    document.querySelectorAll('#starsInput .fa-star').forEach(star => {
      star.addEventListener('click', () => {
        currentRating = star.dataset.value;
        document.querySelectorAll('#starsInput .fa-star').forEach(s => {
          s.classList.toggle('lit', s.dataset.value <= currentRating);
        });
      });
    });
    function openModal(id) {
      currentFood = id; currentRating = 0;
      document.querySelectorAll('#starsInput .fa-star').forEach(s => s.classList.remove('lit'));
      document.getElementById('fbText').value = '';
      document.getElementById('modalBg').style.display = 'flex';
    }
    function closeModal() {
      document.getElementById('modalBg').style.display = 'none';
    }
    function submitFeedback() {
      const fb = document.getElementById('fbText').value.trim();
      if (!currentRating || !fb) {
        return alert('Rating and feedback required');
      }
      fetch('', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: `action=submit_feedback&food_id=${currentFood}&feedback=${encodeURIComponent(fb)}&rating=${currentRating}`
      })
      .then(r => r.json())
      .then(data => {
        if (data.success) {
          closeModal();
          let el = document.getElementById('fb-' + currentFood);
          let div = document.createElement('div');
          div.className = 'fb-item';
          div.innerHTML = `<div class="stars">${'★'.repeat(currentRating) + '☆'.repeat(5 - currentRating)}</div><small>You @ now</small><p>${fb}</p>`;
          el.prepend(div);
          el.style.display = 'block'; // Show on new feedback
        } else {
          alert(data.message || 'Error submitting feedback');
        }
      });
    }
    // Toggle feedback popup display
    function toggleFeedback(id) {
      const fbList = document.getElementById('fb-' + id);
      if (fbList.style.display === 'none' || fbList.style.display === '') {
        fbList.style.display = 'block';
      } else {
        fbList.style.display = 'none';
      }
    }
  </script>
</body>
</html>
