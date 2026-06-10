<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

// Filtering
$where = ["is_deleted = 0"];
$params = [];

if (!empty($_GET['work_type'])) {
    $where[] = "work_type = ?";
    $params[] = $_GET['work_type'];
}

$where_sql = implode(" AND ", $where);
$stmt = $pdo->prepare("SELECT * FROM document_templates WHERE $where_sql ORDER BY created_at DESC");
$stmt->execute($params);
$templates = $stmt->fetchAll();

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
    <h1>Document Templates</h1>
    <a href="create.php" class="btn btn-primary" style="text-decoration: none; display: flex; align-items: center; gap: 8px;">
        <svg style="width: 20px; height: 20px; fill: white;" viewBox="0 0 24 24"><path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/></svg>
        Create Template
    </a>
</div>

<div class="widget-card" style="padding: 0; overflow: hidden;">
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>Onboarding Date</th>
                    <th>Template Name</th>
                    <th>Work Category</th>
                    <th>File</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($templates)): ?>
                    <tr><td colspan="5" style="text-align: center; padding: 20px;">No templates found.</td></tr>
                <?php endif; ?>
                <?php foreach ($templates as $t): ?>
                    <tr>
                        <td><?php echo date('d-M-Y', strtotime($t['onboarding_date'])); ?></td>
                        <td><strong><?php echo htmlspecialchars($t['name']); ?></strong></td>
                        <td>
                            <?php 
                                $cat = ($t['work_type'] === 'Others') ? $t['work_type_other'] : $t['work_type'];
                                echo $cat ?: '<span style="color:gray;">N/A</span>';
                            ?>
                        </td>
                        <td>
                            <a href="<?php echo asset($t['file_path']); ?>" download style="color: var(--primary-blue); font-size: 13px; display: inline-flex; align-items: center; gap: 4px;">
                                <svg style="width: 14px; height: 14px; fill: currentColor;" viewBox="0 0 24 24"><path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/></svg>
                                Download
                            </a>
                        </td>
                        <td>
                            <div style="display: flex; gap: 12px;">
                                <a href="view.php?id=<?php echo $t['id']; ?>" title="View">
                                    <svg style="width: 18px; height: 18px; fill: var(--primary-blue);" viewBox="0 0 24 24"><path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z"/></svg>
                                </a>
                                <a href="edit.php?id=<?php echo $t['id']; ?>" title="Edit">
                                    <svg style="width: 18px; height: 18px; fill: #f59e0b;" viewBox="0 0 24 24"><path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34c-.39-.39-1.02-.39-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/></svg>
                                </a>
                                <a href="javascript:void(0);" onclick="if(confirm('Are you sure you want to delete this template?')) window.location.href='delete.php?id=<?php echo $t['id']; ?>'" title="Delete">
                                    <svg style="width: 18px; height: 18px; fill: #ef4444;" viewBox="0 0 24 24"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/></svg>
                                </a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>
