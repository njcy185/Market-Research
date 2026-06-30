<?php
require_once __DIR__ . '/config.php';
requireAdmin();

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();

    // 文件上传处理
    $uploadDir = PROJECT_ROOT . '/uploads/site';
    if (!is_dir($uploadDir)) { mkdir($uploadDir, 0755, true); }

    // 获取当前设置（用于保留未上传的旧值）
    $currentSettings = getSiteSettings($pdo);

    $data = [
        'site_title'       => trim($_POST['site_title'] ?? ''),
        'site_description' => trim($_POST['site_description'] ?? ''),
        'footer_record'    => trim($_POST['footer_record'] ?? ''),
        'copyright'        => trim($_POST['copyright'] ?? ''),
        'closed_message'   => trim($_POST['closed_message'] ?? ''),
        'site_logo'        => $currentSettings['site_logo'] ?? '',
        'site_icon'        => $currentSettings['site_icon'] ?? '',
    ];

    // 处理 Logo 上传
    if (!empty($_FILES['site_logo_file']['name']) && $_FILES['site_logo_file']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['site_logo_file']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'];
        if (in_array($ext, $allowed) && $_FILES['site_logo_file']['size'] <= 2 * 1024 * 1024) {
            $newName = 'logo_' . date('YmdHis') . '.' . $ext;
            $dest = $uploadDir . '/' . $newName;
            if (move_uploaded_file($_FILES['site_logo_file']['tmp_name'], $dest)) {
                // 删除旧 logo
                if (!empty($currentSettings['site_logo'])) {
                    $oldPath = PROJECT_ROOT . '/' . ltrim($currentSettings['site_logo'], '/');
                    if (file_exists($oldPath)) @unlink($oldPath);
                }
                $data['site_logo'] = 'uploads/site/' . $newName;
            }
        } elseif (!in_array($ext, $allowed)) {
            $error = 'Logo 格式不支持，允许：JPG、PNG、GIF、WebP、SVG';
        } else {
            $error = 'Logo 文件大小不能超过 2MB';
        }
    }
    if (isset($_POST['remove_logo']) && $_POST['remove_logo'] === '1') {
        if (!empty($currentSettings['site_logo'])) {
            $oldPath = PROJECT_ROOT . '/' . ltrim($currentSettings['site_logo'], '/');
            if (file_exists($oldPath)) @unlink($oldPath);
        }
        $data['site_logo'] = '';
    }

    // 处理 Icon 上传
    if (!empty($_FILES['site_icon_file']['name']) && $_FILES['site_icon_file']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['site_icon_file']['name'], PATHINFO_EXTENSION));
        $allowed = ['ico', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'svg'];
        if (in_array($ext, $allowed) && $_FILES['site_icon_file']['size'] <= 1 * 1024 * 1024) {
            $newName = 'favicon_' . date('YmdHis') . '.' . $ext;
            $dest = $uploadDir . '/' . $newName;
            if (move_uploaded_file($_FILES['site_icon_file']['tmp_name'], $dest)) {
                if (!empty($currentSettings['site_icon'])) {
                    $oldPath = PROJECT_ROOT . '/' . ltrim($currentSettings['site_icon'], '/');
                    if (file_exists($oldPath)) @unlink($oldPath);
                }
                $data['site_icon'] = 'uploads/site/' . $newName;
            }
        } elseif (!in_array($ext, $allowed)) {
            $error = 'Icon 格式不支持，允许：ICO、PNG、JPG、GIF、WebP、SVG';
        } else {
            $error = 'Icon 文件大小不能超过 1MB';
        }
    }
    if (isset($_POST['remove_icon']) && $_POST['remove_icon'] === '1') {
        if (!empty($currentSettings['site_icon'])) {
            $oldPath = PROJECT_ROOT . '/' . ltrim($currentSettings['site_icon'], '/');
            if (file_exists($oldPath)) @unlink($oldPath);
        }
        $data['site_icon'] = '';
    }

    if (!$error) {
        saveSiteSettings($pdo, $data);
        $success = '设置已保存';
    }
}

$settings = getSiteSettings($pdo);

