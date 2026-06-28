<?php
/**
 * 管理员密码修复工具
 * 访问此页面自动重置 admin 密码为 admin123
 * 修复完成后请立即删除此文件！
 */
require_once __DIR__ . '/config.php';

$username = 'admin';
$password = 'admin123';
$hash = password_hash($password, PASSWORD_DEFAULT);

// 检查是否存在 admin 用户
$stmt = $pdo->prepare('SELECT id FROM admin_users WHERE username = ? LIMIT 1');
$stmt->execute([$username]);
$existing = $stmt->fetch();

if ($existing) {
    $stmt = $pdo->prepare('UPDATE admin_users SET password_hash = ? WHERE username = ?');
    $stmt->execute([$hash, $username]);
    $msg = '管理员密码已重置为：<strong>admin123</strong>';
} else {
    $stmt = $pdo->prepare('INSERT INTO admin_users (username, password_hash) VALUES (?, ?)');
    $stmt->execute([$username, $hash]);
    $msg = '管理员账号已创建：<strong>admin / admin123</strong>';
}

echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>密码修复</title><link rel="stylesheet" href="../style.css"></head><body><div class="admin-wrap"><div class="form-page" style="text-align:center;padding:60px 20px;"><div class="success-icon">&#10003;</div><h2>修复完成</h2><p style="margin-top:16px;font-size:16px;">' . $msg . '</p><p style="margin-top:20px;color:#e53935;">请立即删除此文件以保障安全！</p><a href="admin_login.php" class="submit-btn" style="display:inline-block;text-decoration:none;margin-top:20px;">前往登录</a></div></div></body></html>';
