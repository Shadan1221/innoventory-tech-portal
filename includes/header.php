<?php
require_once 'auth.php';
require_once 'functions.php';
if (isset($pdo)) {
    trigger_pending_reminders($pdo);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo SITE_NAME; ?></title>
    <link rel="stylesheet" href="<?php echo asset('assets/css/style.css'); ?>?v=<?php echo time(); ?>">
    <script src="<?php echo asset('assets/js/theme.js'); ?>"></script>
    <script src="<?php echo asset('assets/js/location-cascade.js'); ?>"></script>
    <script src="<?php echo asset('assets/js/toast.js'); ?>"></script>
    <script src="<?php echo asset('assets/js/loader.js'); ?>" defer></script>
</head>
<body>
    <div id="globalLoader" class="global-loader hidden" aria-hidden="true">
        <div class="global-loader-box">
            <div class="global-loader-spinner"></div>
            <div class="global-loader-text">Processing…</div>
        </div>
    </div>
    <div class="layout-wrapper">
        <?php if (isset($_SESSION['user_id'])): ?>
            <!-- Sidebar for Authenticated Users -->
            <aside class="sidebar">
                <div class="sidebar-brand">
                    <img src="<?php echo asset('logo/logo%20(dark).png'); ?>" alt="Innoventory Solutions" class="logo-dark-theme" style="max-width: 180px; width: 100%; height: auto; display: block; margin: 0 auto;">
                    <img src="<?php echo asset('logo/logo%20(light).png'); ?>" alt="Innoventory Solutions" class="logo-light-theme" style="max-width: 180px; width: 100%; height: auto; display: block; margin: 0 auto;">
                </div>
                <ul class="sidebar-menu">
                    <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'sub-admin'): ?>
                        <li class="sidebar-menu-item">
                            <a href="<?php echo asset('admin/dashboard.php'); ?>">
                                <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z"/></svg>
                                Dashboard
                            </a>
                        </li>
                        <li class="sidebar-menu-item">
                            <a href="<?php echo asset('admin/clients/list.php'); ?>">
                                <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M16 11c1.66 0 2.99-1.34 2.99-3S17.66 5 16 5s-3 1.34-3 3 1.34 3 3 3zm-8 0c1.66 0 2.99-1.34 2.99-3S9.66 5 8 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5c0-2.33-4.67-3.5-7-3.5zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z"/></svg>
                                Clients
                            </a>
                        </li>
                        <li class="sidebar-menu-item">
                            <a href="<?php echo asset('admin/vendors/list.php'); ?>">
                                <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M12 7V3H2v18h20V7H12zM6 19H4v-2h2v2zm0-4H4v-2h2v2zm0-4H4V9h2v2zm0-4H4V5h2v2zm4 12H8v-2h2v2zm0-4H8v-2h2v2zm0-4H8V9h2v2zm0-4H8V5h2v2zm10 12h-8v-2h2v-2h2v2h2v2h2zm-2-4h-2v-2h2v2z"/></svg>
                                Vendors
                            </a>
                        </li>
                        <li class="sidebar-menu-item">
                            <a href="<?php echo asset('admin/orders/list.php'); ?>">
                                <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M7 18c-1.1 0-1.99.9-1.99 2S5.9 22 7 22s2-.9 2-2-.9-2-2-2zM1 2v2h2l3.6 7.59-1.35 2.45c-.16.28-.25.61-.25.96 0 1.1.9 2 2 2h12v-2H7.42c-.14 0-.25-.11-.25-.25l.03-.12.9-1.63h7.45c.75 0 1.41-.41 1.75-1.03l3.58-6.49c.08-.14.12-.31.12-.48 0-.55-.45-1-1-1H5.21l-.94-2H1zm16 16c-1.1 0-1.99.9-1.99 2s.89 2 1.99 2 2-.9 2-2-.9-2-2-2z"/></svg>
                                Orders
                            </a>
                        </li>
                        <li class="sidebar-menu-item">
                            <a href="<?php echo asset('admin/payments/index.php'); ?>">
                                <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M21 18v1c0 1.1-.9 2-2 2H5c-1.1 0-2-.9-2-2V5c0-1.1.9-2 2-2h14c1.1 0 2 .9 2 2v1h-9c-1.1 0-2 .9-2 2v8c0 1.1.9 2 2 2h9zm-9-2h10V8H12v8zm4-2.5c-.83 0-1.5-.67-1.5-1.5s.67-1.5 1.5-1.5 1.5.67 1.5 1.5-.67 1.5-1.5 1.5z"/></svg>
                                Payments
                            </a>
                        </li>
                        <li class="sidebar-menu-item">
                            <a href="<?php echo asset('admin/ott/index.php'); ?>">
                                <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M21 3H3c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h5v2h8v-2h5c1.1 0 1.99-.9 1.99-2L23 5c0-1.1-.9-2-2-2zm0 14H3V5h18v12z"/></svg>
                                OTT Subscriptions
                            </a>
                        </li>
                        <li class="sidebar-menu-item">
                            <a href="<?php echo asset('admin/commissions/index.php'); ?>">
                                <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M11.8 10.9c-2.27-.59-3-1.2-3-2.15 0-1.09 1.01-1.85 2.7-1.85 1.78 0 2.44.85 2.5 2.1h2.21c-.07-1.72-1.12-3.3-3.21-3.81V3h-3v2.16c-1.94.42-3.5 1.68-3.5 3.61 0 2.31 1.91 3.46 4.7 4.13 2.5.6 3 1.48 3 2.41 0 .69-.49 1.79-2.7 1.79-2.06 0-2.87-.92-2.98-2.1h-2.2c.12 1.9 1.55 3.28 3.48 3.72V21h3v-2.15c1.95-.37 3.5-1.5 3.5-3.55 0-2.84-2.43-3.81-4.7-4.4z"/></svg>
                                Commissions
                            </a>
                        </li>
                        <li class="sidebar-menu-item">
                            <a href="<?php echo asset('admin/email-templates/list.php'); ?>">
                                <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M20 4H4c-1.1 0-1.99.9-1.99 2L2 18c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4l-8 5-8-5V6l8 5 8-5v2z"/></svg>
                                Email Templates
                            </a>
                        </li>
                        <li class="sidebar-menu-item">
                            <a href="<?php echo asset('admin/document-templates/list.php'); ?>">
                                <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z"/></svg>
                                Document Templates
                            </a>
                        </li>
                        <li class="sidebar-menu-item">
                            <a href="<?php echo asset('admin/reminders/list.php'); ?>">
                                <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M12 22c1.1 0 2-.9 2-2h-4c0 1.1.9 2 2 2zm6-6v-5c0-3.07-1.63-5.64-4.5-6.32V4c0-.83-.67-1.5-1.5-1.5s-1.5.67-1.5 1.5v.68C7.64 5.36 6 7.92 6 11v5l-2 2v1h16v-1l-2-2zm-2 1H8v-6c0-2.48 1.51-4.5 4-4.5s4 2.02 4 4.5v6z"/></svg>
                                Reminders
                            </a>
                        </li>
                        <?php if ($_SESSION['role'] === 'admin'): ?>
                        <li class="sidebar-menu-item">
                            <a href="<?php echo asset('admin/auth-control.php'); ?>">
                                <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4zm0 10.99h7c-.53 4.12-3.28 7.79-7 8.94V12H5V6.3l7-3.11v8.8z"/></svg>
                                Auth Control
                            </a>
                        </li>
                        <li class="sidebar-menu-item">
                            <a href="<?php echo asset('admin/portal-settings.php'); ?>">
                                <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M19.14 12.94c.04-.3.06-.61.06-.94 0-.32-.02-.64-.06-.94l2.03-1.58c.18-.14.23-.41.12-.61l-1.92-3.32c-.12-.22-.37-.29-.59-.22l-2.39.96c-.5-.38-1.03-.7-1.62-.94l-.36-2.54c-.04-.24-.24-.41-.48-.41h-3.84c-.24 0-.43.17-.47.41l-.36 2.54c-.59.24-1.13.57-1.62.94l-2.39-.96c-.22-.08-.47 0-.59.22L2.73 8.87c-.12.21-.08.47.12.61l2.03 1.58c-.05.3-.09.63-.09.94s.02.64.06.94l-2.03 1.58c-.18.14-.23.41-.12.61l1.92 3.32c.12.22.37.29.59.22l2.39-.96c.5.38 1.03.7 1.62.94l.36 2.54c.05.24.24.41.48.41h3.84c.24 0 .43-.17.47-.41l.36-2.54c.59-.24 1.13-.56 1.62-.94l2.39.96c.22.08.47 0 .59-.22l1.92-3.32c.12-.22.07-.49-.12-.61l-2.01-1.58zM12 15.6c-1.98 0-3.6-1.62-3.6-3.6s1.62-3.6 3.6-3.6 3.6 1.62 3.6 3.6-1.62 3.6-3.6 3.6z"/></svg>
                                Portal Settings
                            </a>
                        </li>
                        <li class="sidebar-menu-item">
                            <a href="<?php echo asset('admin/sub-admins/list.php'); ?>">
                                <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.33-8 4v2h16v-2c0-2.67-5.33-4-8-4z"/></svg>
                                Sub-Admins
                            </a>
                        </li>
                        <li class="sidebar-menu-item">
                            <a href="<?php echo asset('admin/diagnostics.php'); ?>">
                                <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M19.33 10.18a1 1 0 0 1-.77 0 5 5 0 0 0-7.1 7.1 1 1 0 0 1 0 .77L11 19a1 1 0 0 1-1.73 0l-.82-1.42A7.03 7.03 0 0 1 6.57 16l-1.42-.82a1 1 0 0 1 0-1.73L6 13a1 1 0 0 1 0-.77A7.03 7.03 0 0 1 8 6.57L7.18 5.15a1 1 0 0 1 1.73-1l.82 1.42a1 1 0 0 1 .77 0A7.03 7.03 0 0 1 16 8l1.42-.82a1 1 0 0 1 1.73 1l-1.42.82a1 1 0 0 1 0 .77l.82 1.42a1 1 0 0 1 0 1.73l-1.42-.82a1 1 0 0 1-.77 0A5 5 0 0 0 10.2 9.2a5 5 0 0 0 6.64 6.64l1.37.79zM12 10a2 2 0 1 0 0 4 2 2 0 0 0 0-4z"/></svg>
                                Diagnostics
                            </a>
                        </li>
                        <?php endif; ?>
                    <?php elseif ($_SESSION['role'] === 'vendor'): ?>
                        <li class="sidebar-menu-item">
                            <a href="<?php echo asset('vendor/dashboard.php'); ?>">
                                <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z"/></svg>
                                Dashboard
                            </a>
                        </li>
                        <li class="sidebar-menu-item">
                            <a href="<?php echo asset('vendor/orders.php'); ?>">
                                <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M7 18c-1.1 0-1.99.9-1.99 2S5.9 22 7 22s2-.9 2-2-.9-2-2-2zM1 2v2h2l3.6 7.59-1.35 2.45c-.16.28-.25.61-.25.96 0 1.1.9 2 2 2h12v-2H7.42c-.14 0-.25-.11-.25-.25l.03-.12.9-1.63h7.45c.75 0 1.41-.41 1.75-1.03l3.58-6.49c.08-.14.12-.31.12-.48 0-.55-.45-1-1-1H5.21l-.94-2H1zm16 16c-1.1 0-1.99.9-1.99 2s.89 2 1.99 2 2-.9 2-2-.9-2-2-2z"/></svg>
                                My Orders
                            </a>
                        </li>
                        <li class="sidebar-menu-item">
                            <a href="<?php echo asset('vendor/payments.php'); ?>">
                                <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M21 18v1c0 1.1-.9 2-2 2H5c-1.1 0-2-.9-2-2V5c0-1.1.9-2 2-2h14c1.1 0 2 .9 2 2v1h-9c-1.1 0-2 .9-2 2v8c0 1.1.9 2 2 2h9zm-9-2h10V8H12v8zm4-2.5c-.83 0-1.5-.67-1.5-1.5s.67-1.5 1.5-1.5 1.5.67 1.5 1.5-.67 1.5-1.5 1.5z"/></svg>
                                Payments
                            </a>
                        </li>
                        <li class="sidebar-menu-item">
                            <a href="<?php echo asset('vendor/portfolio.php'); ?>">
                                <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M21 16.5c0 .38-.21.71-.53.88l-7.9 4.44c-.16.08-.33.12-.51.12s-.35-.04-.51-.12l-7.9-4.44c-.32-.17-.53-.5-.53-.88V7.5c0-.38.21-.71.53-.88l7.9-4.44c.16-.08.33.12.51-.12s.35.04.51.12l7.9 4.44c.32.17.53.5.53.88v9z"/></svg>
                                Portfolio
                            </a>
                        </li>
                        <li class="sidebar-menu-item">
                            <a href="<?php echo asset('vendor/profile/index.php'); ?>">
                                <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.33-8 4v2h16v-2c0-2.67-5.33-4-8-4z"/></svg>
                                Profile
                            </a>
                        </li>
                    <?php else: ?>
                        <li class="sidebar-menu-item">
                            <a href="<?php echo asset('client/dashboard.php'); ?>">
                                <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z"/></svg>
                                Dashboard
                            </a>
                        </li>
                        <li class="sidebar-menu-item">
                            <a href="<?php echo asset('client/orders.php'); ?>">
                                <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M7 18c-1.1 0-1.99.9-1.99 2S5.9 22 7 22s2-.9 2-2-.9-2-2-2zM1 2v2h2l3.6 7.59-1.35 2.45c-.16.28-.25.61-.25.96 0 1.1.9 2 2 2h12v-2H7.42c-.14 0-.25-.11-.25-.25l.03-.12.9-1.63h7.45c.75 0 1.41-.41 1.75-1.03l3.58-6.49c.08-.14.12-.31.12-.48 0-.55-.45-1-1-1H5.21l-.94-2H1zm16 16c-1.1 0-1.99.9-1.99 2s.89 2 1.99 2 2-.9 2-2-.9-2-2-2z"/></svg>
                                Orders
                            </a>
                        </li>
                        <li class="sidebar-menu-item">
                            <a href="<?php echo asset('client/payments.php'); ?>">
                                <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M11.8 10.9c-2.27-.59-3-1.2-3-2.15 0-1.09 1.01-1.85 2.7-1.85 1.78 0 2.44.85 2.5 2.1h2.21c-.07-1.72-1.12-3.3-3.21-3.81V3h-3v2.16c-1.94.42-3.5 1.68-3.5 3.61 0 2.31 1.91 3.46 4.7 4.13 2.5.6 3 1.48 3 2.41 0 .69-.49 1.79-2.7 1.79-2.06 0-2.87-.92-2.98-2.1h-2.2c.12 1.9 1.55 3.28 3.48 3.72V21h3v-2.15c1.95-.37 3.5-1.5 3.5-3.55 0-2.84-2.43-3.81-4.7-4.4z"/></svg>
                                Payments
                            </a>
                        </li>
                        <li class="sidebar-menu-item">
                            <a href="<?php echo asset('client/profile/index.php'); ?>">
                                <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.33-8 4v2h16v-2c0-2.67-5.33-4-8-4z"/></svg>
                                Profile
                            </a>
                        </li>
                    <?php endif; ?>
                    
                    <!-- Shared Bottom Menu -->
                    <li class="sidebar-menu-item">
                        <a href="<?php echo asset('logout.php'); ?>">
                            <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M13 3h-2v10h2V3zm4.83 2.17l-1.42 1.42C17.99 7.86 19 9.81 19 12c0 3.87-3.13 7-7 7s-7-3.13-7-7c0-2.19 1.01-4.14 2.58-5.42L6.17 5.17C4.23 6.82 3 9.26 3 12c0 4.97 4.03 9 9 9s9-4.03 9-9c0-2.74-1.23-5.18-3.17-6.83z"/></svg>
                            Logout
                        </a>
                    </li>
                </ul>
            </aside>
        <?php endif; ?>

        <div class="main-content" style="flex: 1; display: flex; flex-direction: column;">
            <header class="top-nav">
                <div class="top-nav-left">
                    <?php if (!isset($_SESSION['user_id'])): ?>
                        <h3 style="color: var(--primary-blue); margin: 0;">Innoventory Solutions</h3>
                    <?php endif; ?>
                </div>
                <div class="top-nav-right" style="display: flex; align-items: center; gap: 15px;">
                    <?php if (isset($_SESSION['user_id'])): 
                        // Fetch active/unread notifications for current user
                        $stmt_notif = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? AND is_read = 0 ORDER BY created_at DESC");
                        $stmt_notif->execute([$_SESSION['user_id']]);
                        $notifs = $stmt_notif->fetchAll();
                        $notif_count = count($notifs);
                    ?>
                        <!-- Notification Bell -->
                        <div class="notif-dropdown-container" style="position: relative; display: inline-block;">
                            <button id="notif-bell-btn" style="position: relative; color: var(--text-color); background: none; border: none; cursor: pointer; display: flex; align-items: center; justify-content: center;">
                                <svg style="width: 24px; height: 24px; fill: currentColor;" viewBox="0 0 24 24"><path d="M12 22c1.1 0 2-.9 2-2h-4c0 1.1.9 2 2 2zm6-6v-5c0-3.07-1.63-5.64-4.5-6.32V4c0-.83-.67-1.5-1.5-1.5s-1.5.67-1.5 1.5v.68C7.64 5.36 6 7.92 6 11v5l-2 2v1h16v-1l-2-2zm-2 1H8v-6c0-2.48 1.51-4.5 4-4.5s4 2.02 4 4.5v6z"/></svg>
                                <?php if ($notif_count > 0): ?>
                                    <span class="notif-badge" style="position: absolute; top: -2px; right: -2px; background: #ef4444; color: white; border-radius: 50%; width: 18px; height: 18px; font-size: 11px; font-weight: bold; display: flex; align-items: center; justify-content: center;"><?php echo $notif_count; ?></span>
                                <?php endif; ?>
                            </button>
                            <!-- Dropdown list -->
                            <div id="notif-dropdown-menu" class="widget-card" style="display: none; position: absolute; right: 0; top: 100%; width: 320px; max-height: 400px; overflow-y: auto; z-index: 1001; margin-top: 10px; box-shadow: 0 10px 25px -5px rgba(0,0,0,0.15); padding: 15px; border-radius: 12px; border: 1px solid var(--border-color); background: var(--card-bg);">
                                <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border-color); padding-bottom: 8px; margin-bottom: 8px;">
                                    <h4 style="margin: 0; font-size: 15px; color: var(--text-color);">Notifications</h4>
                                    <?php if ($notif_count > 0): ?>
                                        <a href="javascript:void(0);" onclick="dismissAllNotifs()" style="font-size: 12px; color: var(--primary-blue); text-decoration: none;">Dismiss All</a>
                                    <?php endif; ?>
                                </div>
                                <div id="notif-list-container">
                                    <?php if ($notif_count === 0): ?>
                                        <div style="padding: 15px; text-align: center; color: gray; font-size: 13px;">No new notifications.</div>
                                    <?php else: ?>
                                        <?php foreach ($notifs as $n): ?>
                                            <div class="notif-item" id="notif-item-<?php echo $n['id']; ?>" style="padding: 10px; border-bottom: 1px solid var(--border-color); cursor: pointer; position: relative; transition: background 0.2s; border-radius: 6px; margin-bottom: 4px;" onclick="showNotifDetail(<?php echo htmlspecialchars(json_encode($n)); ?>)">
                                                <div style="font-weight: 600; font-size: 13px; color: var(--text-color); padding-right: 20px; text-align: left;"><?php echo htmlspecialchars($n['title']); ?></div>
                                                <div style="font-size: 11px; color: gray; margin-top: 4px; text-align: left;"><?php echo date('d-M-Y H:i', strtotime($n['created_at'])); ?></div>
                                                <button onclick="event.stopPropagation(); dismissNotif(<?php echo $n['id']; ?>)" style="position: absolute; right: 8px; top: 8px; background: none; border: none; color: #ef4444; font-size: 16px; cursor: pointer; font-weight: bold;" title="Dismiss">×</button>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (isset($_SESSION['username'])): ?>
                        <span style="font-weight: 500; color: var(--text-color);">
                            Welcome, <?php echo sanitize($_SESSION['username']); ?> (<?php echo ucfirst($_SESSION['role']); ?>)
                        </span>
                    <?php endif; ?>
                    <button id="themeToggle" class="theme-toggle-btn">
                        <svg class="theme-toggle-icon" viewBox="0 0 24 24"><path d="M20 15.31L23.31 12 20 8.69V4h-4.69L12 .69 8.69 4H4v4.69L.69 12 4 15.31V20h4.69L12 23.31 15.31 20H20v-4.69zM12 18c-3.31 0-6-2.69-6-6s2.69-6 6-6 6 2.69 6 6-2.69 6-6 6z"/></svg>
                        Theme
                    </button>
                </div>

                <!-- Notification Detail Modal -->
                <div id="notif-detail-modal" style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.6); z-index: 99999; align-items: center; justify-content: center; backdrop-filter: blur(2px);">
                    <div class="widget-card" style="width: 90%; max-width: 480px; padding: 25px; border-radius: 12px; position: relative; box-shadow: 0 15px 30px rgba(0,0,0,0.3); background: var(--card-bg); border: 1px solid var(--border-color);">
                        <button onclick="closeNotifModal()" style="position: absolute; right: 15px; top: 15px; background: none; border: none; font-size: 24px; cursor: pointer; color: var(--text-color); font-weight: bold;">×</button>
                        <h3 id="modal-notif-title" style="margin-top: 0; border-bottom: 1px solid var(--border-color); padding-bottom: 12px; padding-right: 20px; color: var(--text-color); font-size: 18px; font-weight: 700; text-align: left;">Notification Title</h3>
                        <div style="margin: 15px 0; text-align: left;">
                            <p style="margin: 8px 0; color: var(--text-color); font-size: 14px;"><strong>Date & Time:</strong> <span id="modal-notif-datetime" style="font-weight: 500;"></span></p>
                            <p style="margin: 8px 0; color: var(--text-color); font-size: 14px;"><strong>Related Order:</strong> <span id="modal-notif-order" style="font-weight: 500;"></span></p>
                            <div style="margin-top: 20px; border-top: 1px solid var(--border-color); padding-top: 15px;">
                                <p style="margin-bottom: 8px; color: var(--text-color); font-size: 14px;"><strong>Message:</strong></p>
                                <div id="modal-notif-message" style="white-space: pre-wrap; font-size: 14px; line-height: 1.6; max-height: 180px; overflow-y: auto; background: var(--bg-color); padding: 15px; border-radius: 8px; border: 1px solid var(--border-color); color: var(--text-color);"></div>
                            </div>
                        </div>
                        <div style="margin-top: 25px; text-align: right; display: flex; justify-content: flex-end; gap: 10px;">
                            <button onclick="closeNotifModal()" class="btn" style="padding: 10px 20px; font-size: 14px; background: var(--bg-color); color: var(--text-color); border: 1px solid var(--border-color); border-radius: 8px; cursor: pointer;">Close</button>
                            <button id="modal-dismiss-btn" class="btn" style="padding: 10px 20px; font-size: 14px; background: #ef4444; color: white; border-radius: 8px; cursor: pointer; border: none;">Dismiss</button>
                        </div>
                    </div>
                </div>

                <script>
                document.addEventListener('DOMContentLoaded', function() {
                    const bellBtn = document.getElementById('notif-bell-btn');
                    const dropdownMenu = document.getElementById('notif-dropdown-menu');

                    if (bellBtn && dropdownMenu) {
                        bellBtn.addEventListener('click', function(e) {
                            e.stopPropagation();
                            if (dropdownMenu.style.display === 'none' || !dropdownMenu.style.display) {
                                dropdownMenu.style.display = 'block';
                            } else {
                                dropdownMenu.style.display = 'none';
                            }
                        });

                        document.addEventListener('click', function() {
                            dropdownMenu.style.display = 'none';
                        });

                        dropdownMenu.addEventListener('click', function(e) {
                            e.stopPropagation();
                        });
                    }
                });

                function dismissNotif(id) {
                    const formData = new FormData();
                    formData.append('id', id);
                    fetch('<?php echo asset("dismiss_notification.php"); ?>', {
                        method: 'POST',
                        body: formData
                    })
                    .then(r => r.json())
                    .then(data => {
                        if (data.success) {
                            const item = document.getElementById('notif-item-' + id);
                            if (item) item.remove();
                            
                            const badge = document.querySelector('.notif-badge');
                            if (badge) {
                                let count = parseInt(badge.textContent);
                                count--;
                                if (count <= 0) {
                                    badge.remove();
                                    const container = document.getElementById('notif-list-container');
                                    if (container) {
                                        container.innerHTML = '<div style="padding: 15px; text-align: center; color: gray; font-size: 13px;">No new notifications.</div>';
                                    }
                                    const dismissAll = document.querySelector('[onclick="dismissAllNotifs()"]');
                                    if (dismissAll) dismissAll.remove();
                                } else {
                                    badge.textContent = count;
                                }
                            }
                            closeNotifModal();
                        }
                    });
                }

                function dismissAllNotifs() {
                    const formData = new FormData();
                    formData.append('action', 'dismiss_all');
                    fetch('<?php echo asset("dismiss_notification.php"); ?>', {
                        method: 'POST',
                        body: formData
                    })
                    .then(r => r.json())
                    .then(data => {
                        if (data.success) {
                            const container = document.getElementById('notif-list-container');
                            if (container) {
                                container.innerHTML = '<div style="padding: 15px; text-align: center; color: gray; font-size: 13px;">No new notifications.</div>';
                            }
                            const badge = document.querySelector('.notif-badge');
                            if (badge) badge.remove();
                            
                            const dismissAll = document.querySelector('[onclick="dismissAllNotifs()"]');
                            if (dismissAll) dismissAll.remove();
                            
                            closeNotifModal();
                        }
                    });
                }

                function showNotifDetail(notif) {
                    document.getElementById('modal-notif-title').textContent = notif.title;
                    document.getElementById('modal-notif-datetime').textContent = notif.created_at;
                    document.getElementById('modal-notif-order').textContent = notif.order_ref || 'N/A';
                    document.getElementById('modal-notif-message').textContent = notif.message;
                    
                    const dismissBtn = document.getElementById('modal-dismiss-btn');
                    dismissBtn.onclick = function() {
                        dismissNotif(notif.id);
                    };

                    document.getElementById('notif-detail-modal').style.display = 'flex';
                }

                function closeNotifModal() {
                    document.getElementById('notif-detail-modal').style.display = 'none';
                }
                </script>
            </header>
            <main style="padding: 20px;">
                <?php
                // === Flash Message Display ===
                // Source 1: Session-based flash (set_flash/get_flash)
                $flash = get_flash();
                // Source 2: URL query parameter fallback (for production session issues)
                if (!$flash && isset($_GET['msg']) && !empty($_GET['msg'])) {
                    $flash = [
                        'type' => isset($_GET['type']) ? $_GET['type'] : 'success',
                        'message' => htmlspecialchars(htmlspecialchars_decode($_GET['msg']), ENT_QUOTES, 'UTF-8')
                    ];
                }
                ?>
                <?php if ($flash): ?>
                    <div id="flash-banner" style="padding: 16px 20px; margin-bottom: 20px; border-radius: 8px; font-size: 15px; line-height: 1.6; display: flex; align-items: center; gap: 12px; background-color: <?php echo $flash['type'] === 'error' ? '#fee2e2' : '#d1fae5'; ?>; color: <?php echo $flash['type'] === 'error' ? '#991b1b' : '#065f46'; ?>; border: 1px solid <?php echo $flash['type'] === 'error' ? '#fca5a5' : '#6ee7b7'; ?>; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                        <?php if ($flash['type'] === 'success'): ?>
                            <svg style="width: 24px; height: 24px; flex-shrink: 0; fill: #059669;" viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>
                        <?php else: ?>
                            <svg style="width: 24px; height: 24px; flex-shrink: 0; fill: #dc2626;" viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z"/></svg>
                        <?php endif; ?>
                        <span><?php echo $flash['message']; ?></span>
                        <button onclick="document.getElementById('flash-banner').style.display='none'" style="margin-left: auto; background: none; border: none; cursor: pointer; font-size: 20px; color: inherit; padding: 0 4px;">×</button>
                    </div>
                <?php endif; ?>
