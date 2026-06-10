<?php
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

header('Content-Type: application/json');

$phone = $_GET['phone'] ?? '';
$type = $_GET['type'] ?? 'client'; // vendor or client

if (empty($phone)) {
    echo json_encode(['exists' => false]);
    exit;
}

ensure_system_schema($pdo);

$table = ($type === 'vendor') ? 'vendor_phones' : 'client_phones';

$encrypted_phone = encrypt_data($phone);
$stmt = $pdo->prepare("SELECT phone FROM $table WHERE phone = ?");
$stmt->execute([$encrypted_phone]);
$exists = (bool)$stmt->fetch();

echo json_encode(['exists' => $exists]);
