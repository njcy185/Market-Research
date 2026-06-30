<?php
/**
 * 管理后台侧边栏 + 页面头部
 * 使用前设置：$pageTitle（必填）、$pageSubtitle（可选）、$currentPage（可选，高亮菜单）
 */
$currentPage = $currentPage ?? '';
$pageTitle = $pageTitle ?? '管理后台';

$menuItems = [
    'dashboard'      => ['name' => '仪表盘',   'icon' => '📊', 'url' => url('admin/index')],
    'questionnaires' => ['name' => '问卷管理', 'icon' => '📋', 'url' => url('admin/questionnaires')],
    'analysis'       => ['name' => '问卷审核', 'icon' => '🔍', 'url' => url('admin/admin_analysis')],
    'users'          => ['name' => '用户管理', 'icon' => '👤', 'url' => url('admin/admin_users')],
    'charts'         => ['name' => '数据分析', 'icon' => '📈', 'url' => url('admin/admin_charts')],
    'settings'       => ['name' => '网站设置', 'icon' => '⚙️', 'url' => url('admin/admin_site_settings')],
];
?><!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1.0">
    <?php
    $adminSiteSettings = getSiteSettings($pdo);
    if (!empty($adminSiteSettings['site_icon'])): ?>
    <link rel="icon" type="image/<?php echo pathinfo($adminSiteSettings['site_icon'], PATHINFO_EXTENSION) === 'ico' ? 'x-icon' : pathinfo($adminSiteSettings['site_icon'], PATHINFO_EXTENSION); ?>" href="<?php echo htmlspecialchars(siteBaseUrl() . '/' . $adminSiteSettings['site_icon']); ?>">
    <link rel="shortcut icon" href="<?php echo htmlspecialchars(siteBaseUrl() . '/' . $adminSiteSettings['site_icon']); ?>">
    <?php endif; ?>
    <title><?php echo htmlspecialchars($pageTitle); ?> - 管理后台</title>
    <link rel="stylesheet" href="../style.css">
</head>
<body>

<aside class="admin-sidebar">
    <div class="sidebar-brand">
        <div class="sidebar-logo">📋</div>
        <div class="sidebar-title">
            <h2>市场调研</h2>
            <span>管理后台</span>
        </div>
    </div>

    <nav class="sidebar-nav">
        <?php foreach ($menuItems as $key => $item):
            $activeClass = ($currentPage === $key) ? 'active' : '';
        ?>
            <a href="<?php echo $item['url']; ?>" class="sidebar-nav-item <?php echo $activeClass; ?>"
               title="<?php echo $item['name']; ?>">
                <span class="nav-icon"><?php echo $item['icon']; ?></span>
                <span class="nav-text"><?php echo $item['name']; ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-footer">
        <div class="sidebar-user">
            <span class="user-avatar">A</span>
            <span class="user-name">管理员</span>
        </div>
        <a href="admin_logout.php" class="sidebar-logout" title="退出登录">退出</a>
    </div>
</aside>

<div class="admin-main">
    <header class="admin-header">
        <h1><?php echo htmlspecialchars($pageTitle); ?></h1>
        <?php if (!empty($pageSubtitle)): ?>
            <p><?php echo htmlspecialchars($pageSubtitle); ?></p>
        <?php endif; ?>
    </header>
    <div class="admin-content">
