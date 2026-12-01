<?php
// Top bar + menu for the newsletter-only login (Nl_access::isNewsletterOnly). Shows the newsletter and nothing
// else of the CRM: no CRM header, menu, dashboard or logout link. Leaves <div id="layoutSidenav"> open, like
// admininclude/header + admin_nav do for team logins (top.php continues with layoutSidenav_content).
$active = $active ?? '';
$links = [
    ['dashboard', 'Dashboard', 'newsletter/dashboard', 'tachometer-alt'],
    ['campaigns', 'Newsletters', 'newsletter/campaigns', 'paper-plane'],
    ['reports', 'Reports', 'newsletter/reports', 'chart-bar'],
    ['contacts', 'Contacts', 'newsletter/contacts', 'users'],
    ['groups', 'Lists', 'newsletter/groups', 'list'],
    ['imports', 'Upload Emails', 'newsletter/imports', 'file-upload'],
    ['history', 'Upload Reports', 'newsletter/imports/history', 'file-alt'],
    ['syncauto', 'Automatic Sync', 'newsletter/sync/auto', 'sync-alt'],
];
$name = trim((string) session()->get('firstname'));
$initial = strtoupper(substr($name, 0, 1)) ?: 'N';
?>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
    .sb-topnav.navbar { background: #111827 !important; box-shadow: 0 2px 8px rgba(0,0,0,.25); padding: 0 16px; height: 60px; font-family: 'Poppins', sans-serif; }
    .sb-topnav .navbar-brand { color: #fff !important; font-weight: 700; font-size: 1.05rem; display: flex; align-items: center; gap: 10px; }
    .nlo-logo { width: 34px; height: 34px; border-radius: 50%; background: #fff; display: flex; align-items: center; justify-content: center; overflow: hidden; }
    .nlo-logo img { width: 24px; height: 24px; object-fit: contain; }
    #sidebarToggle { color: #fff !important; background: none; border: none; font-size: 1.2rem; }
    .nlo-user { display: flex; align-items: center; gap: 10px; color: #fff; font-size: 14px; font-weight: 500; }
    .nlo-av { width: 32px; height: 32px; border-radius: 50%; background: #4CAF50; color: #fff; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; }
    .nlo-out { color: #9CA3AF !important; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; padding: 6px 10px; border-radius: 8px; }
    .nlo-out:hover { color: #fff !important; background: rgba(255,255,255,.08); text-decoration: none; }
    /* same look as the CRM sidebar (admininclude/header.php) */
    #layoutSidenav_nav .sb-sidenav { background: #111827 !important; border-right: none; box-shadow: 2px 0 8px rgba(0,0,0,.2); font-family: 'Poppins', sans-serif; }
    .sb-sidenav-menu-heading { color: #6B7280 !important; font-size: 10px !important; letter-spacing: 2px !important; font-weight: 700 !important; padding: 18px 20px 6px !important; }
    .sb-sidenav-dark .sb-sidenav-menu .nav-link { color: #9CA3AF !important; font-size: 13px; font-weight: 500; border-radius: 8px; margin: 2px 10px; padding: 10px 14px; display: flex; align-items: center; gap: 10px; }
    .sb-sidenav-dark .sb-sidenav-menu .nav-link:hover { background: rgba(255,255,255,.06) !important; color: #fff !important; }
    .sb-sidenav-dark .sb-sidenav-menu .nav-link.nlo-on { background: #4CAF50 !important; color: #fff !important; }
    .sb-sidenav-dark .sb-sidenav-menu .nav-link.nlo-on .sb-nav-link-icon { color: #fff; }
    .sb-nav-link-icon { font-size: 14px; }
    #layoutSidenav #layoutSidenav_nav { transform: translateX(-225px) !important; }
    #layoutSidenav #layoutSidenav_content { margin-left: -225px !important; }
    .sb-sidenav-toggled #layoutSidenav #layoutSidenav_nav { transform: translateX(0) !important; }
    .sb-sidenav-toggled #layoutSidenav #layoutSidenav_content { margin-left: 0 !important; }
    @media (min-width: 992px) {
        #sidebarToggle { display: none !important; }
        .sb-sidenav-toggled #sidebarToggle { display: inline-block !important; }
        #layoutSidenav #layoutSidenav_nav { transform: translateX(0) !important; }
        #layoutSidenav #layoutSidenav_content { margin-left: 0 !important; }
    }
    @media (max-width: 576px) { .nlo-name { display: none; } }
    @media (max-width: 420px) { .sb-topnav .navbar-brand .nlo-txt { display: none; } .nlo-out { padding: 6px; } .sb-topnav.navbar { padding: 0 8px; } }
</style>
<nav class="sb-topnav navbar navbar-expand navbar-dark">
    <button class="btn btn-link btn-sm" id="sidebarToggle"><i class="fas fa-bars"></i></button>
    <a class="navbar-brand" href="<?php echo base_url('newsletter/dashboard'); ?>" style="margin-left:6px;">
        <span class="nlo-logo"><img src="<?php echo base_url(); ?>/public/assets_client/img/sia_icon.png" alt=""></span>
        <span class="nlo-txt">Send Newsletter</span>
    </a>
    <div class="ml-auto nlo-user">
        <span class="nlo-name"><?php echo esc($name !== '' ? 'Welcome ' . $name : 'Welcome'); ?></span>
        <span class="nlo-av"><?php echo esc($initial); ?></span>
        <a class="nlo-out" href="<?php echo base_url('newsletter/logout'); ?>"><i class="fas fa-sign-out-alt" style="color:#FF4D5A;"></i> Logout</a>
    </div>
</nav>
<div id="layoutSidenav">
    <div id="layoutSidenav_nav">
        <nav class="sb-sidenav accordion sb-sidenav-dark" id="sidenavAccordion">
            <div class="sb-sidenav-menu">
                <div class="nav">
                    <div class="sb-sidenav-menu-heading">Send Newsletter</div>
                    <?php foreach ($links as $l):
                        $on = $active === $l[0] || ($l[0] === 'contacts' && $active === 'sync'); ?>
                        <a class="nav-link<?php echo $on ? ' nlo-on' : ''; ?>" href="<?php echo base_url($l[2]); ?>">
                            <div class="sb-nav-link-icon"><i class="fas fa-<?php echo $l[3]; ?>"></i></div><?php echo esc($l[1]); ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
        </nav>
    </div>