$pageTitle = '网站设置';
$pageSubtitle = '配置网站基本信息和展示内容';
$currentPage = 'settings';
require __DIR__ . '/sidebar.php';
?>

<?php if ($error): ?><div class="error-msg"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
<?php if ($success): ?><div class="success-msg"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>

<div class="dashboard-grid">
    <div class="dashboard-col-left">

        <!-- 基本信息 -->
        <div class="dashboard-card">
            <div class="card-header"><h3>🌐 网站信息</h3></div>
            <div class="card-body">
                <form method="post" id="settingsForm" enctype="multipart/form-data">
                    <?php echo csrfField(); ?>
                    <div class="form-group">
                        <label class="form-label">网站标题 <span class="required-mark">*</span></label>
                        <input type="text" name="site_title" value="<?php echo htmlspecialchars($settings['site_title']); ?>" class="form-input" required placeholder="显示在浏览器标签页">
                    </div>
                    <div class="form-group">
                        <label class="form-label">网站描述</label>
                        <input type="text" name="site_description" value="<?php echo htmlspecialchars($settings['site_description'] ?? ''); ?>" class="form-input" placeholder="SEO 描述，用于搜索引擎">
                    </div>
                    <div class="form-group">
                        <label class="form-label">网站 Logo</label>
                        <div class="logo-upload-row">
                            <div class="logo-preview-box" id="logoPreviewBox">
                                <?php if (!empty($settings['site_logo'])): ?>
                                <img src="<?php echo htmlspecialchars(siteBaseUrl() . '/' . $settings['site_logo']); ?>" alt="Logo 预览" class="logo-preview-img" id="logoPreviewImg">
                                <?php else: ?>
                                <div class="logo-placeholder" id="logoPlaceholder">
                                    <span class="logo-placeholder-icon">🖼️</span>
                                    <span class="logo-placeholder-text">暂无 Logo</span>
                                </div>
                                <?php endif; ?>
                            </div>
                            <div class="logo-upload-actions">
                                <label class="logo-upload-btn">
                                    📁 <?php echo !empty($settings['site_logo']) ? '更换 Logo' : '上传 Logo'; ?>
                                    <input type="file" name="site_logo_file" accept="image/*" class="logo-file-input" id="logoFileInput" style="display:none;">
                                </label>
                                <?php if (!empty($settings['site_logo'])): ?>
                                <button type="button" class="logo-remove-btn" id="logoRemoveBtn" title="删除 Logo">🗑️ 删除</button>
                                <input type="hidden" name="remove_logo" id="removeLogoFlag" value="0">
                                <?php endif; ?>
                                <span class="logo-upload-hint">建议尺寸 200×60 px，支持 JPG/PNG/GIF/WebP/SVG，≤ 2MB</span>
                            </div>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">网站图标（Favicon）</label>
                        <div class="logo-upload-row">
                            <div class="logo-preview-box logo-preview-box-icon" id="iconPreviewBox">
                                <?php if (!empty($settings['site_icon'])): ?>
                                <img src="<?php echo htmlspecialchars(siteBaseUrl() . '/' . $settings['site_icon']); ?>" alt="Icon 预览" class="logo-preview-img" id="iconPreviewImg">
                                <?php else: ?>
                                <div class="logo-placeholder" id="iconPlaceholder">
                                    <span class="logo-placeholder-icon">⭐</span>
                                    <span class="logo-placeholder-text">暂无图标</span>
                                </div>
                                <?php endif; ?>
                            </div>
                            <div class="logo-upload-actions">
                                <label class="logo-upload-btn">
                                    📁 <?php echo !empty($settings['site_icon']) ? '更换图标' : '上传图标'; ?>
                                    <input type="file" name="site_icon_file" accept="image/*,.ico" class="logo-file-input" id="iconFileInput" style="display:none;">
                                </label>
                                <?php if (!empty($settings['site_icon'])): ?>
                                <button type="button" class="logo-remove-btn" id="iconRemoveBtn" title="删除图标">🗑️ 删除</button>
                                <input type="hidden" name="remove_icon" id="removeIconFlag" value="0">
                                <?php endif; ?>
                                <span class="logo-upload-hint">建议 32×32 px，支持 ICO/PNG/JPG/SVG，≤ 1MB</span>
                            </div>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">版权信息</label>
                        <input type="text" name="copyright" value="<?php echo htmlspecialchars($settings['copyright']); ?>" class="form-input" placeholder="如：© 2026 版权所有">
                    </div>
                    <div class="form-group">
                        <label class="form-label">备案号</label>
                        <input type="text" name="footer_record" value="<?php echo htmlspecialchars($settings['footer_record']); ?>" class="form-input" placeholder="如：京ICP备xxxxxxxx号">
                    </div>
                    <button type="submit" class="submit-btn" style="flex:none;padding:10px 28px;">💾 保存设置</button>
                </form>
            </div>
        </div>

        <!-- 系统消息 -->
        <div class="dashboard-card">
            <div class="card-header">
                <h3>📢 系统消息</h3>
                <span class="sys-message-badge" id="msgPreviewBadge">预览</span>
            </div>
            <div class="card-body">
                <div class="sys-message-intro">
                    <p>配置系统在不同场景下向前台用户展示的提示消息。支持纯文本格式，将在对应页面中醒目展示。</p>
                </div>
                <div class="sys-message-form">
                    <div class="sys-message-item">
                        <div class="sys-msg-header">
                            <span class="sys-msg-icon">🚫</span>
                            <span class="sys-msg-label">问卷关闭提示语</span>
                            <span class="sys-msg-scene">场景：问卷被管理员停用时，用户访问前端页面显示</span>
                        </div>
                        <textarea name="closed_message" class="sys-msg-textarea" rows="4"
                            placeholder="请输入问卷关闭时的提示消息，例如：该问卷已被管理员关闭，暂时无法填写。如有疑问请联系管理员。"
                            data-preview="msgPreviewClosed"><?php echo htmlspecialchars($settings['closed_message'] ?? ''); ?></textarea>
                        <div class="sys-msg-preview" id="msgPreviewClosed" style="display:none;">
                            <div class="sys-msg-preview-card">
                                <div class="sys-msg-preview-inner">
                                    <div class="msg-preview-icon">🚫</div>
                                    <div class="msg-preview-body">
                                        <h4>问卷已关闭</h4>
                                        <p class="msg-preview-text"></p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="sys-msg-hint">
                            <span>💡 留空则使用默认提示语："该问卷已被管理员关闭，暂时无法填写。如有疑问请联系管理员。"</span>
                        </div>
                    </div>
                </div>
                <button type="submit" form="settingsForm" class="submit-btn" style="flex:none;padding:10px 28px;margin-top:8px;">💾 保存系统消息</button>
            </div>
        </div>

    </div>
    <div class="dashboard-col-right">

        <!-- 系统信息 -->
        <div class="dashboard-card">
            <div class="card-header">
                <h3>📊 系统信息</h3>
                <span class="sys-header-actions">
                    <button class="sys-expand-all-btn" onclick="toggleAllSysSections()" title="展开/折叠全部">↕ 全部展开</button>
                </span>
            </div>
            <div class="card-body">
                <?php
                // 组件检查清单
                $sysChecks = [];

                // 运行环境
                $phpVer = phpversion();
                $sysChecks[] = ['category' => '运行环境', 'icon' => '⚙️', 'name' => 'PHP 版本', 'value' => $phpVer, 'ok' => version_compare($phpVer, '7.4', '>='), 'hint' => '≥ 7.4'];
                $serverSoftware = $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown';
                // 提取友好的服务器名称
                if (stripos($serverSoftware, 'Apache') !== false) $serverName = 'Apache';
                elseif (stripos($serverSoftware, 'nginx') !== false) $serverName = 'Nginx';
                elseif (stripos($serverSoftware, 'IIS') !== false) $serverName = 'IIS';
                elseif (stripos($serverSoftware, 'LiteSpeed') !== false) $serverName = 'LiteSpeed';
                else $serverName = $serverSoftware;
                $sysChecks[] = ['category' => '运行环境', 'icon' => '⚙️', 'name' => 'Web 服务器', 'value' => $serverName, 'ok' => true, 'hint' => ''];

                // 会话
                $sessionOk = session_status() === PHP_SESSION_ACTIVE;
                $sysChecks[] = ['category' => '核心组件', 'icon' => '🔐', 'name' => 'Session', 'value' => $sessionOk ? '正常' : '异常', 'ok' => $sessionOk, 'hint' => '用户登录会话'];

                // 数据库
                $pdoMysqlOk = extension_loaded('pdo_mysql');
                $sysChecks[] = ['category' => '数据库', 'icon' => '🗄️', 'name' => 'PDO MySQL', 'value' => $pdoMysqlOk ? '已安装' : '未安装', 'ok' => $pdoMysqlOk, 'hint' => '数据库驱动'];

                // 核心扩展
                $jsonOk = extension_loaded('json');
                $sysChecks[] = ['category' => '核心组件', 'icon' => '🔐', 'name' => 'JSON', 'value' => $jsonOk ? '已安装' : '未安装', 'ok' => $jsonOk, 'hint' => '数据序列化'];

                $mbstringOk = extension_loaded('mbstring');
                $sysChecks[] = ['category' => '核心组件', 'icon' => '🔐', 'name' => 'MBString', 'value' => $mbstringOk ? '已安装' : '未安装', 'ok' => $mbstringOk, 'hint' => '中文字符处理'];

                $opensslOk = extension_loaded('openssl');
                $sysChecks[] = ['category' => '核心组件', 'icon' => '🔐', 'name' => 'OpenSSL', 'value' => $opensslOk ? '已安装' : '未安装', 'ok' => $opensslOk, 'hint' => '安全加密/CSRF'];

                $fileinfoOk = extension_loaded('fileinfo');
                $sysChecks[] = ['category' => '核心组件', 'icon' => '🔐', 'name' => 'FileInfo', 'value' => $fileinfoOk ? '已安装' : '未安装', 'ok' => $fileinfoOk, 'hint' => '文件类型检测'];

                // 图片处理
                $gdOk = function_exists('imagecreatetruecolor');
                $gdJpegOk = function_exists('imagecreatefromjpeg');
                $gdPngOk = function_exists('imagecreatefrompng');
                $gdWebpOk = function_exists('imagecreatefromwebp');
                $gdDetails = [];
                if ($gdOk && $gdJpegOk) $gdDetails[] = 'JPEG';
                if ($gdOk && $gdPngOk) $gdDetails[] = 'PNG';
                if ($gdOk && $gdWebpOk) $gdDetails[] = 'WebP';
                $sysChecks[] = ['category' => '图片处理', 'icon' => '🖼️', 'name' => 'GD 扩展', 'value' => $gdOk ? implode(', ', $gdDetails) : '未安装', 'ok' => $gdOk, 'hint' => '签名/缩略图生成'];

                // 导出功能
                $zipOk = class_exists('ZipArchive');
                $sysChecks[] = ['category' => '导出功能', 'icon' => '📦', 'name' => 'ZipArchive', 'value' => $zipOk ? '已安装' : '未安装', 'ok' => $zipOk, 'hint' => '附件/Excel 打包导出'];

                // PDF 字体
                $fontPaths = [
                    PROJECT_ROOT . '/lib/fonts/NotoSansCJKsc-Regular.otf',
                    PROJECT_ROOT . '/lib/fonts/SourceHanSansSC-Regular.otf',
                    'C:/Windows/Fonts/simsun.ttc',
                    'C:/Windows/Fonts/msyh.ttc',
                    '/usr/share/fonts/truetype/wqy/wqy-zenhei.ttc',
                    '/usr/share/fonts/opentype/noto/NotoSansCJK-Regular.ttc',
                    '/System/Library/Fonts/PingFang.ttc',
                ];
                $fontFound = '';
                foreach ($fontPaths as $fp) {
                    if (file_exists($fp)) { $fontFound = basename($fp); break; }
                }
                $sysChecks[] = ['category' => '导出功能', 'icon' => '📦', 'name' => '中文字体', 'value' => $fontFound ?: '未找到', 'ok' => (bool)$fontFound, 'hint' => 'PDF 签名中文渲染'];

                // 上传限制
                $uploadSize = ini_get('upload_max_filesize');
                $postSize = ini_get('post_max_size');
                $sysChecks[] = ['category' => '运行环境', 'icon' => '⚙️', 'name' => '上传限制', 'value' => $uploadSize, 'ok' => true, 'hint' => "POST 上限: $postSize"];

                // 性能参数
                $maxExecTime = ini_get('max_execution_time');
                $sysChecks[] = ['category' => '运行环境', 'icon' => '⚙️', 'name' => '最大执行时间', 'value' => "{$maxExecTime}s", 'ok' => $maxExecTime >= 30, 'hint' => '建议 ≥ 30s'];

                $memoryLimit = ini_get('memory_limit');
                $sysChecks[] = ['category' => '运行环境', 'icon' => '⚙️', 'name' => '内存限制', 'value' => $memoryLimit, 'ok' => true, 'hint' => '图片处理需要'];

                // 时区
                $sysChecks[] = ['category' => '运行环境', 'icon' => '⚙️', 'name' => '默认时区', 'value' => date_default_timezone_get(), 'ok' => true, 'hint' => ''];

                // 伪静态
                $rewriteOk = file_exists(PROJECT_ROOT . '/.htaccess') || file_exists(PROJECT_ROOT . '/web.config');
                $sysChecks[] = ['category' => '运行环境', 'icon' => '⚙️', 'name' => 'URL 伪静态', 'value' => $rewriteOk ? '已配置' : '未配置', 'ok' => $rewriteOk, 'hint' => '.htaccess / web.config'];

                // 按类别分组
                $categories = [];
                foreach ($sysChecks as $c) {
                    $categories[$c['category']][] = $c;
                }

                // 统计
                $totalItems = count($sysChecks);
                $okItems = count(array_filter($sysChecks, fn($c) => $c['ok']));
                $failedItems = array_filter($sysChecks, fn($c) => !$c['ok']);
                $healthScore = $totalItems > 0 ? round(($okItems / $totalItems) * 100) : 100;
                $allPassed = empty($failedItems);

                // 健康分颜色
                if ($healthScore >= 100) $healthColor = '#1e8e3e';
                elseif ($healthScore >= 70) $healthColor = '#e37400';
                else $healthColor = '#c5221f';
                ?>

                <!-- 健康评分仪表盘 -->
                <div class="sys-health-gauge">
                    <div class="sys-gauge-ring" style="--score:<?php echo $healthScore; ?>; --color:<?php echo $healthColor; ?>">
                        <svg viewBox="0 0 120 120" class="sys-gauge-svg">
                            <circle cx="60" cy="60" r="52" fill="none" stroke="#eef0f3" stroke-width="10"/>
                            <circle cx="60" cy="60" r="52" fill="none" stroke="var(--color)" stroke-width="10"
                                stroke-dasharray="<?php echo $healthScore * 3.267; ?> 327"
                                stroke-linecap="round" transform="rotate(-90 60 60)"
                                class="sys-gauge-arc"/>
                        </svg>
                        <div class="sys-gauge-center">
                            <span class="sys-gauge-score" style="color:<?php echo $healthColor; ?>"><?php echo $healthScore; ?></span>
                            <span class="sys-gauge-unit">分</span>
                        </div>
                    </div>
                    <div class="sys-gauge-info">
                        <div class="sys-gauge-title">系统健康评分</div>
                        <div class="sys-gauge-stats">
                            <span class="sys-gauge-ok">✅ <?php echo $okItems; ?> 项正常</span>
                            <?php if (!$allPassed): ?>
                            <span class="sys-gauge-fail">⚠️ <?php echo count($failedItems); ?> 项异常</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- 分类列表 -->
                <div class="sys-info-panel">
                    <?php foreach ($categories as $catName => $items):
                        $catIcon = $items[0]['icon'] ?? '📋';
                        $catOkCount = count(array_filter($items, fn($i) => $i['ok']));
                        $catTotal = count($items);
                        $catAllOk = $catOkCount === $catTotal;
                    ?>
                    <div class="sys-info-section" data-section="<?php echo htmlspecialchars($catName); ?>">
                        <div class="sys-info-section-title" onclick="toggleSysSection(this)">
                            <span class="sys-section-arrow">▶</span>
                            <span class="sys-section-icon"><?php echo $catIcon; ?></span>
                            <span class="sys-section-name"><?php echo htmlspecialchars($catName); ?></span>
                            <span class="sys-section-badge <?php echo $catAllOk ? 'sys-badge-ok' : 'sys-badge-warn'; ?>">
                                <?php echo $catOkCount; ?>/<?php echo $catTotal; ?>
                            </span>
                        </div>
                        <div class="sys-info-items">
                            <?php foreach ($items as $item): ?>
                            <div class="sys-info-item <?php echo !$item['ok'] ? 'sys-info-item-warn' : ''; ?>">
                                <div class="sys-info-item-left">
                                    <span class="sys-info-dot <?php echo $item['ok'] ? 'dot-ok' : 'dot-warn'; ?>"></span>
                                    <span class="sys-info-name"><?php echo htmlspecialchars($item['name']); ?></span>
                                </div>
                                <div class="sys-info-item-right">
                                    <span class="sys-info-value <?php echo !$item['ok'] ? 'sys-info-value-warn' : 'sys-info-value-ok'; ?>"><?php echo htmlspecialchars($item['value']); ?></span>
                                    <?php if ($item['hint']): ?>
                                    <span class="sys-info-hint"><?php echo htmlspecialchars($item['hint']); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- 状态栏 -->
                <div class="sys-info-status-bar <?php echo $allPassed ? 'sys-status-ok' : 'sys-status-warn'; ?>">
                    <?php if ($allPassed): ?>
                    <span class="sys-status-icon">🎉</span>
                    <span>系统运行状态良好，所有组件均已就绪。</span>
                    <?php else: ?>
                    <span class="sys-status-icon">⚠️</span>
                    <span>检测到 <strong><?php echo count($failedItems); ?></strong> 个组件未满足要求，可能影响部分功能。请检查 PHP 扩展配置。</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

