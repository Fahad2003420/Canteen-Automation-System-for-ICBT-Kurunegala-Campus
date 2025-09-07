<?php
// analytics.php
session_start();
require_once 'config.php';

// Check if user is cafeteria staff
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'cafeteria') {
    header("Location: Login.php");
    exit();
}

if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='reply_feedback') {
    header('Content-Type:application/json');
    $fid   = intval($_POST['feedback_id']);
    $reply = trim($_POST['reply'] ?? '');
    try {
        $pdo->prepare("UPDATE feedback SET reply = ?, updated_at = NOW() WHERE feedback_id = ?")
            ->execute([$reply, $fid]);
        echo json_encode(['success'=>true]);
    } catch(PDOException $e) {
        echo json_encode(['success'=>false]);
    }
    exit;
}

// Fetch analytics data
try {
    // Total foods count
    $stmt = $pdo->prepare("SELECT COUNT(*) as total_foods FROM foods");
    $stmt->execute();
    $total_foods = $stmt->fetch()['total_foods'];
    
    // Foods by meal type
    $stmt = $pdo->prepare("SELECT meal_type, COUNT(*) as count FROM foods GROUP BY meal_type");
    $stmt->execute();
    $meal_stats = $stmt->fetchAll();
    
    // Healthy vs Not Healthy
    $stmt = $pdo->prepare("SELECT health_status, COUNT(*) as count FROM foods GROUP BY health_status");
    $stmt->execute();
    $health_stats = $stmt->fetchAll();
    
    // Average calories by meal type
    $stmt = $pdo->prepare("SELECT meal_type, AVG(calories) as avg_calories FROM foods GROUP BY meal_type");
    $stmt->execute();
    $calorie_stats = $stmt->fetchAll();

    // Most sold foods by summing purchase quantities
    $stmt = $pdo->prepare("SELECT f.id, f.food_name, SUM(pi.quantity) as total_sold 
                            FROM purchase_items pi 
                            JOIN foods f ON pi.food_id = f.id 
                            GROUP BY pi.food_id
                            ORDER BY total_sold DESC 
                            LIMIT 10");
    $stmt->execute();
    $most_sold_foods = $stmt->fetchAll();

    // All comments grouped by food_id
    $stmt = $pdo->prepare("SELECT p.food_id, p_comment FROM (SELECT pi.food_id, p.comment as p_comment FROM purchase_items pi JOIN purchases p ON p.purchase_id = pi.purchase_id WHERE p.comment IS NOT NULL AND p.comment != '') p GROUP BY food_id, p_comment");
    $stmt->execute();
    $comments_data = $stmt->fetchAll();

    // Map comments by food_id
    $food_comments = [];
    foreach ($comments_data as $row) {
        $food_comments[$row['food_id']][] = $row['p_comment'];
    }
    
    // Revenue analysis (assuming you have price data)
    $stmt = $pdo->prepare("SELECT SUM(f.price * pi.quantity) as total_revenue 
                            FROM purchase_items pi 
                            JOIN foods f ON pi.food_id = f.id");
    $stmt->execute();
    $total_revenue = $stmt->fetch()['total_revenue'] ?? 0;
    
} catch(PDOException $e) {
    $total_foods = 0;
    $meal_stats = [];
    $health_stats = [];
    $calorie_stats = [];
    $most_sold_foods = [];
    $food_comments = [];
    $total_revenue = 0;
}

function h($s) {
    return htmlspecialchars($s, ENT_QUOTES);
}

try {
    $stmt = $pdo->prepare("
        SELECT fb.feedback_id, u.name AS user_name, f.food_name,
               fb.feedback, fb.reply, fb.rating, fb.created_at
        FROM feedback fb
        JOIN users u ON fb.user_id = u.user_id
        JOIN foods f ON fb.food_id = f.id
        ORDER BY fb.created_at DESC
    ");
    $stmt->execute();
    $feedbacks = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Fetch feedback error: " . $e->getMessage());
    $feedbacks = [];
}




?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cafeteria Analytics Dashboard</title>
    
    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.3.0/dist/chart.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2"></script>
    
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
    --bg-primary: #f8fafc;
    --bg-secondary: #ffffff;
    --bg-card: #f1f5f9;
    --bg-hover: #e2e8f0;
    
    --text-primary: #1e293b;
    --text-secondary: #475569;
    --text-muted: #64748b;
    
    --border-color: #e2e8f0;
    --shadow-light: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
    --shadow-medium: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
    --shadow-heavy: 0 25px 50px -12px rgba(0, 0, 0, 0.15);
    
    --radius-sm: 8px;
    --radius-md: 12px;
    --radius-lg: 16px;
    --radius-xl: 20px;
}

body {
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    background: linear-gradient(135deg, #667eea 0%, #ffffffff 100%);
    color: var(--text-primary);
    line-height: 1.6;
    min-height: 100vh;
}

Navigation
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
    max-width: 1400px;
    margin: 0 auto;
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 1rem 2rem;
}

.nav-logo h2 {
    background: var(--primary-gradient);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    font-weight: 800;
    font-size: 1.5rem;
}

.nav-menu {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.nav-menu a {
    color: var(--text-secondary);
    text-decoration: none;
    padding: 0.75rem 1rem;
    border-radius: var(--radius-md);
    display: flex;
    align-items: center;
    gap: 0.5rem;
    transition: all 0.3s ease;
    font-weight: 500;
}

.nav-menu a:hover {
    background: var(--bg-hover);
    color: var(--text-primary);
    transform: translateY(-2px);
}

.nav-menu .active {
    background: var(--primary-gradient);
    color: white;
    box-shadow: var(--shadow-medium);
}

/* Main Layout */
.dashboard-container {
    max-width: 1400px;
    margin: 0 auto;
    padding: 2rem;
    gap: 2rem;
}

.dashboard-header {
    text-align: center;
    margin-bottom: 3rem;
}

.dashboard-title {
    font-size: 3rem;
    font-weight: 800;
    background: var(--primary-gradient);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    margin-bottom: 0.5rem;
}

.dashboard-subtitle {
    color: var(--text-secondary);
    font-size: 1.125rem;
    font-weight: 400;
}

/* Stats Cards */
.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 1.5rem;
    margin-bottom: 3rem;
}

.stat-card {
    background: var(--bg-secondary);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-xl);
    padding: 2rem;
    position: relative;
    overflow: hidden;
    transition: all 0.3s ease;
    box-shadow: var(--shadow-light);
}

.stat-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: var(--primary-gradient);
}

