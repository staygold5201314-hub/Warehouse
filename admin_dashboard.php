<?php
session_start();
require_once 'db.php';

// Check if user is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header('Location: login.php');
    exit;
}

// Check if user is admin, if not redirect to user dashboard
if ($_SESSION['role'] !== 'admin') {
    header('Location: user_dashboard.php');
    exit;
}

// Get total users count
try {
    $stmt = $db->query("SELECT COUNT(*) as total FROM users");
    $totalUsers = $stmt->fetch()['total'];
} catch (PDOException $e) {
    $totalUsers = 0;
}

// Get total stocks count
try {
    $stmt = $db->query("SELECT COUNT(*) as total FROM stocks");
    $totalStocks = $stmt->fetch()['total'];
} catch (PDOException $e) {
    $totalStocks = 0;
}

$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Warehouse Management System</title>
    <link rel="icon" type="image/x-icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📦</text></svg>">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f5f6fa;
        }
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            width: 260px;
            background: linear-gradient(180deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px 0;
            box-shadow: 2px 0 10px rgba(0,0,0,0.1);
            z-index: 1000;
        }
        .sidebar-header {
            padding: 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255,255,255,0.2);
            margin-bottom: 20px;
        }
        .sidebar-header h4 {
            color: white;
            font-weight: 600;
            margin: 0;
        }
        .sidebar-header i {
            font-size: 32px;
            margin-bottom: 10px;
        }
        .nav-menu {
            list-style: none;
            padding: 0;
        }
        .nav-menu li {
            margin: 5px 0;
        }
        .nav-menu a {
            display: flex;
            align-items: center;
            padding: 15px 20px;
            color: rgba(255,255,255,0.9);
            text-decoration: none;
            transition: all 0.3s;
            border-left: 3px solid transparent;
        }
        .nav-menu a:hover {
            background: rgba(255,255,255,0.1);
            border-left-color: white;
            color: white;
        }
        .nav-menu a.active {
            background: rgba(255,255,255,0.2);
            border-left-color: white;
            color: white;
        }
        .nav-menu a i {
            margin-right: 12px;
            font-size: 18px;
            width: 24px;
        }
        .main-content {
            margin-left: 260px;
            padding: 30px;
            min-height: 100vh;
        }
        .top-bar {
            background: white;
            padding: 20px 30px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            margin-bottom: 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .top-bar h2 {
            color: #333;
            font-weight: 600;
            margin: 0;
        }
        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .user-info span {
            color: #666;
        }
        .user-info a {
            color: #667eea;
            text-decoration: none;
            font-weight: 500;
        }
        .user-info a:hover {
            text-decoration: underline;
        }
        .dashboard-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 25px;
            margin-bottom: 30px;
        }
        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            transition: transform 0.3s, box-shadow 0.3s;
            border-left: 4px solid;
        }
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }
        .stat-card.users {
            border-left-color: #667eea;
        }
        .stat-card.stocks {
            border-left-color: #764ba2;
        }
        .stat-card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }
        .stat-card-title {
            color: #666;
            font-size: 0.9rem;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .stat-card-icon {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }
        .stat-card.users .stat-card-icon {
            background: rgba(102, 126, 234, 0.1);
            color: #667eea;
        }
        .stat-card.stocks .stat-card-icon {
            background: rgba(118, 75, 162, 0.1);
            color: #764ba2;
        }
        .stat-card-value {
            font-size: 2.5rem;
            font-weight: 700;
            color: #333;
            margin: 0;
        }
        .stat-card-footer {
            margin-top: 15px;
            color: #999;
            font-size: 0.85rem;
        }
        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
            }
            .main-content {
                margin-left: 0;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar Navigation -->
    <div class="sidebar">
        <div class="sidebar-header">
            <i class="bi bi-box-seam"></i>
            <h4>Warehouse System</h4>
        </div>
        <ul class="nav-menu">
            <li>
                <a href="admin_dashboard.php" class="<?php echo $currentPage == 'admin_dashboard.php' ? 'active' : ''; ?>">
                    <i class="bi bi-speedometer2"></i>
                    <span>Dashboard</span>
                </a>
            </li>
            <li>
                <a href="users.php" class="<?php echo $currentPage == 'users.php' ? 'active' : ''; ?>">
                    <i class="bi bi-people"></i>
                    <span>Users Management</span>
                </a>
            </li>
            <li>
                <a href="stocks_management.php" class="<?php echo $currentPage == 'stocks_management.php' ? 'active' : ''; ?>">
                    <i class="bi bi-plus-circle"></i>
                    <span>Add Stock</span>
                </a>
            </li>
            <li>
                <a href="stocks.php" class="<?php echo $currentPage == 'stocks.php' ? 'active' : ''; ?>">
                    <i class="bi bi-boxes"></i>
                    <span>Stocks</span>
                </a>
            </li>
        </ul>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Bar -->
        <div class="top-bar">
            <h2><i class="bi bi-speedometer2"></i> Admin Dashboard</h2>
            <div class="user-info">
                <span><i class="bi bi-person-circle"></i> <?php echo htmlspecialchars($_SESSION['fullname']); ?> (<?php echo htmlspecialchars($_SESSION['role']); ?>)</span>
                <a href="logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a>
            </div>
        </div>

        <!-- Dashboard Cards -->
        <div class="dashboard-cards">
            <div class="stat-card users">
                <div class="stat-card-header">
                    <div class="stat-card-title">Total Users</div>
                    <div class="stat-card-icon">
                        <i class="bi bi-people"></i>
                    </div>
                </div>
                <h3 class="stat-card-value"><?php echo number_format($totalUsers); ?></h3>
                <div class="stat-card-footer">
                    <i class="bi bi-info-circle"></i> Total registered users in the system
                </div>
            </div>

            <div class="stat-card stocks">
                <div class="stat-card-header">
                    <div class="stat-card-title">Total Stocks</div>
                    <div class="stat-card-icon">
                        <i class="bi bi-boxes"></i>
                    </div>
                </div>
                <h3 class="stat-card-value"><?php echo number_format($totalStocks); ?></h3>
                <div class="stat-card-footer">
                    <i class="bi bi-info-circle"></i> Total stock items in inventory
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