<script>
function toggleSysSection(el) {
    var section = el.closest('.sys-info-section');
    var items = section.querySelector('.sys-info-items');
    var arrow = section.querySelector('.sys-section-arrow');
    if (items.style.display === 'none') {
        items.style.display = '';
        arrow.textContent = '▼';
    } else {
        items.style.display = 'none';
        arrow.textContent = '▶';
    }
}
function toggleAllSysSections() {
    var sections = document.querySelectorAll('.sys-info-section');
    var allExpanded = true;
    sections.forEach(function(s) {
        if (s.querySelector('.sys-info-items').style.display === 'none') allExpanded = false;
    });
    sections.forEach(function(s) {
        var items = s.querySelector('.sys-info-items');
        var arrow = s.querySelector('.sys-section-arrow');
        if (allExpanded) {
            items.style.display = 'none';
            arrow.textContent = '▶';
            document.querySelector('.sys-expand-all-btn').textContent = '↕ 全部展开';
        } else {
            items.style.display = '';
            arrow.textContent = '▼';
            document.querySelector('.sys-expand-all-btn').textContent = '↕ 全部折叠';
        }
    });
}
</script>

        <!-- 清理提示 -->
        <div class="dashboard-card">
            <div class="card-header"><h3>⚡ 快速操作</h3></div>
            <div class="card-body">
                <div class="settings-quick-actions">
                    <a href="<?php echo url('admin/questionnaires'); ?>" class="settings-action-btn">📋 管理问卷</a>
                    <a href="<?php echo url('admin/admin_export', ['format' => 'excel']); ?>" class="settings-action-btn">📊 导出全部数据</a>
                    <a href="<?php echo url('admin/admin_charts'); ?>" class="settings-action-btn">📈 查看数据分析</a>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
