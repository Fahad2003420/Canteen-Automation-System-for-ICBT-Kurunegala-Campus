<?php
session_start();
require_once 'config.php';

// Check if user is logged in and is cafeteria type
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'cafeteria') {
    header("Location: Login.php");
    exit();
}

$success = "";
$errors = [];

// Create foods table if it doesn't exist
try {
    $createFoodsSQL = "
        CREATE TABLE IF NOT EXISTS foods (
            id INT AUTO_INCREMENT PRIMARY KEY,
            food_name VARCHAR(255) NOT NULL UNIQUE,
            price DECIMAL(10,2) NOT NULL,
            image_path VARCHAR(500),
            meal_type ENUM('breakfast','lunch','dinner') NOT NULL,
            recipe TEXT,
            calories INT NOT NULL DEFAULT 0,
            health_status ENUM('healthy','not_healthy') NOT NULL DEFAULT 'healthy',
            status ENUM('show','hide') NOT NULL DEFAULT 'show',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )
    ";
    $pdo->exec($createFoodsSQL);
} catch (PDOException $e) {
    error_log("Failed to create foods table: " . $e->getMessage());
}

// Handle food addition
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_food'])) {
    $food_name = trim($_POST['food_name'] ?? '');
    $price     = trim($_POST['price'] ?? '');
    $meal_type = $_POST['meal_type'] ?? '';
    $image_path = '';

    // Validation
    if ($food_name === '') {
        $errors['food_name'] = "Food name is required";
    }
    if ($price === '' || !is_numeric($price) || $price <= 0) {
        $errors['price'] = "Valid price is required";
    }
    if ($meal_type === '' || !in_array($meal_type, ['breakfast', 'lunch', 'dinner'], true)) {
        $errors['meal_type'] = "Please select a valid meal type";
    }

    // Handle file upload
    if (!empty($_FILES['food_image']['name']) && $_FILES['food_image']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = __DIR__ . '/uploads/food_images/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        $file_extension = strtolower(pathinfo($_FILES['food_image']['name'], PATHINFO_EXTENSION));
        $allowed_extensions = ['jpg','jpeg','png','gif'];
        if (in_array($file_extension, $allowed_extensions, true)) {
            $new_filename = uniqid() . '.' . $file_extension;
            $upload_path = $upload_dir . $new_filename;
            if (move_uploaded_file($_FILES['food_image']['tmp_name'], $upload_path)) {
                $image_path = 'uploads/food_images/' . $new_filename;
            }
        }
    }

    // Insert or update if no errors
    if (empty($errors)) {
        try {
            $foodSQL = "
                INSERT INTO foods (food_name, price, image_path, meal_type, status)
                VALUES (?, ?, ?, ?, 'show')
                ON DUPLICATE KEY UPDATE
                    price = VALUES(price),
                    image_path = VALUES(image_path),
                    meal_type = VALUES(meal_type),
                    status = 'show'
            ";
            $stmt = $pdo->prepare($foodSQL);
            $stmt->execute([$food_name, $price, $image_path, $meal_type]);
            $success = "Food item saved successfully!";
        } catch (PDOException $e) {
            $errors['database'] = "Database error: " . $e->getMessage();
        }
    }
}

