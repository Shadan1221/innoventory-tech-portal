<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? sanitize($_POST['action']) : '';
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

    if ($id <= 0) {
        set_flash('error', 'Invalid ID.');
        redirect('admin/payments/index.php');
    }

    if ($action === 'delete_client') {
        $stmt = $pdo->prepare("UPDATE payments_client SET is_deleted = 1 WHERE id = ?");
        if ($stmt->execute([$id])) {
            if (isset($_SESSION['role']) && $_SESSION['role'] === 'sub-admin') {
                send_admin_major_change_notification(
                    'sub-admin',
                    (int)$_SESSION['user_id'],
                    'Client payment record deleted',
                    '<p><strong>Payment Record ID:</strong> ' . (int)$id . '</p>'
                );
            }
            set_flash('success', 'Client payment record removed.');
        } else {
            set_flash('error', 'Failed to remove client payment record.');
        }
        redirect('admin/payments/clients.php');
    } 
    
    elseif ($action === 'delete_vendor') {
        $stmt = $pdo->prepare("UPDATE payments_vendor SET is_deleted = 1 WHERE id = ?");
        if ($stmt->execute([$id])) {
            if (isset($_SESSION['role']) && $_SESSION['role'] === 'sub-admin') {
                send_admin_major_change_notification(
                    'sub-admin',
                    (int)$_SESSION['user_id'],
                    'Vendor payment record deleted',
                    '<p><strong>Payment Record ID:</strong> ' . (int)$id . '</p>'
                );
            }
            set_flash('success', 'Vendor payment record removed.');
        } else {
            set_flash('error', 'Failed to remove vendor payment record.');
        }
        redirect('admin/payments/vendors.php');
    }

    else {
        set_flash('error', 'Invalid action.');
        redirect('admin/payments/index.php');
    }
} else {
    redirect('admin/payments/index.php');
}
?>
