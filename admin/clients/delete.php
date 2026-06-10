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
        $stmt = $pdo->prepare("SELECT user_id FROM clients WHERE id = ?");
        $stmt->execute([$id]);
        $user_id = $stmt->fetchColumn();
        
        if ($user_id) {
            // Soft delete user
            $stmt_u = $pdo->prepare("UPDATE users SET is_deleted = 1, updated_at = NOW() WHERE id = ?");
            $stmt_u->execute([$user_id]);
            
            // Soft delete client
            $stmt_c = $pdo->prepare("UPDATE clients SET is_deleted = 1, updated_at = NOW() WHERE id = ?");
            $stmt_c->execute([$id]);
            
            $pdo->commit();
            set_flash('success', 'Client and associated user deleted successfully.');
        } else {
            $pdo->rollBack();
            set_flash('error', 'Client not found.');
        }
    } catch (Exception $e) {
        $pdo->rollBack();
        set_flash('error', 'Failed to delete client: ' . $e->getMessage());
    }
} else {
    set_flash('error', 'Invalid client ID.');
}

redirect('admin/clients/list.php');