// Handle AJAX actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    $action = $_POST['action'];

    if ($action === 'update_recipe') {
        $food_id      = intval($_POST['food_id']);
        $recipe       = trim($_POST['recipe'] ?? '');
        $calories     = intval($_POST['calories']);
        $health_status = in_array($_POST['health_status'], ['healthy','not_healthy'], true)
                         ? $_POST['health_status']
                         : 'healthy';
        try {
            $sql = "UPDATE foods SET recipe = ?, calories = ?, health_status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?";
            $pdo->prepare($sql)->execute([$recipe, $calories, $health_status, $food_id]);
            echo json_encode(['success' => true]);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'update_food') {
        $food_id   = intval($_POST['food_id']);
        $food_name = trim($_POST['food_name'] ?? '');
        $price     = trim($_POST['price'] ?? '');
        $meal_type = $_POST['meal_type'] ?? '';
        try {
            $sql = "UPDATE foods SET food_name = ?, price = ?, meal_type = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?";
            $pdo->prepare($sql)->execute([$food_name, $price, $meal_type, $food_id]);
            echo json_encode(['success' => true]);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'toggle_status') {
        $food_id = intval($_POST['food_id']);
        $new_status = $_POST['new_status'] === 'hide' ? 'hide' : 'show';
        try {
            $sql = "UPDATE foods SET status = ?, updated_at = NOW() WHERE id = ?";
            $pdo->prepare($sql)->execute([$new_status, $food_id]);
            echo json_encode(['success' => true, 'status' => $new_status]);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'delete_food') {
        $food_id = intval($_POST['food_id']);
        try {
            // Delete image file
            $stmt = $pdo->prepare("SELECT image_path FROM foods WHERE id = ?");
            $stmt->execute([$food_id]);
            $row = $stmt->fetch();
            if ($row && !empty($row['image_path']) && file_exists(__DIR__ . '/' . $row['image_path'])) {
                unlink(__DIR__ . '/' . $row['image_path']);
            }
            // Delete record
            $pdo->prepare("DELETE FROM foods WHERE id = ?")->execute([$food_id]);
            echo json_encode(['success' => true]);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
}

// Handle GET for fetching a single food
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_food') {
    header('Content-Type: application/json');
    $food_id = intval($_GET['food_id']);
    try {
        $stmt = $pdo->prepare("SELECT * FROM foods WHERE id = ?");
        $stmt->execute([$food_id]);
        $food = $stmt->fetch();
        echo json_encode($food ? ['success' => true, 'data' => $food] : ['success' => false]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// Fetch all visible foods
try {
    $stmt = $pdo->prepare("SELECT * FROM foods WHERE status = 'show' ORDER BY created_at DESC");
    $stmt->execute();
    $foods = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching foods: " . $e->getMessage());
    $foods = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cafeteria Management - ICBT Cafeteria</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../CaloriePredictionApp/css/cafeteria.css">
    <style>
                * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #ffffffff 100%);
            min-height: 100vh;
            color: #333;
        }

       /* Navigation Bar */
.navbar {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(10px);
    box-shadow: 0 2px 20px rgba(0, 0, 0, 0.1);
    /* position: sticky; */
    top: 0;
    z-index: 1000;
}
.nav-container {
    max-width: 1200px;
    margin: 0 auto;
    display: flex;
    align-items: center;
    padding: 1rem 2rem;
}

/* Logo on the far left */
.nav-logo {
    order: 1;
    margin-left: -800px;
    /* no margin needed */
}
.nav-logo h2 {
    color: #667eea;
    font-size: 1.5rem;
    font-weight: 700;
}

/* Push all menu items to the far right */
.nav-menu {
    order: 2;
    margin-right: -800px;
    display: flex;
    
    gap: 1rem;
}

/* Individual nav links */
.nav-link {
    color: #666;
    text-decoration: none;
    padding: 0.5rem 1rem;
    border-radius: 8px;
    transition: background-color 0.3s ease, color 0.3s ease;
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

/* Add Food Button */
.add-food-btn {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: #fff;
    border: none;
    padding: 0.75rem 1.5rem;
    border-radius: 50px;
    cursor: pointer;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    transition: transform 0.3s ease, box-shadow 0.3s ease;
    box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
}
.add-food-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(102, 126, 234, 0.4);
}

/* Mobile Responsive */
@media (max-width: 768px) {
    .nav-container {
        flex-direction: column;
        align-items: flex-start;
        gap: 1rem;
    }
    .nav-menu {
        width: 100%;
        justify-content: space-between;
        margin-left: 0;
    }
}


        /* Alerts */
        .alert {
            padding: 1rem 1.5rem;
            border-radius: 12px;
            margin-bottom: 2rem;
            display: flex;
            align-items: flex-start;
            gap: 0.75rem;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }

        .alert-success {
            background: linear-gradient(135deg, #d4edda, #c3e6cb);
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .alert-error {
            background: linear-gradient(135deg, #f8d7da, #f5c6cb);
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        /* Cards Container */
        .cards-container {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            padding: 2rem;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
            backdrop-filter: blur(10px);
        }

        .section-header {
            text-align: center;
            margin-bottom: 3rem;
        }

        .section-header h2 {
            color: #333;
            font-size: 2.5rem;
            margin-bottom: 0.5rem;
        }

        .cards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 2rem;
        }

        /* No Foods State */
        .no-foods {
            grid-column: 1 / -1;
            text-align: center;
            padding: 4rem 2rem;
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            border-radius: 20px;
            border: 2px dashed #dee2e6;
        }

        .no-foods i {
            font-size: 4rem;
            color: #6c757d;
            margin-bottom: 1rem;
        }

        .no-foods h3 {
            color: #495057;
            margin-bottom: 0.5rem;
        }

        .no-foods p {
            color: #6c757d;
            margin-bottom: 2rem;
        }

        .add-first-food-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 1rem 2rem;
            border-radius: 50px;
            cursor: pointer;
            font-weight: 600;
            font-size: 1.1rem;
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
        }

        .add-first-food-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(102, 126, 234, 0.4);
        }

        /* Food Cards */
        .food-card {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            position: relative;
        }

        .food-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.15);
        }

        .card-image {
            position: relative;
            height: 200px;
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .card-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .no-image {
            text-align: center;
            color: #6c757d;
        }

        .no-image i {
            font-size: 3rem;
            margin-bottom: 0.5rem;
        }

        .meal-type-badge {
            position: absolute;
            top: 15px;
            right: 15px;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            color: white;
            font-weight: 600;
            font-size: 0.85rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
        }

        .meal-type-badge.breakfast {
            background: linear-gradient(135deg, #ffd89b 0%, #19547b 100%);
        }

        .meal-type-badge.lunch {
            background: linear-gradient(135deg, #a8edea 0%, #fed6e3 100%);
            color: #333;
        }

        .meal-type-badge.dinner {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }

        .card-content {
            padding: 1.5rem;
        }

        .food-name {
            font-size: 1.4rem;
            font-weight: 700;
            margin-bottom: 1rem;
            color: #333;
        }

        .food-details {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }

        .price {
            font-size: 1.5rem;
            font-weight: 700;
            color: #28a745;
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }

        .calories {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: #ff6b35;
            font-weight: 600;
        }

        .recipe-preview {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: #6c757d;
            font-size: 0.9rem;
            margin-bottom: 1rem;
        }

        .card-actions {
            display: flex;
            gap: 0.75rem;
        }

        .btn-recipe,
        .btn-edit,
        .btn-delete {
            flex: 1;
            padding: 0.75rem;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            transition: all 0.3s ease;
        }

        .btn-recipe {
            background: linear-gradient(135deg, #28a745, #20c997);
            color: white;
        }

        .btn-recipe:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(40, 167, 69, 0.3);
        }

        .btn-edit {
            background: linear-gradient(135deg, #17a2b8, #138496);
            color: white;
        }

        .btn-edit:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(23, 162, 184, 0.3);
        }

        .btn-delete {
            background: linear-gradient(135deg, #dc3545, #c82333);
            color: white;
        }

        .btn-delete:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(220, 53, 69, 0.3);
        }

.btn-toggle {
    flex: 1;
    padding: 0.75rem;
    border: none;
    border-radius: 10px;
    cursor: pointer;
    font-weight: 600;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    transition: all 0.3s ease;
    background: linear-gradient(135deg, #ffc107, #e0a800);
    color: white;
}

.btn-toggle:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 15px rgba(255, 193, 7, 0.3);
}




        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 2000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(5px);
        }

        .modal-content {
            background-color: white;
            margin: 2% auto;
            padding: 0;
            border-radius: 20px;
            width: 90%;
            max-width: 800px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            animation: modalSlideIn 0.3s ease-out;
            overflow: hidden;
            max-height: 95vh;
        }

        @keyframes modalSlideIn {
            from {
                opacity: 0;
                transform: translateY(-50px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .modal-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 1.5rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-header h2 {
            font-size: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .close {
            font-size: 2rem;
            font-weight: bold;
            cursor: pointer;
            opacity: 0.8;
            transition: opacity 0.3s ease;
        }

        .close:hover {
            opacity: 1;
        }

        /* Form Styles */
        form {
            padding: 2rem;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .form-group.full-width {
            grid-column: 1 / -1;
        }

        .form-group label {
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: #333;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            padding: 0.75rem 1rem;
            border: 2px solid #e1e5e9;
            border-radius: 10px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background-color: #f8f9fa;
            font-family: inherit;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #667eea;
            background-color: white;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .form-group textarea {
            resize: vertical;
            min-height: 100px;
        }

        /* Calorie Calculator Styles */
        .calorie-calculator {
            padding: 2rem;
            max-height: 80vh;
            overflow-y: auto;
        }

        #food-search {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 2px solid #e1e5e9;
            border-radius: 10px;
            font-size: 1rem;
            margin-bottom: 1rem;
        }

        #suggestions {
            list-style: none;
            border: 1px solid #ddd;
            border-radius: 10px;
            max-height: 200px;
            overflow-y: auto;
            background: white;
            margin-bottom: 1rem;
            display: none;
        }

        #suggestions li {
            padding: 10px;
            cursor: pointer;
            border-bottom: 1px solid #eee;
        }

        #suggestions li:hover {
            background-color: #f8f9fa;
        }

        #ingredient-list {
            list-style: none;
            margin: 1rem 0;
            padding: 0;
        }

        #ingredient-list li {
            background: #f8f9fa;
            padding: 0.75rem;
            margin: 0.5rem 0;
            border-radius: 8px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .btn {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
            margin: 0.5rem;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .btn-success {
            background: linear-gradient(135deg, #28a745, #20c997);
            color: white;
        }

        .btn-danger {
            background: linear-gradient(135deg, #dc3545, #c82333);
            color: white;
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
        }

        #result {
            margin-top: 1rem;
            padding: 1rem;
            border-radius: 10px;
            background: #f8f9fa;
            border: 1px solid #dee2e6;
        }

        .modal-footer {
            display: flex;
            justify-content: flex-end;
            gap: 1rem;
            padding: 1.5rem 2rem;
            border-top: 1px solid #e1e5e9;
        }

        /* Delete Confirmation Modal */
        .delete-modal .modal-content {
            max-width: 400px;
            text-align: center;
        }

        .delete-modal .modal-body {
            padding: 2rem;
        }

        .delete-modal .modal-body i {
            font-size: 4rem;
            color: #dc3545;
            margin-bottom: 1rem;
        }

        .delete-modal .modal-body h3 {
            margin-bottom: 1rem;
            color: #333;
        }

        .delete-modal .modal-body p {
            color: #666;
            margin-bottom: 2rem;
        }

        @media (max-width: 768px) {
            .nav-container {
                flex-direction: column;
                gap: 1rem;
                padding: 1rem;
            }

            .nav-menu {
                width: 100%;
                justify-content: space-between;
            }

            .main-content {
                padding: 1rem;
            }

            .cards-grid {
                grid-template-columns: 1fr;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .modal-content {
                width: 95%;
                margin: 2% auto;
            }

            .card-actions {
                flex-direction: column;
            }
        }

        .btn {
  display: inline-flex;
  align-items: center;
  gap: 0.5em;
  padding: 0.6em 1.2em;
  background: linear-gradient(135deg, #667eea, #7642a2);
  color: white;
  font-weight: 600;
  border-radius: 25px;
  text-decoration: none;
  cursor: pointer;
  border: none;
  transition: background-color 0.3s ease;
}

.btn:hover {
  background: linear-gradient(135deg, #5563cb, #5f3990);
}

    </style>
</head>
<body>
 <!-- Navigation Bar -->
    <nav class="navbar">
        <div class="nav-container">
            <div class="nav-logo">
                <h2><i class="fas fa-utensils"></i> Cafeteria Management - ICBT Cafeteria</h2>
            </div>
            <div class="nav-menu">
                <a href="#" class="nav-link">
                    <i class="fas fa-user"></i>
                    <?php echo htmlspecialchars($_SESSION['name']); ?>
                </a>
                <button class="add-food-btn" onclick="openFoodModal()">
                    <i class="fas fa-plus"></i> Add New Food
                </button>

                        

                <a href="analytics.php" class="btn cafeteria-btn">
  <i class="fas fa-chart-line"></i> Analytics
</a>
                <a href="Cafeteria_profile.php" class="btn cafeteria-btn">
  <i class="fas fa-utensils"></i> Cafeteria
</a>




                <a href="logout.php" class="nav-link logout">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>


            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Success/Error Messages -->
        <?php if ($success): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <?php foreach($errors as $error): ?>
                    <p><?php echo htmlspecialchars($error); ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Food Cards Container -->
        <div class="cards-container">
            <div class="section-header">
                <h2><i class="fas fa-hamburger"></i> Food Menu</h2>
                <p>Manage and view all food items (Total: <?php echo count($foods); ?> items)</p>
            </div>

            <div class="cards-grid">
                <?php if (empty($foods)): ?>
                    <div class="no-foods">
                        <i class="fas fa-utensils"></i>
                        <h3>No Food Items Found</h3>
                        <p>Start by adding some delicious food items to your menu!</p>
                        <button class="add-first-food-btn" onclick="openFoodModal()">
                            <i class="fas fa-plus"></i> Add Your First Food Item
                        </button>
                    </div>
                <?php else: ?>
                    <?php foreach($foods as $food): ?>
                        <div class="food-card">
                            <div class="card-image">
                                <?php if ($food['image_path'] && file_exists($food['image_path'])): ?>
                                    <img src="<?php echo htmlspecialchars($food['image_path']); ?>" 
                                         alt="<?php echo htmlspecialchars($food['food_name']); ?>">
                                <?php else: ?>
                                    <div class="no-image">
                                        <i class="fas fa-image"></i>
                                        <p>No Image</p>
                                    </div>
                                <?php endif; ?>
                                <div class="meal-type-badge <?php echo $food['meal_type']; ?>">
                                    <i class="fas fa-clock"></i>
                                    <?php echo ucfirst($food['meal_type']); ?>
                                </div>
                            </div>
                            <div class="card-content">
                                <h3 class="food-name"><?php echo htmlspecialchars($food['food_name']); ?></h3>
                                <div class="food-details">
                                    <div class="price">
                                        <i class="fas fa-rupee-sign"></i>
                                        <?php echo number_format($food['price'], 2); ?>
                                    </div>
                                    <div class="calories">
                                        <i class="fas fa-fire"></i>
                                        <?php echo $food['calories'] ?? 0; ?> cal
                                    </div>
                                </div>
                                <?php if (!empty($food['recipe'])): ?>
                                    <div class="recipe-preview">
                                        <i class="fas fa-book-open"></i>
                                        <span>Recipe: <?php echo substr(htmlspecialchars($food['recipe']), 0, 50) . '...'; ?></span>
                                    </div>
                                <?php endif; ?>
                        <div class="card-actions">
                                                               <button class="btn-recipe" onclick="openCalorieCalculator(<?php echo $food['id']; ?>, '<?php echo addslashes($food['food_name']); ?>')">
                                        <i class="fas fa-calculator"></i> <?php echo !empty($food['recipe']) ? 'Edit Recipe' : 'Add Recipe'; ?>

                                    <!-- <button class="btn-edit" onclick="editFood(<?php echo $food['id']; ?>)">
                                        <i class="fas fa-edit"></i> Edit
                                    </button> -->

                            <!-- <button onclick="editFood(<?php echo $food['id']; ?>)"><i class="fas fa-edit"></i></button> -->

<button class="btn-toggle" onclick="toggleStatus(<?php echo $food['id']; ?>,'<?php echo $food['status']; ?>', this)">
    <?php echo $food['status'] === 'show' ? 'Hide' : 'Show'; ?>
</button>


                            <!-- <button onclick="toggleStatus(<?php echo $food['id']; ?>,'<?php echo $food['status']; ?>', this)">
                                <?php echo $food['status'] === 'show' ? 'Hide' : 'Show'; ?>
                            </button> -->

                            <button class="btn-delete" onclick="confirmDelete(<?php echo $food['id']; ?>,'<?php echo addslashes($food['food_name']); ?>')"><i class="fas fa-trash"></i> Delete</button>





                        </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Modals -->
    <?php include 'modals.php'; ?>

    <script src="../CaloriePredictionApp/js/cafeteria.js"></script>
</body>
</html>
