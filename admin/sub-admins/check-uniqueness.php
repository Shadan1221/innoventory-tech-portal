<?php
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

header('Content-Type: application/json');

$email = $_GET['email'] ?? '';
$exclude_id = isset($_GET['exclude_id']) ? (int)$_GET['exclude_id'] : null;

if (empty($email)) {
    echo json_encode(['exists' => false]);
    exit;
}

$sql = "SELECT id FROM sub_admins WHERE email = ? AND is_deleted = 0";
if ($exclude_id) {
    $sql .= " AND id != $exclude_id";
}

$stmt = $pdo->prepare($sql);
$stmt->execute([$email]);
$exists = $stmt->fetch() ? true : false;

echo json_encode(['exists' => $exists]);
