<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$username = $_GET['username'] ?? '';
$exists = false;

if (!empty($username)) {
    $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->execute([$username]);
    if ($stmt->fetch()) {
        $exists = true;
    }
}

header('Content-Type: application/json');
echo json_encode(['exists' => $exists]);
?>
