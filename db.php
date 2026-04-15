<?php
// SQLite database configuration
define('DB_PATH', __DIR__ . '/database/warehouse.sqlite');

// Database connection function
function getDBConnection() {
    try {
        // Ensure the database directory exists.
        $databaseDir = dirname(DB_PATH);
        if (!is_dir($databaseDir)) {
            mkdir($databaseDir, 0777, true);
        }

        $dsn = "sqlite:" . DB_PATH;
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        
        $pdo = new PDO($dsn, null, null, $options);
        $pdo->exec('PRAGMA foreign_keys = ON');
        initializeDatabase($pdo);
        return $pdo;
    } catch (PDOException $e) {
        die("Database connection failed: " . $e->getMessage());
    }
}

// Initialize required SQLite tables if they do not exist.
function initializeDatabase(PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            fullname TEXT NOT NULL,
            role TEXT NOT NULL CHECK(role IN ('admin', 'user')),
            password TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS stocks (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            category TEXT,
            image TEXT,
            quantity INTEGER NOT NULL DEFAULT 0,
            zone TEXT,
            rack TEXT,
            created_by INTEGER,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        )
    ");
}

// Create a global database connection instance
$db = getDBConnection();

