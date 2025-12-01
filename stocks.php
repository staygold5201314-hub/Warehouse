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

$alert = '';
$alertType = '';
$editId = null;
$editData = null;

// Create uploads directory if it doesn't exist
$uploadDir = 'uploads/stocks/';
if (!file_exists($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

// Handle Edit Stock
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'edit') {
    $name = trim($_POST['name'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $quantity = intval($_POST['quantity'] ?? 0);
    $zone = trim($_POST['zone'] ?? '');
    $rack = trim($_POST['rack'] ?? '');
    
    if (empty($name) || $quantity < 0) {
        $alert = 'Please fill in all required fields';
        $alertType = 'warning';
    } else {
        try {
            $imagePath = null;
            
            // Handle image upload
            if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
                $file = $_FILES['image'];
                $maxSize = 10 * 1024 * 1024; // 10MB
                
                // Check if file is an image (support all image formats)
                $imageInfo = getimagesize($file['tmp_name']);
                $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg', 'ico', 'tiff', 'tif', 'heic', 'heif'];
                $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                
                if ($imageInfo !== false && in_array($extension, $allowedExtensions) && $file['size'] <= $maxSize) {
                    $fileName = uniqid() . '_' . time() . '.' . $extension;
                    $targetPath = $uploadDir . $fileName;
                    
                    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                        $imagePath = $targetPath;
                        
                        // Delete old image if editing
                        if (isset($_POST['edit_id']) && !empty($_POST['old_image'])) {
                            $oldImage = $_POST['old_image'];
                            if (file_exists($oldImage)) {
                                unlink($oldImage);
                            }
                        }
                    }
                }
            } else {
                // If editing and no new image uploaded, keep old image
                if (isset($_POST['edit_id']) && isset($_POST['old_image'])) {
                    $imagePath = $_POST['old_image'];
                }
            }
            
            if (isset($_POST['edit_id'])) {
                if ($imagePath) {
                    $stmt = $db->prepare("UPDATE stocks SET name = ?, category = ?, image = ?, quantity = ?, zone = ?, rack = ? WHERE id = ?");
                    $stmt->execute([$name, $category, $imagePath, $quantity, $zone, $rack, $_POST['edit_id']]);
                } else {
                    $stmt = $db->prepare("UPDATE stocks SET name = ?, category = ?, quantity = ?, zone = ?, rack = ? WHERE id = ?");
                    $stmt->execute([$name, $category, $quantity, $zone, $rack, $_POST['edit_id']]);
                }
                $alert = 'Stock updated successfully';
                $alertType = 'success';
            }
        } catch (PDOException $e) {
            $alert = 'Operation failed: ' . $e->getMessage();
            $alertType = 'danger';
        }
    }
}

// Handle Delete
if (isset($_GET['delete'])) {
    try {
        $id = intval($_GET['delete']);
        // Get image path before deleting
        $stmt = $db->prepare("SELECT image FROM stocks WHERE id = ?");
        $stmt->execute([$id]);
        $stock = $stmt->fetch();
        
        if ($stock && $stock['image'] && file_exists($stock['image'])) {
            unlink($stock['image']);
        }
        
        $stmt = $db->prepare("DELETE FROM stocks WHERE id = ?");
        $stmt->execute([$id]);
        $alert = 'Stock deleted successfully';
        $alertType = 'success';
    } catch (PDOException $e) {
        $alert = 'Delete failed: ' . $e->getMessage();
        $alertType = 'danger';
    }
}

// Handle Edit - Get data
if (isset($_GET['edit'])) {
    $editId = intval($_GET['edit']);
    $stmt = $db->prepare("SELECT * FROM stocks WHERE id = ?");
    $stmt->execute([$editId]);
    $editData = $stmt->fetch();
    if (!$editData) {
        $editId = null;
        $editData = null;
    }
}

// Handle Search and Sort
$search = $_GET['search'] ?? '';
$sort = $_GET['sort'] ?? 'oldest';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$itemsPerPage = 4;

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

// Get total count for pagination
$countQuery = "SELECT COUNT(*) as total FROM stocks s WHERE 1=1";
$countParams = [];
if (!empty($search)) {
    $countQuery .= " AND (s.name LIKE ? OR s.category LIKE ? OR s.zone LIKE ? OR s.rack LIKE ?)";
    $countParams = [$searchParam, $searchParam, $searchParam, $searchParam];
}
$countStmt = $db->prepare($countQuery);
$countStmt->execute($countParams);
$totalItems = $countStmt->fetch()['total'];
$totalPages = ceil($totalItems / $itemsPerPage);

// Add pagination
$offset = ($page - 1) * $itemsPerPage;
$query .= " LIMIT ? OFFSET ?";
$params[] = $itemsPerPage;
$params[] = $offset;

$stmt = $db->prepare($query);
for ($i = 0; $i < count($params); $i++) {
    $stmt->bindValue($i + 1, $params[$i], is_int($params[$i]) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stmt->execute();
$stocks = $stmt->fetchAll();

$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stocks Management - Warehouse System</title>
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
        .btn-danger {
            border-radius: 8px;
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
        .stock-image-preview {
            width: 100px;
            height: 100px;
            object-fit: cover;
            border-radius: 8px;
            margin-top: 10px;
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
                <a href="admin_dashboard.php">
                    <i class="bi bi-speedometer2"></i>
                    <span>Dashboard</span>
                </a>
            </li>
            <li>
                <a href="users.php">
                    <i class="bi bi-people"></i>
                    <span>Users Management</span>
                </a>
            </li>
            <li>
                <a href="stocks_management.php">
                    <i class="bi bi-plus-circle"></i>
                    <span>Add Stock</span>
                </a>
            </li>
            <li>
                <a href="stocks.php" class="active">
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
            <div>
                <h2><i class="bi bi-boxes"></i> Stocks Management</h2>
            </div>
            <div>
                <a href="admin_dashboard.php" class="btn btn-secondary">
                    <i class="bi bi-arrow-left"></i> Back
                </a>
            </div>
        </div>

        <!-- User Manual -->
        <div class="user-manual">
            <h6><i class="bi bi-info-circle"></i> User Manual</h6>
            <ul>
                <li>To add new stock items, go to "Add Stock" in the navigation menu</li>
                <li>Edit stock information by clicking the Edit button</li>
                <li>Delete stock items by clicking the Delete button (this action cannot be undone)</li>
                <li>Use the search bar to find specific stock items by name, zone, or rack</li>
                <li>Sort stocks by: Oldest Added, Newest Added, A-Z, or Z-A</li>
            </ul>
        </div>

        <?php if ($alert): ?>
            <div class="alert alert-<?php echo $alertType; ?> alert-dismissible fade show" role="alert">
                <i class="bi bi-<?php echo $alertType == 'success' ? 'check-circle' : ($alertType == 'danger' ? 'exclamation-triangle' : 'info-circle'); ?>"></i>
                <?php echo htmlspecialchars($alert); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($editId): ?>
        <!-- Edit Form -->
        <div class="card">
            <div class="card-header">
                <i class="bi bi-pencil"></i> Edit Stock
            </div>
            <div class="card-body">
                <form method="POST" action="" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="edit_id" value="<?php echo $editId; ?>">
                    <input type="hidden" name="old_image" value="<?php echo htmlspecialchars($editData['image'] ?? ''); ?>">
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="name" class="form-label"><i class="bi bi-tag"></i> Name *</label>
                            <input type="text" class="form-control" id="name" name="name" 
                                   value="<?php echo htmlspecialchars($editData['name'] ?? ''); ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="quantity" class="form-label"><i class="bi bi-123"></i> Quantity *</label>
                            <input type="number" class="form-control" id="quantity" name="quantity" 
                                   value="<?php echo htmlspecialchars($editData['quantity'] ?? '0'); ?>" min="0" required>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="zone" class="form-label"><i class="bi bi-geo-alt"></i> Zone</label>
                            <input type="text" class="form-control" id="zone" name="zone" 
                                   value="<?php echo htmlspecialchars($editData['zone'] ?? ''); ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="rack" class="form-label"><i class="bi bi-grid"></i> Rack</label>
                            <input type="text" class="form-control" id="rack" name="rack" 
                                   value="<?php echo htmlspecialchars($editData['rack'] ?? ''); ?>">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="image" class="form-label"><i class="bi bi-image"></i> Stock Image (All formats supported)</label>
                        <input type="file" class="form-control" id="image" name="image" accept="image/*" 
                               onchange="previewImage(this)">
                        <?php if (!empty($editData['image'])): ?>
                            <div>
                                <img src="<?php echo htmlspecialchars($editData['image']); ?>" 
                                     alt="Current Image" class="stock-image-preview" id="currentImage">
                                <p class="text-muted small mt-2">Current image</p>
                            </div>
                        <?php endif; ?>
                        <div id="imagePreview" style="display: none;">
                            <img id="previewImg" class="stock-image-preview" alt="Preview">
                        </div>
                    </div>
                    
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check"></i> Update Stock
                        </button>
                        <a href="stocks.php" class="btn btn-secondary">
                            <i class="bi bi-x"></i> Cancel
                        </a>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <!-- Search and Sort -->
        <div class="search-sort-bar">
            <form method="GET" action="" class="d-flex gap-2" style="flex: 1;" id="searchForm">
                <input type="text" class="form-control" name="search" 
                       placeholder="Search by name, category, zone, or rack..." 
                       value="<?php echo htmlspecialchars($search); ?>">
                <select class="form-select" name="sort" style="width: auto;" id="sortSelect">
                    <option value="oldest" <?php echo $sort == 'oldest' ? 'selected' : ''; ?>>Oldest Added</option>
                    <option value="newest" <?php echo $sort == 'newest' ? 'selected' : ''; ?>>Newest Added</option>
                    <option value="a-z" <?php echo $sort == 'a-z' ? 'selected' : ''; ?>>A-Z</option>
                    <option value="z-a" <?php echo $sort == 'z-a' ? 'selected' : ''; ?>>Z-A</option>
                </select>
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-search"></i> Search
                </button>
                <?php if (!empty($search)): ?>
                    <a href="stocks.php" class="btn btn-secondary">
                        <i class="bi bi-x"></i> Clear
                    </a>
                <?php endif; ?>
            </form>
        </div>

        <!-- Stocks Table -->
        <div class="card">
            <div class="card-header">
                <i class="bi bi-list"></i> Stock List (<?php echo $totalItems; ?> items total, Page <?php echo $page; ?> of <?php echo $totalPages; ?>)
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
                                <th>Created At</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($stocks)): ?>
                                <tr>
                                    <td colspan="8" class="text-center py-5 text-muted">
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
                                        <td><?php echo date('Y-m-d H:i', strtotime($stock['created_at'])); ?></td>
                                        <td>
                                            <a href="?edit=<?php echo $stock['id']; ?>" class="btn btn-sm btn-primary">
                                                <i class="bi bi-pencil"></i> Edit
                                            </a>
                                            <a href="?delete=<?php echo $stock['id']; ?>" 
                                               class="btn btn-sm btn-danger"
                                               onclick="return confirm('Are you sure you want to delete this stock?');">
                                                <i class="bi bi-trash"></i> Delete
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($totalPages > 1): ?>
                    <div class="pagination-container p-3 border-top">
                        <nav aria-label="Page navigation">
                            <ul class="pagination justify-content-center mb-0">
                                <?php
                                $queryParams = $_GET;
                                unset($queryParams['page']);
                                $queryString = http_build_query($queryParams);
                                $baseUrl = '?' . ($queryString ? $queryString . '&' : '');
                                
                                // Previous button
                                if ($page > 1):
                                ?>
                                    <li class="page-item">
                                        <a class="page-link" href="<?php echo $baseUrl; ?>page=<?php echo $page - 1; ?>">
                                            <i class="bi bi-chevron-left"></i> Previous
                                        </a>
                                    </li>
                                <?php else: ?>
                                    <li class="page-item disabled">
                                        <span class="page-link"><i class="bi bi-chevron-left"></i> Previous</span>
                                    </li>
                                <?php endif; ?>
                                
                                <?php
                                // Page numbers
                                $startPage = max(1, $page - 2);
                                $endPage = min($totalPages, $page + 2);
                                
                                if ($startPage > 1):
                                ?>
                                    <li class="page-item">
                                        <a class="page-link" href="<?php echo $baseUrl; ?>page=1">1</a>
                                    </li>
                                    <?php if ($startPage > 2): ?>
                                        <li class="page-item disabled">
                                            <span class="page-link">...</span>
                                        </li>
                                    <?php endif; ?>
                                <?php endif; ?>
                                
                                <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                                    <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                        <a class="page-link" href="<?php echo $baseUrl; ?>page=<?php echo $i; ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>
                                
                                <?php if ($endPage < $totalPages): ?>
                                    <?php if ($endPage < $totalPages - 1): ?>
                                        <li class="page-item disabled">
                                            <span class="page-link">...</span>
                                        </li>
                                    <?php endif; ?>
                                    <li class="page-item">
                                        <a class="page-link" href="<?php echo $baseUrl; ?>page=<?php echo $totalPages; ?>">
                                            <?php echo $totalPages; ?>
                                        </a>
                                    </li>
                                <?php endif; ?>
                                
                                <?php
                                // Next button
                                if ($page < $totalPages):
                                ?>
                                    <li class="page-item">
                                        <a class="page-link" href="<?php echo $baseUrl; ?>page=<?php echo $page + 1; ?>">
                                            Next <i class="bi bi-chevron-right"></i>
                                        </a>
                                    </li>
                                <?php else: ?>
                                    <li class="page-item disabled">
                                        <span class="page-link">Next <i class="bi bi-chevron-right"></i></span>
                                    </li>
                                <?php endif; ?>
                            </ul>
                        </nav>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function previewImage(input) {
            const preview = document.getElementById('imagePreview');
            const previewImg = document.getElementById('previewImg');
            const currentImg = document.getElementById('currentImage');
            
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    previewImg.src = e.target.result;
                    preview.style.display = 'block';
                    if (currentImg) {
                        currentImg.style.display = 'none';
                    }
                }
                
                reader.readAsDataURL(input.files[0]);
            } else {
                preview.style.display = 'none';
                if (currentImg) {
                    currentImg.style.display = 'block';
                }
            }
        }

        // Auto-hide alert after 5 seconds
        const alertElement = document.querySelector('.alert');
        if (alertElement) {
            setTimeout(function() {
                const bsAlert = new bootstrap.Alert(alertElement);
                bsAlert.close();
            }, 5000);
        }

        // Reset to page 1 when sort changes
        document.getElementById('sortSelect')?.addEventListener('change', function() {
            const form = document.getElementById('searchForm');
            const pageInput = document.createElement('input');
            pageInput.type = 'hidden';
            pageInput.name = 'page';
            pageInput.value = '1';
            form.appendChild(pageInput);
            form.submit();
        });
    </script>
</body>
</html>

