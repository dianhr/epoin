<?php
/**
 * Create user "admin_perpus" for library (perpus).
 *
 * Usage:
 * 1) Set desired $username, $password, $nama, $level
 * 2) Access in browser: http://localhost/epoin2025/perpus/create_admin_perpus.php
 *    or run once via CLI:
 *      php perpus/create_admin_perpus.php
 *
 * Notes:
 * - Password stored as password_hash() (bcrypt).
 * - The script will NOT create duplicates (checks by username).
 */

session_start();

include __DIR__ . '/../config/koneksi.php';

// Ensure DB connection
if (!isset($conn) || !($conn instanceof mysqli)) {
    die('Database connection ($conn) not initialized');
}

$nama = 'Admin Perpus';
$username = 'admin_perpus1';
$level = 'admin_perpus';
$password = 'admin123'; // <-- change password here

// Check if user already exists
$stmt = $conn->prepare('SELECT id_pustakawan FROM pustakawan WHERE username = ? LIMIT 1');
$stmt->bind_param('s', $username);
$stmt->execute();
$res = $stmt->get_result();

if ($res && $res->num_rows > 0) {
    echo "User already exists for username='" . htmlspecialchars($username) . "'. No changes made.";
    exit;
}

$hash = password_hash($password, PASSWORD_DEFAULT);

$stmt2 = $conn->prepare('INSERT INTO pustakawan (nama, username, password, level) VALUES (?, ?, ?, ?)');
$stmt2->bind_param('ssss', $nama, $username, $hash, $level);

if ($stmt2->execute()) {
    echo "User created successfully.\n";
    echo "Nama: {$nama}\n";
    echo "Username: {$username}\n";
    echo "Level: {$level}\n";
    echo "Password (raw): {$password}\n";
    exit;
}

echo 'Failed to create user: ' . htmlspecialchars($stmt2->error ?? 'unknown error');
