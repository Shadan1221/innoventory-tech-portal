<?php
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

header('Content-Type: application/json');

$email = normalize_email_value($_GET['email'] ?? '');
$type = $_GET['type'] ?? 'vendor'; // vendor or client
$exclude_id = isset($_GET['exclude_parent_id']) ? (int)$_GET['exclude_parent_id'] : null;

if (empty($email)) {
    echo json_encode(['exists' => false]);
    exit;
}

ensure_system_schema($pdo);

$exists = is_email_registered($pdo, $email, $type, $exclude_id);

echo json_encode(['exists' => $exists]);
