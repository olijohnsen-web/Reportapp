<?php
require_once __DIR__ . '/db.php';

function requireLogin(): void {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (empty($_SESSION['logged_in'])) {
        header('Location: login.php');
        exit;
    }
}

function attemptLogin(string $username, string $password): bool {
    $cfg       = getConfig();
    $conn      = getConnection('db_name');
    if (!$conn) return false;

    $pass_type = $cfg['pass_type'] ?? 'plain';

    $stmt = $conn->prepare(
        "SELECT `Password` FROM `tblsecurity` WHERE `Username` = ? LIMIT 1"
    );
    if (!$stmt) { $conn->close(); return false; }

    $stmt->bind_param('s', $username);
    $stmt->execute();
    $stmt->bind_result($stored);
    $found = $stmt->fetch();
    $stmt->close();
    $conn->close();

    if (!$found) return false;

    return match($pass_type) {
        'bcrypt' => password_verify($password, $stored),
        'md5'    => md5($password) === strtolower($stored),
        'sha1'   => sha1($password) === strtolower($stored),
        default  => $password === $stored,
    };
}
