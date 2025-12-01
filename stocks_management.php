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

// Create uploads directory if it doesn't exist
$uploadDir = 'uploads/stocks/';
if (!file_exists($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

// Handle Add Stock
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'add') {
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
                    }
                }
            }
            
            $stmt = $db->prepare("INSERT INTO stocks (name, category, image, quantity, zone, rack, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$name, $category, $imagePath, $quantity, $zone, $rack, $_SESSION['user_id']]);
            $alert = 'Stock add successfully';
            $alertType = 'success';
            
            // Clear form after successful submission
            $_POST = array();
        } catch (PDOException $e) {
            $alert = 'Operation failed: ' . $e->getMessage();
            $alertType = 'danger';
        }
    }
}

$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Stock - Warehouse System</title>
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
        .form-control {
            border-radius: 8px;
            border: 1px solid #ddd;
            padding: 10px 15px;
        }
        .form-control:focus {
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
                <a href="stocks_management.php" class="active">
                    <i class="bi bi-plus-circle"></i>
                    <span>Add Stock</span>
                </a>
            </li>
            <li>
                <a href="stocks.php">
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
                <h2><i class="bi bi-plus-circle"></i> Add New Stock</h2>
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
                <li>Fill in all required fields (Name and Quantity)</li>
                <li>Upload an image for the stock item (All image formats supported - Max 10MB)</li>
                <li>Zone and Rack are optional fields</li>
                <li>Click "Add Stock" to save the new stock item</li>
            </ul>
        </div>

        <?php if ($alert): ?>
            <div class="alert alert-<?php echo $alertType; ?> alert-dismissible fade show" role="alert">
                <i class="bi bi-<?php echo $alertType == 'success' ? 'check-circle' : ($alertType == 'danger' ? 'exclamation-triangle' : 'info-circle'); ?>"></i>
                <?php echo htmlspecialchars($alert); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Add Form -->
        <div class="card">
            <div class="card-header">
                <i class="bi bi-plus-circle"></i> Add New Stock
            </div>
            <div class="card-body">
                <form method="POST" action="" enctype="multipart/form-data" id="addStockForm">
                    <input type="hidden" name="action" value="add">
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="name" class="form-label"><i class="bi bi-tag"></i> Name *</label>
                            <input type="text" class="form-control" id="name" name="name" 
                                   placeholder="Enter stock name" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="category" class="form-label"><i class="bi bi-folder"></i> Category</label>
                            <input type="text" class="form-control" id="category" name="category" 
                                   placeholder="Enter category">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="quantity" class="form-label"><i class="bi bi-123"></i> Quantity *</label>
                            <input type="number" class="form-control" id="quantity" name="quantity" 
                                   placeholder="Enter quantity" min="0" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="zone" class="form-label"><i class="bi bi-geo-alt"></i> Zone</label>
                            <input type="text" class="form-control" id="zone" name="zone" 
                                   placeholder="Enter zone">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="rack" class="form-label"><i class="bi bi-grid"></i> Rack</label>
                            <input type="text" class="form-control" id="rack" name="rack" 
                                   placeholder="Enter rack">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="image" class="form-label"><i class="bi bi-image"></i> Stock Image (All formats supported)</label>
                        <input type="file" class="form-control" id="image" name="image" accept="image/*" 
                               onchange="previewImage(this)">
                        <div id="imagePreview" style="display: none; margin-top: 10px;">
                            <img id="previewImg" class="stock-image-preview" alt="Preview">
                        </div>
                    </div>
                    
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-plus"></i> Add Stock
                        </button>
                        <button type="reset" class="btn btn-secondary" onclick="resetForm()">
                            <i class="bi bi-arrow-clockwise"></i> Reset
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function previewImage(input) {
            const preview = document.getElementById('imagePreview');
            const previewImg = document.getElementById('previewImg');
            
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    previewImg.src = e.target.result;
                    preview.style.display = 'block';
                }
                
                reader.readAsDataURL(input.files[0]);
            } else {
                preview.style.display = 'none';
            }
        }

        function resetForm() {
            document.getElementById('addStockForm').reset();
            document.getElementById('imagePreview').style.display = 'none';
        }

        // Auto-hide alert after 5 seconds
        const alertElement = document.querySelector('.alert');
        if (alertElement) {
            setTimeout(function() {
                const bsAlert = new bootstrap.Alert(alertElement);
                bsAlert.close();
            }, 5000);
        }

        // Reset form after successful submission
        <?php if ($alertType == 'success'): ?>
            setTimeout(function() {
                document.getElementById('addStockForm').reset();
                document.getElementById('imagePreview').style.display = 'none';
            }, 2000);
        <?php endif; ?>
    </script>
</body>
</html>

