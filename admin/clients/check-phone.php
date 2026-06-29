<?php
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

header('Content-Type: application/json');

$phone = $_GET['phone'] ?? '';
$type = $_GET['type'] ?? 'client'; // vendor or client
$exclude_id = isset($_GET['exclude_parent_id']) ? (int)$_GET['exclude_parent_id'] : null;

if (empty($phone)) {
    echo json_encode(['exists' => false]);
    exit;
}

ensure_system_schema($pdo);

$exists = is_phone_registered($pdo, $phone, $type, $exclude_id);

echo json_encode(['exists' => $exists]);
