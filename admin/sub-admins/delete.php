<?php
/**
 * admin/sub-admins/delete.php
 */
require_once '../../includes/auth.php';
require_admin(); // Restricts to admin/sub-admin, but actually only admin can see the link
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

// Only ROOT ADMIN should be allowed to delete sub-admins
if ($_SESSION['role'] !== 'admin') {
    set_flash('error', 'Unauthorized access.');
    redirect('admin/dashboard.php');
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id > 0) {
    try {
        $pdo->beginTransaction();

        // Soft delete sub-admin
        $stmt = $pdo->prepare("UPDATE sub_admins SET is_deleted = 1 WHERE id = ?");
        $stmt->execute([$id]);

        // Mark associated user as deleted
        $stmt = $pdo->prepare("UPDATE users SET is_deleted = 1 WHERE id = (SELECT user_id FROM sub_admins WHERE id = ?)");
        $stmt->execute([$id]);

        $pdo->commit();
        set_flash('success', 'Sub-admin deleted successfully.');
    } catch (Exception $e) {
        $pdo->rollBack();
        set_flash('error', 'Error deleting sub-admin: ' . $e->getMessage());
    }
}

redirect('admin/sub-admins/list.php');
?>