.stat-card:hover {
    transform: translateY(-8px);
    box-shadow: var(--shadow-heavy);
    border-color: #667eea;
}

.stat-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 1rem;
}

.stat-icon {
    width: 60px;
    height: 60px;
    border-radius: var(--radius-lg);
    background: var(--primary-gradient);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    color: white;
    box-shadow: var(--shadow-medium);
}

.stat-trend {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.875rem;
    color: #10b981;
}

.stat-value {
    font-size: 3rem;
    font-weight: 800;
    color: var(--text-primary);
    margin-bottom: 0.5rem;
}

.stat-label {
    color: var(--text-secondary);
    font-size: 1rem;
    font-weight: 500;
}

/* Charts Section */
.charts-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
    gap: 2rem;
    margin-bottom: 3rem;
}

.chart-card {
    background: var(--bg-secondary);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-xl);
    padding: 2rem;
    transition: all 0.3s ease;
    box-shadow: var(--shadow-light);
}

.chart-card:hover {
    transform: translateY(-4px);
    box-shadow: var(--shadow-heavy);
}

.chart-header {
    margin-bottom: 2rem;
}

.chart-title {
    font-size: 1.5rem;
    font-weight: 700;
    color: var(--text-primary);
    margin-bottom: 0.5rem;
}

.chart-subtitle {
    color: var(--text-secondary);
    font-size: 0.875rem;
}

.chart-container {
    position: relative;
    height: 300px;
    width: 100%;
}

/* Analytics Cards */
.analytics-section {
    margin-bottom: 3rem;
}

