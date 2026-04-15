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

// Show alert from redirect result
if (isset($_GET['status'])) {
    if ($_GET['status'] === 'deleted') {
        $alert = 'User deleted successfully';
        $alertType = 'success';
    } elseif ($_GET['status'] === 'notfound') {
        $alert = 'User not found or already deleted';
        $alertType = 'warning';
    } elseif ($_GET['status'] === 'self_delete_blocked') {
        $alert = 'You cannot delete your own account';
        $alertType = 'danger';
    }
}

// Handle Edit User
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'edit') {
    $username = trim($_POST['username'] ?? '');
    $fullname = trim($_POST['fullname'] ?? '');
    $role = trim($_POST['role'] ?? 'user');
    $password = $_POST['password'] ?? '';
    
    if (empty($username) || empty($fullname) || empty($role)) {
        $alert = 'Please fill in all required fields';
        $alertType = 'warning';
    } else {
        try {
            // Check if username already exists (excluding current user)
            $stmt = $db->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
            $stmt->execute([$username, $_POST['edit_id']]);
            if ($stmt->fetch()) {
                $alert = 'Username already exists. Please choose another username.';
                $alertType = 'danger';
            } else {
                if (!empty($password)) {
                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $db->prepare("UPDATE users SET fullname = ?, role = ?, password = ? WHERE id = ?");
                    $stmt->execute([$fullname, $role, $hashedPassword, $_POST['edit_id']]);
                } else {
                    $stmt = $db->prepare("UPDATE users SET fullname = ?, role = ? WHERE id = ?");
                    $stmt->execute([$fullname, $role, $_POST['edit_id']]);
                }
                $alert = 'User updated successfully';
                $alertType = 'success';
                $editId = null;
                $editData = null;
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
        
        // Prevent deleting own account
        if ($id == $_SESSION['user_id']) {
            header('Location: users.php?status=self_delete_blocked');
            exit;
        } else {
            $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
            $stmt->execute([$id]);
            if ($stmt->rowCount() > 0) {
                header('Location: users.php?status=deleted');
            } else {
                header('Location: users.php?status=notfound');
            }
            exit;
        }
    } catch (PDOException $e) {
        $alert = 'Delete failed: ' . $e->getMessage();
        $alertType = 'danger';
    }
}

// Handle Edit - Get data
if (isset($_GET['edit'])) {
    $editId = intval($_GET['edit']);
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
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

$query = "SELECT * FROM users WHERE 1=1";
$params = [];

if (!empty($search)) {
    $query .= " AND (username LIKE ? OR fullname LIKE ? OR role LIKE ?)";
    $searchParam = "%$search%";
    $params = [$searchParam, $searchParam, $searchParam];
}

// Add sorting
switch ($sort) {
    case 'oldest':
        $query .= " ORDER BY created_at ASC";
        break;
    case 'newest':
        $query .= " ORDER BY created_at DESC";
        break;
    case 'a-z':
        $query .= " ORDER BY username ASC";
        break;
    case 'z-a':
        $query .= " ORDER BY username DESC";
        break;
    default:
        $query .= " ORDER BY created_at ASC";
}

$stmt = $db->prepare($query);
$stmt->execute($params);
$users = $stmt->fetchAll();

// Get total count
$totalUsers = count($users);

$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Users Management - Warehouse System</title>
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
        .btn-secondary {
            border-radius: 8px;
        }
        .table {
            background: white;
        }
        .table thead {
            background: #f8f9fa;
        }
        .badge {
            padding: 6px 12px;
            border-radius: 6px;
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
            <div>
                <h2><i class="bi bi-people"></i> Users Management</h2>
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
                <li>This page displays all users in the database, including yourself</li>
                <li>Use the search bar to find specific users by username, full name, or role</li>
                <li>Sort users by: Oldest Added, Newest Added, A-Z, or Z-A</li>
                <li>All users (including admin) can be edited and deleted by an admin</li>
                <li>You cannot delete your own account</li>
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
                <i class="bi bi-pencil"></i> Edit User
            </div>
            <div class="card-body">
                <form method="POST" action="">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="edit_id" value="<?php echo $editId; ?>">
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="username" class="form-label"><i class="bi bi-person"></i> Username</label>
                            <input type="text" class="form-control" id="username" name="username" 
                                   value="<?php echo htmlspecialchars($editData['username'] ?? ''); ?>" readonly>
                            <small class="text-muted">Username cannot be changed</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="fullname" class="form-label"><i class="bi bi-card-text"></i> Full Name *</label>
                            <input type="text" class="form-control" id="fullname" name="fullname" 
                                   value="<?php echo htmlspecialchars($editData['fullname'] ?? ''); ?>" required>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="role" class="form-label"><i class="bi bi-person-badge"></i> Role *</label>
                            <select class="form-select" id="role" name="role" required>
                                <option value="user" <?php echo (isset($editData['role']) && $editData['role'] == 'user') ? 'selected' : ''; ?>>User</option>
                                <option value="admin" <?php echo (isset($editData['role']) && $editData['role'] == 'admin') ? 'selected' : ''; ?>>Admin</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="password" class="form-label"><i class="bi bi-lock"></i> Password</label>
                            <input type="password" class="form-control" id="password" name="password">
                            <div class="password-note">
                                <i class="bi bi-info-circle"></i> Leave blank to keep current password
                            </div>
                        </div>
                    </div>
                    
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check"></i> Update User
                        </button>
                        <a href="users.php" class="btn btn-secondary">
                            <i class="bi bi-x"></i> Cancel
                        </a>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <!-- Total Users Count -->
        <div class="total-count">
            <h3><i class="bi bi-people-fill"></i> <?php echo number_format($totalUsers); ?></h3>
            <p>Total Users in Database</p>
        </div>

        <!-- Search and Sort -->
        <div class="search-sort-bar">
            <form method="GET" action="" class="d-flex gap-2" style="flex: 1;">
                <input type="text" class="form-control" name="search" 
                       placeholder="Search by username, full name, or role..." 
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
                    <a href="users.php" class="btn btn-secondary">
                        <i class="bi bi-x"></i> Clear
                    </a>
                <?php endif; ?>
            </form>
        </div>

        <!-- Users Table -->
        <div class="card">
            <div class="card-header">
                <i class="bi bi-list"></i> Users List (<?php echo $totalUsers; ?> users)
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Username</th>
                                <th>Full Name</th>
                                <th>Role</th>
                                <th>Created At</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($users)): ?>
                                <tr>
                                    <td colspan="5" class="text-center py-5 text-muted">
                                        <i class="bi bi-inbox" style="font-size: 48px;"></i>
                                        <p class="mt-3">No users found</p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($users as $user): ?>
                                    <tr <?php echo $user['id'] == $_SESSION['user_id'] ? 'style="background-color: #e7f3ff;"' : ''; ?>>
                                        <td>
                                            <strong><?php echo htmlspecialchars($user['username']); ?></strong>
                                            <?php if ($user['id'] == $_SESSION['user_id']): ?>
                                                <span class="badge bg-info ms-2">You</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($user['fullname']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo $user['role'] == 'admin' ? 'danger' : 'primary'; ?>">
                                                <?php echo strtoupper($user['role']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo date('Y-m-d H:i', strtotime($user['created_at'])); ?></td>
                                        <td>
                                            <a href="?edit=<?php echo $user['id']; ?>" class="btn btn-sm btn-primary">
                                                <i class="bi bi-pencil"></i> Edit
                                            </a>
                                            <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                                <a href="?delete=<?php echo $user['id']; ?>" 
                                                   class="btn btn-sm btn-danger"
                                                   onclick="return confirm('Are you sure you want to delete this user?');">
                                                    <i class="bi bi-trash"></i> Delete
                                                </a>
                                            <?php endif; ?>
                                        </td>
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
    <script>
        // Auto-hide alert after 5 seconds
        const alertElement = document.querySelector('.alert');
        if (alertElement) {
            setTimeout(function() {
                const bsAlert = new bootstrap.Alert(alertElement);
                bsAlert.close();
            }, 5000);
        }
    </script>
</body>
</html>
