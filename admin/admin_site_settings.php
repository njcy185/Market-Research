<?php
require_once __DIR__ . '/config.php';
requireAdmin();

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $data = [
        'site_title'       => trim($_POST['site_title'] ?? ''),
        'site_description' => trim($_POST['site_description'] ?? ''),
        'footer_record'    => trim($_POST['footer_record'] ?? ''),
        'copyright'        => trim($_POST['copyright'] ?? ''),
        'closed_message'   => trim($_POST['closed_message'] ?? ''),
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

<div class="dashboard-grid">
    <div class="dashboard-col-left">

        <!-- 基本信息 -->
        <div class="dashboard-card">
            <div class="card-header"><h3>🌐 网站信息</h3></div>
            <div class="card-body">
                <form method="post">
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

<?php require __DIR__ . '/sidebar_close.php'; ?>
