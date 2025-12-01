<?php
session_start();
require_once 'db.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Get total stocks count
try {
    $stmt = $db->query("SELECT COUNT(*) as total FROM stocks");
    $totalStocks = $stmt->fetch()['total'];
} catch (PDOException $e) {
    $totalStocks = 0;
}

// Handle Search and Sort
$search = $_GET['search'] ?? '';
$sort = $_GET['sort'] ?? 'oldest';

$query = "SELECT s.*, u.fullname as created_by_name FROM stocks s LEFT JOIN users u ON s.created_by = u.id WHERE 1=1";
$params = [];

if (!empty($search)) {
    $query .= " AND (s.name LIKE ? OR s.category LIKE ? OR s.zone LIKE ? OR s.rack LIKE ?)";
    $searchParam = "%$search%";
    $params = [$searchParam, $searchParam, $searchParam, $searchParam];
}

// Add sorting
switch ($sort) {
    case 'oldest':
        $query .= " ORDER BY s.created_at ASC";
        break;
    case 'newest':
        $query .= " ORDER BY s.created_at DESC";
        break;
    case 'a-z':
        $query .= " ORDER BY s.name ASC";
        break;
    case 'z-a':
        $query .= " ORDER BY s.name DESC";
        break;
    default:
        $query .= " ORDER BY s.created_at ASC";
}

$stmt = $db->prepare($query);
$stmt->execute($params);
$stocks = $stmt->fetchAll();

$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Dashboard - Warehouse System</title>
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
            overflow-y: auto;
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
            flex-wrap: wrap;
            gap: 15px;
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
        .user-manual {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 25px;
            border-left: 4px solid #667eea;
        }
        .user-manual h6 {
            color: #667eea;
            font-weight: 600;
            margin-bottom: 10px;
        }
        .user-manual ul {
            margin-bottom: 0;
            padding-left: 20px;
        }
        .user-manual li {
            color: #666;
            font-size: 0.9rem;
            margin-bottom: 5px;
        }
        .card {
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            border: none;
            margin-bottom: 25px;
        }
        .card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 10px 10px 0 0 !important;
            padding: 15px 20px;
            font-weight: 600;
        }
        .form-control, .form-select {
            border-radius: 8px;
            border: 1px solid #ddd;
            padding: 10px 15px;
        }
        .form-control:focus, .form-select:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            border-radius: 8px;
            padding: 10px 20px;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }
        .btn-secondary {
            border-radius: 8px;
        }
        .table {
            background: white;
        }
        .table thead {
            background: #f8f9fa;
        }
        .table img {
            width: 120px;
            height: 120px;
            object-fit: cover;
            border-radius: 8px;
        }
        .search-sort-bar {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }
        .search-sort-bar input,
        .search-sort-bar select {
            flex: 1;
            min-width: 200px;
        }
        .total-count {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            border-radius: 10px;
            text-align: center;
            margin-bottom: 25px;
        }
        .total-count h3 {
            margin: 0;
            font-size: 2.5rem;
            font-weight: 700;
        }
        .total-count p {
            margin: 5px 0 0 0;
            opacity: 0.9;
        }
        .badge {
            padding: 6px 12px;
            border-radius: 6px;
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
                <a href="user_dashboard.php" class="active">
                    <i class="bi bi-speedometer2"></i>
                    <span>Dashboard</span>
                </a>
            </li>
        </ul>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Bar -->
        <div class="top-bar">
            <div>
                <h2><i class="bi bi-speedometer2"></i> User Dashboard</h2>
            </div>
            <div class="user-info">
                <span><i class="bi bi-person-circle"></i> <?php echo htmlspecialchars($_SESSION['fullname']); ?> (<?php echo htmlspecialchars($_SESSION['role']); ?>)</span>
                <a href="logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a>
            </div>
        </div>

        <!-- User Manual -->
        <div class="user-manual">
            <h6><i class="bi bi-info-circle"></i> User Manual</h6>
            <ul>
                <li>This is a read-only view - you can only search and view stock information</li>
                <li>Use the search bar to find specific stock items by name, category, zone, or rack</li>
                <li>Sort stocks by: Oldest Added, Newest Added, A-Z, or Z-A</li>
                <li>View stock details including image, name, category, quantity, zone, and rack location</li>
            </ul>
        </div>

        <!-- Total Stocks Count -->
        <div class="total-count">
            <h3><i class="bi bi-boxes"></i> <?php echo number_format($totalStocks); ?></h3>
            <p>Total Stocks Available</p>
        </div>

        <!-- Search and Sort -->
        <div class="search-sort-bar">
            <form method="GET" action="" class="d-flex gap-2" style="flex: 1;">
                <input type="text" class="form-control" name="search" 
                       placeholder="Search by name, category, zone, or rack..." 
                       value="<?php echo htmlspecialchars($search); ?>">
                <select class="form-select" name="sort" style="width: auto;">
                    <option value="oldest" <?php echo $sort == 'oldest' ? 'selected' : ''; ?>>Oldest Added</option>
                    <option value="newest" <?php echo $sort == 'newest' ? 'selected' : ''; ?>>Newest Added</option>
                    <option value="a-z" <?php echo $sort == 'a-z' ? 'selected' : ''; ?>>A-Z</option>
                    <option value="z-a" <?php echo $sort == 'z-a' ? 'selected' : ''; ?>>Z-A</option>
                </select>
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-search"></i> Search
                </button>
                <?php if (!empty($search)): ?>
                    <a href="user_dashboard.php" class="btn btn-secondary">
                        <i class="bi bi-x"></i> Clear
                    </a>
                <?php endif; ?>
            </form>
        </div>

        <!-- Stocks Table -->
        <div class="card">
            <div class="card-header">
                <i class="bi bi-list"></i> Stocks List (<?php echo count($stocks); ?> items)
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Image</th>
                                <th>Name</th>
                                <th>Category</th>
                                <th>Quantity</th>
                                <th>Zone</th>
                                <th>Rack</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($stocks)): ?>
                                <tr>
                                    <td colspan="6" class="text-center py-5 text-muted">
                                        <i class="bi bi-inbox" style="font-size: 48px;"></i>
                                        <p class="mt-3">No stocks found</p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($stocks as $stock): ?>
                                    <tr>
                                        <td>
                                            <?php if (!empty($stock['image']) && file_exists($stock['image'])): ?>
                                                <img src="<?php echo htmlspecialchars($stock['image']); ?>" 
                                                     alt="<?php echo htmlspecialchars($stock['name']); ?>">
                                            <?php else: ?>
                                                <div style="width: 120px; height: 120px; background: #f0f0f0; border-radius: 8px; display: flex; align-items: center; justify-content: center;">
                                                    <i class="bi bi-image text-muted" style="font-size: 32px;"></i>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td><strong><?php echo htmlspecialchars($stock['name']); ?></strong></td>
                                        <td>
                                            <?php if (!empty($stock['category'])): ?>
                                                <span class="badge bg-info"><?php echo htmlspecialchars($stock['category']); ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?php echo $stock['quantity'] > 0 ? 'success' : 'danger'; ?>">
                                                <?php echo number_format($stock['quantity']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($stock['zone'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($stock['rack'] ?? '-'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

