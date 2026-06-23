<?php
session_start();
require_once 'config.php'; // Local folder detection works everywhere

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];

    // Secure database lookup based purely on username and plain password string
    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? AND password = ?');
    $stmt->execute([$username, $password]);
    $user = $stmt->fetch();

    if ($user) {
        session_regenerate_id();
        
        // Save user settings into global session tokens
        $_SESSION['user_id']   = $user['id'];
        $_SESSION['username']  = $user['username'];
        $_SESSION['full_name'] = $user['name']; 
        $_SESSION['role']      = $user['role'];      // Captures 'user', 'hod', or 'admin' natively
        $_SESSION['dept']      = $user['department'];

        // Automatic dashboard routing logic based on the user's database role
        if ($_SESSION['role'] === 'admin') {
            header("Location: admin/");
        } elseif ($_SESSION['role'] === 'hod') {
            header("Location: hod/");
        } else {
            header("Location: user/");
        }
        exit();
    } else {
        // Redirect back to login screen with error parameters via safe relative paths
        header("Location: index.php?error=invalid");
        exit();
    }
} else {
    header("Location: index.php");
    exit();
}
?>