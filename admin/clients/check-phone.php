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

$table = ($type === 'vendor') ? 'vendor_phones' : 'client_phones';
$parent_col = ($type === 'vendor') ? 'vendor_id' : 'client_id';

$encrypted_phone = encrypt_data($phone);
$sql = "SELECT $parent_col as parent_id FROM $table WHERE phone = ? AND is_deleted = 0";
if ($exclude_id) {
    $sql .= " AND $parent_col != $exclude_id";
}

$stmt = $pdo->prepare($sql);
$stmt->execute([$encrypted_phone]);
$exists = (bool)$stmt->fetch();

echo json_encode(['exists' => $exists]);
