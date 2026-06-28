<?php
require_once __DIR__ . '/config.php';
requireAdmin();

$error = '';
$success = '';

// 新增用户
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_user'])) {
    csrfCheck();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($username === '' || $password === '') {
        $error = '用户名和密码不能为空';
    } elseif (createSiteUser($pdo, $username, $password)) {
        $success = '用户 ' . htmlspecialchars($username) . ' 创建成功';
    } else {
        $error = '用户名已存在';
    }
}

// 删除用户
if (isset($_GET['delete'])) {
    deleteSiteUser($pdo, (int)$_GET['delete']);
    header('Location: admin_users.php');
    exit;
}

$users = getSiteUsers($pdo);

$pageTitle = '用户管理';
$pageSubtitle = '管理前台登录用户';
$currentPage = 'users';
require __DIR__ . '/sidebar.php';
?>

<?php if ($error): ?><div class="error-msg"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
<?php if ($success): ?><div class="success-msg"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>

<div class="dashboard-grid">
    <div class="dashboard-col-left">
        <div class="dashboard-card">
            <div class="card-header"><h3>新增前台用户</h3></div>
            <div class="card-body">
                <form method="post">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="add_user" value="1">
                    <div class="form-group">
                        <label class="form-label">用户名</label>
                        <input type="text" name="username" class="form-input" required placeholder="请输入用户名">
                    </div>
                    <div class="form-group">
                        <label class="form-label">密码</label>
                        <input type="password" name="password" class="form-input" required placeholder="请输入密码">
                    </div>
                    <button type="submit" class="submit-btn" style="flex:none;padding:10px 28px;">创建用户</button>
                </form>
            </div>
        </div>
    </div>
    <div class="dashboard-col-right">
        <div class="dashboard-card">
            <div class="card-header"><h3>用户列表 <span class="badge">共 <?php echo count($users); ?> 人</span></h3></div>
            <div class="card-body" style="padding:0;">
                <div class="table-wrap" style="border-radius:0;box-shadow:none;">
                    <table>
                        <thead>
                            <tr><th>ID</th><th>用户名</th><th>创建时间</th><th>操作</th></tr>
                        </thead>
                        <tbody>
                            <?php if (empty($users)): ?>
                                <tr><td colspan="4" style="text-align:center;padding:24px;color:#999;">暂无用户</td></tr>
                            <?php else: ?>
                                <?php foreach ($users as $u): ?>
                                    <tr>
                                        <td><?php echo $u['id']; ?></td>
                                        <td><strong><?php echo htmlspecialchars($u['username']); ?></strong></td>
                                        <td><?php echo $u['created_at']; ?></td>
                                        <td class="action-btns">
                                            <a href="admin_users.php?delete=<?php echo $u['id']; ?>" class="btn-del" onclick="return confirm('确定删除？')">删除</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/sidebar_close.php'; ?>