// Logo / Icon 预览
document.addEventListener('DOMContentLoaded', function() {
    // Logo 预览
    var logoInput = document.getElementById('logoFileInput');
    var logoPreview = document.getElementById('logoPreviewImg');
    var logoPlaceholder = document.getElementById('logoPlaceholder');
    var logoBox = document.getElementById('logoPreviewBox');
    var logoRemoveBtn = document.getElementById('logoRemoveBtn');
    var removeLogoFlag = document.getElementById('removeLogoFlag');

    if (logoInput) {
        logoInput.addEventListener('change', function(e) {
            var file = e.target.files[0];
            if (!file) return;
            var reader = new FileReader();
            reader.onload = function(ev) {
                if (logoPreview) {
                    logoPreview.src = ev.target.result;
                    logoPreview.style.display = '';
                }
                if (logoPlaceholder) logoPlaceholder.style.display = 'none';
                if (removeLogoFlag) removeLogoFlag.value = '0';
            };
            reader.readAsDataURL(file);
        });
    }
    if (logoRemoveBtn) {
        logoRemoveBtn.addEventListener('click', function() {
            if (removeLogoFlag) removeLogoFlag.value = '1';
            if (logoPreview) logoPreview.style.display = 'none';
            if (logoPlaceholder) logoPlaceholder.style.display = '';
            logoInput.value = '';
        });
    }

    // Icon 预览
    var iconInput = document.getElementById('iconFileInput');
    var iconPreview = document.getElementById('iconPreviewImg');
    var iconPlaceholder = document.getElementById('iconPlaceholder');
    var iconRemoveBtn = document.getElementById('iconRemoveBtn');
    var removeIconFlag = document.getElementById('removeIconFlag');

    if (iconInput) {
        iconInput.addEventListener('change', function(e) {
            var file = e.target.files[0];
            if (!file) return;
            var reader = new FileReader();
            reader.onload = function(ev) {
                if (iconPreview) {
                    iconPreview.src = ev.target.result;
                    iconPreview.style.display = '';
                }
                if (iconPlaceholder) iconPlaceholder.style.display = 'none';
                if (removeIconFlag) removeIconFlag.value = '0';
            };
            reader.readAsDataURL(file);
        });
    }
    if (iconRemoveBtn) {
        iconRemoveBtn.addEventListener('click', function() {
            if (removeIconFlag) removeIconFlag.value = '1';
            if (iconPreview) iconPreview.style.display = 'none';
            if (iconPlaceholder) iconPlaceholder.style.display = '';
            iconInput.value = '';
        });
    }
});

