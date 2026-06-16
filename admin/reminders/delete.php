<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id > 0) {
    $stmt = $pdo->prepare("UPDATE reminders SET is_deleted = 1 WHERE id = ?");
    $stmt->execute([$id]);
    set_flash('success', 'Reminder deleted successfully.');
}
redirect('admin/reminders/list.php');
