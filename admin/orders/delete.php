<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id > 0) {
    try {
        $pdo->beginTransaction();
        
        // Soft delete order
        $stmt_o = $pdo->prepare("UPDATE orders SET is_deleted = 1, updated_at = NOW() WHERE id = ?");
        $stmt_o->execute([$id]);

        // Soft delete associated client payments
        $stmt_pc = $pdo->prepare("UPDATE payments_client SET is_deleted = 1, updated_at = NOW() WHERE order_id = ?");
        $stmt_pc->execute([$id]);

        // Soft delete associated vendor payments
        $stmt_pv = $pdo->prepare("UPDATE payments_vendor SET is_deleted = 1, updated_at = NOW() WHERE order_id = ?");
        $stmt_pv->execute([$id]);

        // Soft delete associated commissions
        $stmt_c = $pdo->prepare("UPDATE commissions SET is_deleted = 1, updated_at = NOW() WHERE order_id = ?");
        $stmt_c->execute([$id]);
        
        $pdo->commit();
        set_flash('success', 'Order and associated financial records soft-deleted successfully.');
    } catch (Exception $e) {
        $pdo->rollBack();
        set_flash('error', 'Error deleting order: ' . $e->getMessage());
    }
} else {
    set_flash('error', 'Invalid order ID.');
}

redirect('admin/orders/list.php');
?>
