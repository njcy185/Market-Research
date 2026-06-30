<?php
require_once __DIR__ . '/../config.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = '请输入用户名和密码';
    } elseif (verifySiteUser($pdo, $username, $password)) {
        session_regenerate_id(true);
        $_SESSION['site_user_logged'] = true;
        $_SESSION['site_username'] = $username;
        $user = getSiteUserByUsername($pdo, $username);
        $_SESSION['site_user_id'] = $user ? $user['id'] : 0;
        redirect('user/index');
    } else {
        $error = '用户名或密码错误';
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
    <title>登录 - <?php echo htmlspecialchars($settings['site_title']); ?></title>
    <link rel="stylesheet" href="../style.css">
</head>
<body class="login-page-body">
    <!-- 背景装饰 -->
    <div class="login-bg-decor">
        <div class="login-bg-circle login-bg-circle-1"></div>
        <div class="login-bg-circle login-bg-circle-2"></div>
        <div class="login-bg-circle login-bg-circle-3"></div>
    </div>

    <div class="login-page-wrap">
        <div class="login-logo-area">
            <div class="login-logo-icon">
                <svg viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <rect width="40" height="40" rx="10" fill="url(#logoGrad)"/>
                    <path d="M12 20h4v8h-4zM18 15h4v13h-4zM24 10h4v18h-4z" fill="#fff" opacity="0.9"/>
                    <defs><linearGradient id="logoGrad" x1="0" y1="0" x2="40" y2="40"><stop stop-color="#1a73e8"/><stop offset="1" stop-color="#1557b0"/></linearGradient></defs>
                </svg>
            </div>
            <h1 class="login-site-title"><?php echo htmlspecialchars($settings['site_title']); ?></h1>
            <p class="login-site-subtitle">请登录后填写问卷</p>
        </div>

        <div class="login-card">
            <?php if ($error): ?>
                <div class="login-error">
                    <span class="login-error-icon">!</span>
                    <span><?php echo htmlspecialchars($error); ?></span>
                </div>
            <?php endif; ?>

            <form method="post" class="login-form" autocomplete="off">
                <div class="login-field">
                    <label class="login-label" for="username">
                        <svg width="16" height="16" viewBox="0 0 16 16" fill="none"><path d="M8 8a3 3 0 100-6 3 3 0 000 6zm-5 6a5 5 0 0110 0H3z" fill="currentColor"/></svg>
                        用户名
                    </label>
                    <input type="text" id="username" name="username" class="login-input"
                           required placeholder="请输入用户名" autofocus>
                </div>

                <div class="login-field">
                    <label class="login-label" for="password">
                        <svg width="16" height="16" viewBox="0 0 16 16" fill="none"><rect x="3" y="7" width="10" height="7" rx="1" stroke="currentColor" stroke-width="1.5"/><path d="M5 7V5a3 3 0 016 0v2" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
                        密码
                    </label>
                    <input type="password" id="password" name="password" class="login-input"
                           required placeholder="请输入密码">
                </div>

                <button type="submit" class="login-submit-btn">
                    登 录
                    <svg width="18" height="18" viewBox="0 0 18 18" fill="none"><path d="M7 5l4 4-4 4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
            </form>
        </div>

        <footer class="login-footer">
            <?php if (!empty($settings['copyright'])): ?>
                <p><?php echo htmlspecialchars($settings['copyright']); ?></p>
            <?php endif; ?>
            <?php if (!empty($settings['footer_record'])): ?>
                <p><?php echo htmlspecialchars($settings['footer_record']); ?></p>
            <?php endif; ?>
        </footer>
    </div>
</body>
</html>
