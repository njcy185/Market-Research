<?php
require_once __DIR__ . '/config.php';
requireAdmin();

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $data = [
        'site_title'    => trim($_POST['site_title'] ?? ''),
        'footer_record' => trim($_POST['footer_record'] ?? ''),
        'copyright'     => trim($_POST['copyright'] ?? ''),
    ];
    saveSiteSettings($pdo, $data);
    $success = '设置已保存';
}

$settings = getSiteSettings($pdo);

$pageTitle = '网站设置';
$pageSubtitle = '配置网站基本信息和展示内容';
$currentPage = 'settings';
require __DIR__ . '/sidebar.php';
?>

<?php if ($error): ?><div class="error-msg"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
<?php if ($success): ?><div class="success-msg"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>

<div class="dashboard-card" style="max-width:640px;">
    <div class="card-header"><h3>基本信息</h3></div>
    <div class="card-body">
        <form method="post">
            <?php echo csrfField(); ?>
            <div class="form-group">
                <label class="form-label">网站标题</label>
                <input type="text" name="site_title" value="<?php echo htmlspecialchars($settings['site_title']); ?>" class="form-input" required>
            </div>
            <div class="form-group">
                <label class="form-label">备案信息</label>
                <input type="text" name="footer_record" value="<?php echo htmlspecialchars($settings['footer_record']); ?>" class="form-input" placeholder="如：京ICP备xxxxxxxx号">
            </div>
            <div class="form-group">
                <label class="form-label">版权信息</label>
                <input type="text" name="copyright" value="<?php echo htmlspecialchars($settings['copyright']); ?>" class="form-input" placeholder="如：© 2026 公司名称">
            </div>
            <button type="submit" class="submit-btn" style="flex:none;padding:10px 28px;">保存设置</button>
        </form>
    </div>
</div>

<?php require __DIR__ . '/sidebar_close.php'; ?>