.section-title {
    font-size: 2rem;
    font-weight: 700;
    color: var(--text-primary);
    margin-bottom: 2rem;
    text-align: center;
}

.analytics-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
    gap: 2rem;
}

.analytics-card {
    background: var(--bg-secondary);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-xl);
    overflow: hidden;
    transition: all 0.3s ease;
    box-shadow: var(--shadow-light);
}

.analytics-card:hover {
    transform: translateY(-6px);
    box-shadow: var(--shadow-heavy);
}

.analytics-header {
    padding: 1.5rem 2rem;
    background: var(--bg-card);
    border-bottom: 1px solid var(--border-color);
}

.analytics-title {
    font-size: 1.25rem;
    font-weight: 600;
    color: var(--text-primary);
}

.analytics-content {
    padding: 2rem;
}

/* Food Cards */
.food-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
    gap: 1.5rem;
}

.food-card {
    background: var(--bg-secondary);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-xl);
    overflow: hidden;
    transition: all 0.3s ease;
    box-shadow: var(--shadow-light);
}

.food-card:hover {
    transform: translateY(-6px);
    box-shadow: var(--shadow-heavy);
    border-color: #667eea;
}

.food-header {
    padding: 1.5rem;
    background: var(--bg-card);
}

.food-name {
    font-size: 1.25rem;
    font-weight: 600;
    color: var(--text-primary);
    margin-bottom: 0.5rem;
}

.food-sales {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    color: var(--text-secondary);
    font-size: 0.875rem;
}

.sales-badge {
    background: var(--success-gradient);
    color: white;
    padding: 0.25rem 0.75rem;
    border-radius: var(--radius-sm);
    font-size: 0.75rem;
    font-weight: 600;
}

.food-actions {
    padding: 1.5rem;
}

.btn-comment {
    background: var(--primary-gradient);
    color: white;
    border: none;
    padding: 0.75rem 1.5rem;
    border-radius: var(--radius-md);
    font-weight: 500;
    cursor: pointer;
    transition: all 0.3s ease;
    width: 100%;
}

.btn-comment:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-medium);
}

.comments-section {
    margin-top: 1rem;
    padding: 1rem;
    background: var(--bg-card);
    border-radius: var(--radius-md);
    border: 1px solid var(--border-color);
}

.comment-item {
    padding: 0.75rem 0;
    border-bottom: 1px solid var(--border-color);
    color: var(--text-secondary);
    font-style: italic;
    font-size: 0.875rem;
}

.comment-item:last-child {
    border-bottom: none;
}

/* Metrics List */
.metrics-list {
    list-style: none;
}

.metrics-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 1rem 0;
    border-bottom: 1px solid var(--border-color);
}

.metrics-item:last-child {
    border-bottom: none;
}

.metrics-label {
    color: var(--text-secondary);
    font-weight: 500;
}

.metrics-value {
    color: var(--text-primary);
    font-weight: 600;
    font-size: 1.125rem;
}

/* Responsive Design */
@media (max-width: 768px) {
    .dashboard-container {
        padding: 1rem;
    }

    .dashboard-title {
        font-size: 2rem;
    }

    .stats-grid {
        grid-template-columns: 1fr;
    }

    .charts-grid {
        grid-template-columns: 1fr;
    }

    .analytics-grid {
        grid-template-columns: 1fr;
    }

    .nav-container {
        flex-direction: column;
        gap: 1rem;
        padding: 1rem;
    }

    .nav-menu {
        flex-wrap: wrap;
        justify-content: center;
    }
}

