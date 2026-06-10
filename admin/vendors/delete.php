<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id > 0) {
    try {
        $pdo->beginTransaction();
        
        // Find user_id before we delete
        $stmt = $pdo->prepare("SELECT user_id FROM vendors WHERE id = ?");
        $stmt->execute([$id]);
        $user_id = $stmt->fetchColumn();
        
        if ($user_id) {
            // Soft delete user
            $stmt_u = $pdo->prepare("UPDATE users SET is_deleted = 1, updated_at = NOW() WHERE id = ?");
            $stmt_u->execute([$user_id]);
            
            // Soft delete vendor
            $stmt_v = $pdo->prepare("UPDATE vendors SET is_deleted = 1, updated_at = NOW() WHERE id = ?");
            $stmt_v->execute([$id]);
            
            $pdo->commit();
            set_flash('success', 'Vendor and associated user soft-deleted successfully.');
        } else {
            $pdo->rollBack();
            set_flash('error', 'Vendor not found.');
        }
    } catch (Exception $e) {
        $pdo->rollBack();
        set_flash('error', 'Error deleting vendor: ' . $e->getMessage());
    }
}

redirect('admin/vendors/list.php');
?>
