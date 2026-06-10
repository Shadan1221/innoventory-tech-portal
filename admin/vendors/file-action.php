<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$action = $_POST['action'] ?? '';
$file_id = isset($_POST['file_id']) ? (int) $_POST['file_id'] : 0;

if ($action === 'delete' && $file_id > 0) {
    try {
        $stmt = $pdo->prepare("UPDATE vendor_files SET is_deleted = 1, deleted_at = NOW() WHERE id = ?");
        $stmt->execute([$file_id]);
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Invalid action']);
}
?>