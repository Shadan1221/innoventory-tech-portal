<?php
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

header('Content-Type: application/json');

$email = normalize_email_value($_GET['email'] ?? '');
$type = $_GET['type'] ?? 'client'; // vendor or client
$exclude_id = isset($_GET['exclude_parent_id']) ? (int)$_GET['exclude_parent_id'] : null;

if (empty($email)) {
    echo json_encode(['exists' => false]);
    exit;
}

ensure_system_schema($pdo);

$table = ($type === 'vendor') ? 'vendor_emails' : 'client_emails';
$parent_col = ($type === 'vendor') ? 'vendor_id' : 'client_id';

$encrypted_email = encrypt_data($email);
$sql = "SELECT $parent_col as parent_id FROM $table WHERE (email = ? OR email = ?) AND is_deleted = 0";
$params = [$email, $encrypted_email];
if ($exclude_id) {
    $sql .= " AND $parent_col != ?";
    $params[] = $exclude_id;
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$exists = (bool)$stmt->fetch();

echo json_encode(['exists' => $exists]);
