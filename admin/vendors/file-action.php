<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin/vendors/list.php');
}

$action = $_POST['action'] ?? '';
$vendor_id = isset($_POST['vendor_id']) ? (int)$_POST['vendor_id'] : 0;

if ($vendor_id <= 0) {
    set_flash('error', 'Invalid vendor ID.');
    redirect('admin/vendors/list.php');
}

switch ($action) {
    case 'delete':
        $file_id = isset($_POST['file_id']) ? (int)$_POST['file_id'] : 0;
        if ($file_id > 0) {
            $stmt = $pdo->prepare("UPDATE vendor_files SET is_deleted = 1, deleted_at = NOW() WHERE id = ? AND vendor_id = ?");
            if ($stmt->execute([$file_id, $vendor_id])) {
                set_flash('success', 'File removed successfully.');
            } else {
                set_flash('error', 'Failed to remove file.');
            }
        }
        break;

    case 'restore':
        $file_id = isset($_POST['file_id']) ? (int)$_POST['file_id'] : 0;
        if ($file_id > 0) {
            $stmt = $pdo->prepare("UPDATE vendor_files SET is_deleted = 0, deleted_at = NULL WHERE id = ? AND vendor_id = ?");
            if ($stmt->execute([$file_id, $vendor_id])) {
                set_flash('success', 'File restored successfully.');
            } else {
                set_flash('error', 'Failed to restore file.');
            }
        }
        break;

    case 'upload':
        if (isset($_FILES['files']) && !empty($_FILES['files']['name'][0])) {
            $file_type = sanitize($_POST['file_type'] ?? 'Others');
            $stmt = $pdo->prepare("SELECT user_id FROM vendors WHERE id = ? AND is_deleted = 0 LIMIT 1");
            $stmt->execute([$vendor_id]);
            $vendor_user_id = (int)$stmt->fetchColumn();
            if ($vendor_user_id <= 0) {
                set_flash('error', 'Unable to resolve vendor user ID for file storage.');
                redirect('admin/vendors/view.php?id=' . $vendor_id);
            }

            $upload_paths = get_structured_upload_paths('vendor', $vendor_user_id, 'documents');
            $upload_dir = $upload_paths['absolute_dir'];
            $db_base_path = $upload_paths['relative_dir'];

            $success_count = 0;
            $error_count = 0;

            foreach ($_FILES['files']['name'] as $i => $name) {
                if ($_FILES['files']['error'][$i] === 0) {
                    $tmp_name = $_FILES['files']['tmp_name'][$i];
                    $size = $_FILES['files']['size'][$i];
                    if ($size > 5 * 1024 * 1024) {
                        $error_count++;
                        continue;
                    }

                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $mime = finfo_file($finfo, $tmp_name);
                    finfo_close($finfo);
                    
                    $allowed_mimes = [
                        'application/pdf', 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/tiff',
                        'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                        'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        'application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation'
                    ];
                    
                    if (!in_array($mime, $allowed_mimes) && strpos($mime, 'image/') !== 0) {
                        $error_count++;
                        continue;
                    }

                    $filename = build_unique_filename($upload_dir, $name);
                    $target_path = $upload_dir . $filename;
                    $db_path = $db_base_path . $filename;

                    if (move_uploaded_file($_FILES['files']['tmp_name'][$i], $target_path)) {
                        $stmt = $pdo->prepare("INSERT INTO vendor_files (vendor_id, file_type, file_path, original_name, is_deleted) VALUES (?, ?, ?, ?, 0)");
                        $stmt->execute([$vendor_id, $file_type, $db_path, $name]);
                        $success_count++;
                    } else {
                        $error_count++;
                    }
                }
            }

            if ($success_count > 0) {
                set_flash('success', "Uploaded $success_count file(s) successfully.");
            }
            if ($error_count > 0) {
                set_flash('error', "Failed to upload $error_count file(s). Check file size (max 5MB) and type.");
            }
        } else {
            set_flash('error', 'No files selected for upload.');
        }
        break;

    default:
        set_flash('error', 'Invalid action.');
        break;
}

$redirect_url = 'admin/vendors/view.php?id=' . $vendor_id;
if (!empty($_SERVER['HTTP_REFERER'])) {
    $redirect_url = $_SERVER['HTTP_REFERER'];
}
redirect($redirect_url);
?>