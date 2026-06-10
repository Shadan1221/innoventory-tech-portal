<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$client_id = isset($_GET['client_id']) ? (int)$_GET['client_id'] : 0;
$pocs = [];

if ($client_id > 0) {
    $stmt = $pdo->prepare("SELECT id, name FROM client_contacts WHERE client_id = ?");
    $stmt->execute([$client_id]);
    while ($row = $stmt->fetch()) {
        $pocs[] = [
            'id' => $row['id'],
            'name' => decrypt_data($row['name'])
        ];
    }
}

header('Content-Type: application/json');
echo json_encode($pocs);
?>
