<?php
require_once __DIR__ . '/../config.php';
requireSiteUserLogin();

$isLoggedIn = isSiteUserLogged();
$userId = $isLoggedIn ? ($_SESSION['site_user_id'] ?? 0) : 0;
$username = $_SESSION['site_username'] ?? '';
$assignments = $isLoggedIn && $userId > 0 ? getAssignmentsByUser($pdo, $userId) : [];

// 统计各状态数量
$stats = ['total' => 0, 'pending' => 0, 'submitted' => 0, 'approved' => 0, 'returned' => 0];
foreach ($assignments as $asgn) {
    $stats['total']++;
    $rs = $asgn['response_status'] ?? null;
    if ($rs) {
        if (isset($stats[$rs])) $stats[$rs]++;
    } else {
        $stats['pending']++;
    }
}

$settings = getSiteSettings($pdo);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <?php if (!empty($settings['site_icon'])): ?>
    <link rel="icon" type="image/<?php echo pathinfo($settings['site_icon'], PATHINFO_EXTENSION) === 'ico' ? 'x-icon' : pathinfo($settings['site_icon'], PATHINFO_EXTENSION); ?>" href="<?php echo htmlspecialchars(siteBaseUrl() . '/' . $settings['site_icon']); ?>">
    <link rel="shortcut icon" href="<?php echo htmlspecialchars(siteBaseUrl() . '/' . $settings['site_icon']); ?>">
    <?php endif; ?>
    <title>用户中心 - <?php echo htmlspecialchars($settings['site_title']); ?></title>
    <link rel="stylesheet" href="../style.css">
</head>
<body>
    <div class="page-wrap">
        <!-- ==================== Header ==================== -->
        <header class="site-header uc-header">
            <div class="header-inner">
                <div class="header-top">
                    <h1>用户中心</h1>
                    <div class="header-user">
                        <span class="header-user-avatar"><?php echo htmlspecialchars(mb_substr($username, 0, 1)); ?></span>
                        <span class="header-user-name"><?php echo htmlspecialchars($username); ?></span>
                        <a href="<?php echo url('user/logout'); ?>" class="header-logout-btn" title="退出登录">退出</a>
                    </div>
                </div>
                <p class="header-subtitle">欢迎回来，管理您的问卷与记录</p>
            </div>
        </header>

        <!-- ==================== 统计卡片 ==================== -->
        <div class="uc-stats">
            <div class="uc-stat-card uc-stat-total">
                <div class="uc-stat-num"><?php echo $stats['total']; ?></div>
                <div class="uc-stat-label">全部问卷</div>
            </div>
            <div class="uc-stat-card uc-stat-pending">
                <div class="uc-stat-num"><?php echo $stats['pending']; ?></div>
                <div class="uc-stat-label">待填写</div>
            </div>
            <div class="uc-stat-card uc-stat-submitted">
                <div class="uc-stat-num"><?php echo $stats['submitted']; ?></div>
                <div class="uc-stat-label">审核中</div>
            </div>
            <div class="uc-stat-card uc-stat-approved">
                <div class="uc-stat-num"><?php echo $stats['approved']; ?></div>
                <div class="uc-stat-label">已通过</div>
            </div>
        </div>

        <!-- ==================== 问卷列表 ==================== -->
        <?php if (!empty($assignments)): ?>
        <div class="assignment-list">
            <h3 class="assignment-list-title">我的问卷</h3>
            <div class="assignment-table">
                <div class="assignment-table-header">
                    <span class="ath-name">问卷名称</span>
                    <span class="ath-status">状态</span>
                    <span class="ath-action">操作</span>
                </div>
                <?php foreach ($assignments as $asgn): 
                    $asgnResponseStatus = $asgn['response_status'] ?? null;
                    $isQuestionnaireActive = (int)($asgn['questionnaire_is_active'] ?? 0);
                    // 问卷已关闭：无论回答状态如何，都显示“已关闭”
                    if (!$isQuestionnaireActive) {
                        $itemStatusLabel = '已关闭';
                        $itemStatusClass = 'status-closed';
                        $itemMainStatus = 'closed';
                    } elseif ($asgnResponseStatus) {
                        $itemStatusLabel = getResponseStatusLabel($asgnResponseStatus);
                        $itemStatusClass = getResponseStatusClass($asgnResponseStatus);
                        $itemMainStatus = $asgnResponseStatus;
                    } else {
                        $itemStatusLabel = '待填写';
                        $itemStatusClass = 'status-pending';
                        $itemMainStatus = 'pending';
                    }
                    // 确定操作按钮
                    if ($itemMainStatus === 'closed') {
                        $actionHref = '#';
                        $actionLabel = '已关闭';
                        $actionClass = 'assignment-action-closed';
                    } elseif ($itemMainStatus === 'approved') {
                        $actionHref = url('index', ['assignment_id' => $asgn['id']]);
                        $actionLabel = '查看';
                        $actionClass = 'assignment-action-view';
                    } elseif ($itemMainStatus === 'returned') {
                        $actionHref = url('index', ['assignment_id' => $asgn['id']]);
                        $actionLabel = '重新填写';
                        $actionClass = 'assignment-action-edit';
                    } elseif ($itemMainStatus === 'submitted' || $itemMainStatus === 'reviewing') {
                        $actionHref = url('index', ['assignment_id' => $asgn['id']]);
                        $actionLabel = '查看/修改';
                        $actionClass = 'assignment-action-edit';
                    } else {
                        $actionHref = url('index', ['assignment_id' => $asgn['id']]);
                        $actionLabel = '去填写';
                        $actionClass = 'assignment-action-go';
                    }
                ?>
                <div class="assignment-row">
                    <div class="assignment-cell assignment-cell-name">
                        <span class="assignment-name-text"><?php echo htmlspecialchars($asgn['questionnaire_title']); ?></span>
                    </div>
                    <div class="assignment-cell assignment-cell-status">
                        <span class="status-badge <?php echo $itemStatusClass; ?>"><?php echo htmlspecialchars($itemStatusLabel); ?></span>
                    </div>
                    <div class="assignment-cell assignment-cell-action">
                        <a href="<?php echo $actionHref; ?>" class="assignment-action-btn <?php echo $actionClass; ?>"><?php echo $actionLabel; ?></a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php else: ?>
        <div class="uc-empty">
            <div class="uc-empty-icon">
                <svg width="48" height="48" viewBox="0 0 48 48" fill="none"><rect x="12" y="14" width="24" height="20" rx="2" stroke="#cbd5e1" stroke-width="2"/><path d="M16 14V10a8 8 0 0116 0v4" stroke="#cbd5e1" stroke-width="2" stroke-linecap="round"/></svg>
            </div>
            <p class="uc-empty-title">暂无分配的问卷</p>
            <p class="uc-empty-desc">管理员尚未为您分配问卷，如有需要请联系管理员</p>
        </div>
        <?php endif; ?>

        <!-- ==================== 底部导航 ==================== -->
        <div class="uc-bottom-nav">
            <a href="<?php echo url('index'); ?>" class="uc-nav-btn">返回问卷首页</a>
            <a href="<?php echo url('user/logout'); ?>" class="uc-nav-btn uc-nav-logout">退出登录</a>
        </div>

        <footer class="site-footer">
            <p><?php echo htmlspecialchars($settings['copyright']); ?></p>
            <?php if (!empty($settings['footer_record'])): ?>
                <p><?php echo htmlspecialchars($settings['footer_record']); ?></p>
            <?php endif; ?>
        </footer>
    </div>
</body>
</html>
