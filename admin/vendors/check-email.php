<?php
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

header('Content-Type: application/json');

$email = normalize_email_value($_GET['email'] ?? '');
$type = $_GET['type'] ?? 'client'; // vendor or client

if (empty($email)) {
    echo json_encode(['exists' => false]);
    exit;
}

ensure_system_schema($pdo);

$table = ($type === 'vendor') ? 'vendor_emails' : 'client_emails';

$encrypted_email = encrypt_data($email);
$stmt = $pdo->prepare("SELECT email FROM $table WHERE email = ? OR email = ?");
$stmt->execute([$email, $encrypted_email]);
$exists = (bool)$stmt->fetch();

echo json_encode(['exists' => $exists]);
