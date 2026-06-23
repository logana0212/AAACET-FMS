<?php
session_start();
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];

    // FIXED: Query now checks purely for username and password match. No explicit form role selection needed!
    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? AND password = ?');
    $stmt->execute([$username, $password]);
    $user = $stmt->fetch();

    if ($user) {
        session_regenerate_id();
        
        $_SESSION['user_id']   = $user['id'];
        $_SESSION['username']  = $user['username'];
        $_SESSION['full_name'] = $user['name']; 
        $_SESSION['role']      = $user['role'];       // Grabbed safely from database column data
        $_SESSION['dept']      = $user['department'];

        // Automatic Server-Safe Navigation
        if ($_SESSION['role'] === 'admin') {
            header("Location: admin/");
        } elseif ($_SESSION['role'] === 'hod') {
            header("Location: hod/");
        } else {
            header("Location: user/");
        }
        exit();
    } else {
        header("Location: index.php?error=invalid");
        exit();
    }
} else {
    header("Location: index.php");
    exit();
}
?>