// 系统消息预览
document.addEventListener('DOMContentLoaded', function() {
    var textareas = document.querySelectorAll('.sys-msg-textarea');
    textareas.forEach(function(ta) {
        var previewId = ta.getAttribute('data-preview');
        var preview = document.getElementById(previewId);
        if (!preview) return;

        // 初始状态：有内容时显示预览
        if (ta.value.trim()) {
            updatePreview(ta, preview);
            preview.style.display = '';
        }

        ta.addEventListener('input', function() {
            updatePreview(ta, preview);
        });

        ta.addEventListener('focus', function() {
            preview.style.display = '';
            updatePreview(ta, preview);
        });

        ta.addEventListener('blur', function() {
            if (!ta.value.trim()) {
                preview.style.display = 'none';
            }
        });
    });

    // 预览徽章点击
    var badge = document.getElementById('msgPreviewBadge');
    if (badge) {
        badge.addEventListener('click', function() {
            var previews = document.querySelectorAll('.sys-msg-preview');
            var anyHidden = false;
            previews.forEach(function(p) {
                if (p.style.display === 'none') anyHidden = true;
            });
            previews.forEach(function(p) {
                var ta = document.querySelector('[data-preview="' + p.id + '"]');
                if (ta) {
                    p.style.display = anyHidden ? '' : 'none';
                    updatePreview(ta, p);
                }
            });
            badge.textContent = anyHidden ? '隐藏预览' : '预览';
        });
    }

    function updatePreview(ta, preview) {
        var textEl = preview.querySelector('.msg-preview-text');
        if (textEl) {
            textEl.textContent = ta.value.trim() || '（留空将使用默认提示语）';
        }
    }
});
</script>

<?php require __DIR__ . '/sidebar_close.php'; ?>
