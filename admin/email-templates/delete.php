<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id > 0) {
    $stmt = $pdo->prepare("UPDATE email_templates SET is_deleted = 1 WHERE id = ?");
    if ($stmt->execute([$id])) {
        set_flash('success', 'Email template deleted successfully.');
    } else {
        set_flash('error', 'Failed to delete template.');
    }
}

redirect('admin/email-templates/list.php');
