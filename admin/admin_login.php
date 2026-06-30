<?php
require_once __DIR__ . '/config.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = '请输入用户名和密码';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM admin_users WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin_logged'] = true;
            $_SESSION['admin_username'] = $username;
            redirect('admin/index');
        } else {
            $error = '用户名或密码错误';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php
    $loginSettings = getSiteSettings($pdo);
    if (!empty($loginSettings['site_icon'])): ?>
    <link rel="icon" type="image/<?php echo pathinfo($loginSettings['site_icon'], PATHINFO_EXTENSION) === 'ico' ? 'x-icon' : pathinfo($loginSettings['site_icon'], PATHINFO_EXTENSION); ?>" href="<?php echo htmlspecialchars(siteBaseUrl() . '/' . $loginSettings['site_icon']); ?>">
    <link rel="shortcut icon" href="<?php echo htmlspecialchars(siteBaseUrl() . '/' . $loginSettings['site_icon']); ?>">
    <?php endif; ?>
    <title>管理员登录</title>
    <link rel="stylesheet" href="../style.css">
</head>
<body>
    <div class="page-wrap">
        <div class="login-box">
            <h1>管理后台</h1>
            <h2>请登录管理员账号</h2>
            <?php if ($error): ?>
                <div class="error-msg"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            <form method="post" class="login-form">
                <div class="form-group">
                    <label class="form-label" for="username">用户名</label>
                    <input type="text" id="username" name="username" class="form-input" required placeholder="请输入用户名">
                </div>
                <div class="form-group">
                    <label class="form-label" for="password">密码</label>
                    <input type="password" id="password" name="password" class="form-input" required placeholder="请输入密码">
                </div>
                <div class="form-actions">
                    <button type="submit" class="submit-btn">登 录</button>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
