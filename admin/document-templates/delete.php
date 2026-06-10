<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id > 0) {
    $stmt = $pdo->prepare("UPDATE document_templates SET is_deleted = 1 WHERE id = ?");
    if ($stmt->execute([$id])) {
        set_flash('success', 'Document template deleted successfully.');
    } else {
        set_flash('error', 'Failed to delete template.');
    }
}

redirect('admin/document-templates/list.php');