/* Loading Animation */
.loading {
    display: inline-block;
    width: 20px;
    height: 20px;
    border: 3px solid rgba(102, 126, 234, 0.3);
    border-radius: 50%;
    border-top-color: #667eea;
    animation: spin 1s ease-in-out infinite;
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

/* Custom Scrollbar */
::-webkit-scrollbar {
    width: 8px;
}

::-webkit-scrollbar-track {
    background: var(--bg-card);
}

::-webkit-scrollbar-thumb {
    background: var(--border-color);
    border-radius: var(--radius-sm);
}

::-webkit-scrollbar-thumb:hover {
    background: var(--bg-hover);
}


/* Navigation Bar */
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

.feedback-manage {
      max-width: 1200px;
      margin: 4rem auto;
      background: #fff;
      border-radius: 12px;
      box-shadow: var(--shadow-medium);
      padding: 2rem;
    }
    .feedback-manage h2 {
      font-size: 2rem;
      color: var(--text-primary);
      margin-bottom: 1.5rem;
      text-align: center;
    }
    .feedback-table {
      width: 100%;
      border-collapse: collapse;
    }
    .feedback-table th,
    .feedback-table td {
      border: 1px solid var(--border-color);
      padding: 0.75rem;
      text-align: left;
    }
    .feedback-table th {
      background: var(--bg-card);
    }
    .btn-reply {
      padding: 0.4rem 0.8rem;
      background: var(--accent-gradient);
      color: #fff;
      border: none;
      border-radius: 8px;
      cursor: pointer;
      transition: background 0.3s;
    }
    .btn-reply:hover {
      background: var(--accent-dark);
    }
    .modal-reply {
      display: none;
      position: fixed;
      inset: 0;
      background: rgba(0,0,0,0.5);
      align-items: center;
      justify-content: center;
      z-index: 2000;
    }
    .modal-reply .modal-content {
      background: #fff;
      border-radius: 12px;
      padding: 2rem;
      width: 90%;
      max-width: 500px;
      box-shadow: var(--shadow-heavy);
    }
    .modal-reply textarea {
      width: 100%;
      height: 100px;
      margin-top: 1rem;
      padding: 0.75rem;
      border: 1px solid var(--border-color);
      border-radius: 8px;
      resize: none;
    }
    .modal-reply .btn-submit-reply {
      margin-top: 1rem;
      background: var(--success-gradient);
      color: #fff;
      border: none;
      padding: 0.75rem 1.5rem;
      border-radius: 8px;
      cursor: pointer;
      transition: background 0.3s;
    }
    .modal-reply .btn-submit-reply:hover {
      background: #009e7f;
    }
    .modal-reply .close {
      float: right;
      font-size: 1.5rem;
      cursor: pointer;
    }



    .feedback-manage { max-width:1200px;margin:4rem auto;background:#fff;padding:2rem;border-radius:12px;box-shadow:0 8px 20px rgba(0,0,0,0.1); }
.feedback-manage h2 { text-align:center;margin-bottom:1.5rem;font-size:1.75rem; }
.no-feedback-state { text-align:center;padding:2rem;color:#666; }
.no-feedback-state i { font-size:3rem;margin-bottom:1rem;opacity:0.5; }
.table-wrapper { overflow-x:auto; }
.feedback-table { width:100%;border-collapse:collapse; }
.feedback-table th, .feedback-table td { border:1px solid #e2e8f0;padding:0.75rem;text-align:left; }
.feedback-table th { background:#f1f5f9; }
.btn-reply { background:#007bff;color:#fff;border:none;padding:0.5rem 1rem;border-radius:8px;cursor:pointer;transition:background 0.3s; }
.btn-reply:hover { background:#0056b3; }
.modal-reply { display:none;position:fixed;inset:0;background:rgba(0,0,0,0.5);align-items:center;justify-content:center;z-index:2000; }
.modal-content { background:#fff;padding:2rem;border-radius:12px;width:90%;max-width:500px;position:relative;box-shadow:0 8px 20px rgba(0,0,0,0.2); }
.modal-content h3 { margin-bottom:1rem; }
.modal-content textarea { width:100%;height:120px;padding:0.75rem;border:1px solid #e2e8f0;border-radius:8px;resize:none;font-size:1rem; }
.btn-submit-reply { margin-top:1rem;background:#28a745;color:#fff;border:none;padding:0.75rem 1.5rem;border-radius:8px;cursor:pointer;transition:background 0.3s; }
.btn-submit-reply:hover { background:#1e7e34; }
.close { position:absolute;top:1rem;right:1rem;font-size:1.5rem;cursor:pointer;color:#666; }
@media(max-width:600px){ .feedback-table th, .feedback-table td{font-size:0.875rem;padding:0.5rem;} .modal-content{padding:1.5rem;} }

    </style>
</head>
<body>
    <!-- Navigation -->
    <!-- <nav class="navbar">
        <div class="nav-container">
            <div class="nav-logo">
                <h2><i class="fas fa-utensils"></i> Cafeteria Analytics</h2>
            </div>
            <ul class="nav-menu">
                <li><a href="Cafeteria.php"><i class="fas fa-home"></i>Home</a></li>
                <a href="analytics.php" class="btn cafeteria-btn">
  <i class="fas fa-chart-line"></i> Analytics
</a>
                <a href="Cafeteria_profile.php" class="btn cafeteria-btn">
  <i class="fas fa-utensils"></i> Cafeteria
</a>




                <a href="logout.php" class="nav-link logout">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </ul>
        </div>
    </nav> -->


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

    <!-- Dashboard Container -->
    <div class="dashboard-container">
        <!-- Header -->
        <div class="dashboard-header">
            <h1 class="dashboard-title">Analytics Dashboard</h1>
            <p class="dashboard-subtitle">Comprehensive insights into your cafeteria operations</p>
        </div>

        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-header">
                    <div class="stat-icon">
                        <i class="fas fa-utensils"></i>
                    </div>
                    <div class="stat-trend">
                        <i class="fas fa-arrow-up"></i>
                        <span>Active</span>
                    </div>
                </div>
                <div class="stat-value"><?= number_format($total_foods) ?></div>
                <div class="stat-label">Total Food Items</div>
            </div>

            <div class="stat-card">
                <div class="stat-header">
                    <div class="stat-icon" style="background: var(--success-gradient);">
                        <i class="fas fa-leaf"></i>
                    </div>
                    <div class="stat-trend">
                        <i class="fas fa-check"></i>
                        <span>Healthy</span>
                    </div>
                </div>
                <div class="stat-value"><?= $health_stats[array_search('healthy', array_column($health_stats, 'health_status'))]['count'] ?? 0 ?></div>
                <div class="stat-label">Healthy Options</div>
            </div>

            <div class="stat-card">
                <div class="stat-header">
                    <div class="stat-icon" style="background: var(--warning-gradient);">
                        <i class="fas fa-rupee-sign"></i>
                    </div>
                    <div class="stat-trend">
                        <i class="fas fa-trending-up"></i>
                        <span>Revenue</span>
                    </div>
                </div>
                <div class="stat-value">Rs<?= number_format($total_revenue, 0) ?></div>
                <div class="stat-label">Total Revenue</div>
            </div>

            <div class="stat-card">
                <div class="stat-header">
                    <div class="stat-icon" style="background: var(--danger-gradient);">
                        <i class="fas fa-fire"></i>
                    </div>
                    <div class="stat-trend">
                        <i class="fas fa-star"></i>
                        <span>Popular</span>
                    </div>
                </div>
                <div class="stat-value"><?= count($most_sold_foods) ?></div>
                <div class="stat-label">Top Selling Items</div>
            </div>
        </div>



        <!-- Analytics Sections -->
        <div class="analytics-section">
            <h2 class="section-title">Detailed Analytics</h2>
            
            <div class="analytics-grid">
                <!-- Calorie Analysis -->
                <div class="analytics-card">
                    <div class="analytics-header">
                        <h3 class="analytics-title">
                            <i class="fas fa-fire" style="color: #f59e0b;"></i>
                            Average Calories by Meal Type
                        </h3>
                    </div>
                    <div class="analytics-content">
                        <ul class="metrics-list">
                            <?php foreach ($calorie_stats as $row): ?>
                                <li class="metrics-item">
                                    <span class="metrics-label"><?= h(ucfirst($row['meal_type'])) ?></span>
                                    <span class="metrics-value"><?= round($row['avg_calories'], 0) ?> cal</span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>

                <!-- Top Performing Foods -->
                <div class="analytics-card">
                    <div class="analytics-header">
                        <h3 class="analytics-title">
                            <i class="fas fa-trophy" style="color: #10b981;"></i>
                            Top Performing Items
                        </h3>
                    </div>
                    <div class="analytics-content">
                        <div class="food-grid">
                            <?php if ($most_sold_foods): ?>
                                <?php foreach (array_slice($most_sold_foods, 0, 6) as $food): ?>
                                    <div class="food-card">
                                        <div class="food-header">
                                            <h4 class="food-name"><?= h($food['food_name']) ?></h4>
                                            <div class="food-sales">
                                                <i class="fas fa-shopping-cart"></i>
                                                <span><?= intval($food['total_sold']) ?> sold</span>
                                                <span class="sales-badge">Top Seller</span>
                                            </div>
                                        </div>
                                        <div class="food-actions">
                                            <button class="btn-comment" onclick="toggleComments(<?= $food['id'] ?>)">
                                                <i class="fas fa-comments"></i> View Feedback
                                            </button>
                                            <div id="comments-<?= $food['id'] ?>" class="comments-section" style="display:none;">
                                                <?php
                                                if (!empty($food_comments[$food['id']])) {
                                                    foreach ($food_comments[$food['id']] as $comment) {
                                                        echo '<div class="comment-item"><i class="fas fa-quote-left" style="margin-right: 0.5rem; color: #667eea;"></i>' . h($comment) . '</div>';
                                                    }
                                                } else {
                                                    echo '<div class="comment-item">No customer feedback available yet.</div>';
                                                }
                                                ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div style="text-align: center; padding: 2rem; color: var(--text-secondary);">
                                    <i class="fas fa-chart-line" style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.5;"></i>
                                    <p>No sales data available yet.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>


    <div class="feedback-manage">
    <h2><i class="fas fa-comments"></i> Manage Customer Feedback</h2>
    
    <?php if (empty($feedbacks)): ?>
        <div class="no-feedback-state">
            <i class="fas fa-comment-slash"></i>
            <h3>No Customer Feedback Yet</h3>
            <p>When customers leave feedback, you'll see and reply here.</p>
        </div>
    <?php else: ?>
        <div class="table-wrapper">
            <table class="feedback-table">
                <thead>
                    <tr>
                        <th>Food Item</th>
                        <th>Customer</th>
                        <th>Rating</th>
                        <th>Feedback</th>

                    </tr>
                </thead>
                <tbody>
                    <?php foreach($feedbacks as $fb): ?>
                    <tr data-id="<?= $fb['feedback_id'] ?>">
                        <td><?= h($fb['food_name']) ?></td>
                        <td><?= h($fb['user_name']) ?></td>
                        <td><?= str_repeat('★',$fb['rating']).str_repeat('☆',5-$fb['rating']) ?></td>
                        <td><?= h($fb['feedback']) ?></td>
                        <!-- <td class="reply-cell"><?= h($fb['reply'] ?? '') ?></td>
                        <td>
                            <button class="btn-reply"
                                    onclick="openReplyModal(<?= $fb['feedback_id'] ?>, '<?= h(addslashes($fb['reply'] ?? '')) ?>')">
                                <?= $fb['reply'] ? 'Edit' : 'Reply' ?>
                            </button>
                        </td> -->
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="modal-reply" id="replyModal">
  <div class="modal-content">
    <span class="close" onclick="closeReplyModal()">&times;</span>
    <h3><i class="fas fa-reply"></i> Write Reply</h3>
    <textarea id="replyText" placeholder="Enter your reply..."></textarea>
    <button class="btn-submit-reply" onclick="submitReply()">
      <i class="fas fa-paper-plane"></i> Submit
    </button>
  </div>
</div>

    <!-- Scripts -->
    <script>
        // Modern Chart Configuration
        Chart.defaults.font.family = 'Inter, sans-serif';
        Chart.defaults.color = '#cbd5e1';
        Chart.defaults.backgroundColor = 'rgba(255, 255, 255, 0.79)';

        // Meal Type Chart
        const mealCtx = document.getElementById('mealChart').getContext('2d');
        const mealChart = new Chart(mealCtx, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode(array_column($meal_stats, 'meal_type')) ?>,
                datasets: [{
                    data: <?= json_encode(array_column($meal_stats, 'count')) ?>,
                    backgroundColor: [
                        '#667eea',
                        '#764ba2',
                        '#f093fb',
                        '#f5576c',
                        '#4facfe',
                        '#00f2fe'
                    ],
                    borderWidth: 0,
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
                            font: {
                                size: 12,
                                weight: '500'
                            }
                        }
                    },
                    tooltip: {
                        backgroundColor: '#1e293b',
                        titleColor: '#f8fafc',
                        bodyColor: '#cbd5e1',
                        borderColor: '#334155',
                        borderWidth: 1,
                        cornerRadius: 8
                    }
                },
                cutout: '60%',
                animation: {
                    animateRotate: true,
                    duration: 2000
                }
            }
        });

        // Health Status Chart
        const healthCtx = document.getElementById('healthChart').getContext('2d');
        const healthChart = new Chart(healthCtx, {
            type: 'pie',
            data: {
                labels: <?= json_encode(array_column($health_stats, 'health_status')) ?>,
                datasets: [{
                    data: <?= json_encode(array_column($health_stats, 'count')) ?>,
                    backgroundColor: [
                        '#10b981',
                        '#ef4444'
                    ],
                    borderWidth: 0,
                    hoverOffset: 8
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
                            font: {
                                size: 12,
                                weight: '500'
                            }
                        }
                    },
                    tooltip: {
                        backgroundColor: '#1e293b',
                        titleColor: '#f8fafc',
                        bodyColor: '#cbd5e1',
                        borderColor: '#334155',
                        borderWidth: 1,
                        cornerRadius: 8
                    }
                },
                animation: {
                    animateRotate: true,
                    duration: 2000
                }
            }
        });

        // Toggle Comments Function
        function toggleComments(foodId) {
            const commentsDiv = document.getElementById('comments-' + foodId);
            const button = event.target;
            
            if (commentsDiv.style.display === 'none') {
                commentsDiv.style.display = 'block';
                button.innerHTML = '<i class="fas fa-eye-slash"></i> Hide Feedback';
            } else {
                commentsDiv.style.display = 'none';
                button.innerHTML = '<i class="fas fa-comments"></i> View Feedback';
            }
        }

        // Add loading states and smooth animations
        document.addEventListener('DOMContentLoaded', function() {
            // Add stagger animation to cards
            const cards = document.querySelectorAll('.stat-card, .chart-card, .analytics-card, .food-card');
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

let currentFbId = null;
function openReplyModal(id, existingReply) {
  currentFbId = id;
  document.getElementById('replyText').value = existingReply;
  document.getElementById('replyModal').style.display = 'flex';
}
function closeReplyModal() {
  document.getElementById('replyModal').style.display = 'none';
  currentFbId = null;
}
function submitReply() {
  const reply = document.getElementById('replyText').value.trim();
  if (!reply) return alert('Please enter a reply.');
  fetch('analytics.php', {
    method: 'POST',
    headers: {'Content-Type':'application/x-www-form-urlencoded'},
    body: `action=reply_feedback&feedback_id=${currentFbId}&reply=${encodeURIComponent(reply)}`
  })
  .then(res => res.json())
  .then(data => {
    if (data.success) {
      const cell = document.querySelector(`tr[data-id="${currentFbId}"] .reply-cell`);
      cell.innerHTML = `<div style="background:#f1f5f9;padding:6px;border-radius:6px;font-style:italic;">${reply}</div>`;
      document.querySelector(`tr[data-id="${currentFbId}"] .btn-reply`)
              .innerHTML = '<i class="fas fa-edit"></i> Edit';
      closeReplyModal();
    } else {
      alert('Failed to save reply.');
    }
  })
  .catch(() => alert('Network error.'));
}
// close on backdrop click
document.getElementById('replyModal').addEventListener('click', e => {
  if (e.target.id === 'replyModal') closeReplyModal();
});

    </script>
</body>
</html>