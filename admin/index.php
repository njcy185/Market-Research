<?php
require_once __DIR__ . '/config.php';
requireAdmin();

$params = $_GET;
$fields = getSurveyFields($pdo);

// 筛选字段
$selectedFields = $params['selected_fields'] ?? [];
if (!is_array($selectedFields)) $selectedFields = [$selectedFields];
$allowedFieldNames = array_merge(['id'], array_column($fields, 'field_name'), ['created_at']);
$selectedFields = array_values(array_filter($selectedFields, fn($f) => in_array($f, $allowedFieldNames, true)));
if (empty($selectedFields)) $selectedFields = $allowedFieldNames;

list($where, $binds) = buildSurveyFilterQuery($params);

// 问卷筛选
$qnrFilter = !empty($params['q_questionnaire']) ? (int)$params['q_questionnaire'] : 0;
if ($qnrFilter > 0) {
    if ($where) {
        $where .= ' AND questionnaire_id = ?';
    } else {
        $where = 'WHERE questionnaire_id = ?';
    }
    $binds[] = $qnrFilter;
}

// 删除
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    csrfCheck();
    $id = (int)$_POST['delete_id'];
    $stmt = $pdo->prepare('DELETE FROM survey_responses WHERE id = ?');
    $stmt->execute([$id]);
    $qs = buildQueryString($params, ['page']);
    header('Location: ./index.php' . ($qs ? '?' . $qs : ''));
    exit;
}

// 统计
$totalStmt = $pdo->query('SELECT COUNT(*) FROM survey_responses');
$totalCount = $totalStmt->fetchColumn();

$todayStmt = $pdo->query('SELECT COUNT(*) FROM survey_responses WHERE DATE(created_at) = CURDATE()');
$todayCount = $todayStmt->fetchColumn();

$weekStmt = $pdo->query('SELECT COUNT(*) FROM survey_responses WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)');
$weekCount = $weekStmt->fetchColumn();

$qnrTotal = $pdo->query('SELECT COUNT(*) FROM questionnaires');
$qnrCount = $qnrTotal->fetchColumn();

$activeQnr = getActiveQuestionnaire($pdo);
$activeQnrTitle = $activeQnr ? $activeQnr['title'] : '未启用问卷';

// 状态统计
$statusCounts = getResponseStatusCounts($pdo);
$statusMap = [];
foreach ($statusCounts as $sc) {
    $statusMap[$sc['status']] = (int)$sc['cnt'];
}

// 分页
$countStmt = $pdo->prepare('SELECT COUNT(*) AS total FROM survey_responses ' . $where);
$countStmt->execute($binds);
$filteredCount = $countStmt->fetchColumn();
$page = max(1, intval($_GET['page'] ?? 1));
$perPage = 10;
$totalPages = max(1, ceil($filteredCount / $perPage));
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $perPage;

// 列表
$sql = 'SELECT * FROM survey_responses ' . $where . ' ORDER BY created_at DESC LIMIT ' . (int)$perPage . ' OFFSET ' . (int)$offset;
$stmt = $pdo->prepare($sql);
$stmt->execute($binds);
$responses = $stmt->fetchAll();

// 统计
$ratingStmt = $pdo->query('SELECT rating, COUNT(*) AS count FROM survey_responses GROUP BY rating ORDER BY count DESC');
$ratingSummary = $ratingStmt->fetchAll();

$budgetStmt = $pdo->query('SELECT budget, COUNT(*) AS count FROM survey_responses GROUP BY budget ORDER BY count DESC');
$budgetSummary = $budgetStmt->fetchAll();

// 最近30天趋势
$dailyStmt = $pdo->query("SELECT DATE(created_at) AS d, COUNT(*) AS cnt FROM survey_responses WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY DATE(created_at) ORDER BY d ASC");
$dailyData = $dailyStmt->fetchAll();
$dailyLabels = json_encode(array_map(fn($r) => $r['d'], $dailyData));
$dailyCounts = json_encode(array_map(fn($r) => (int)$r['cnt'], $dailyData));

$qs = buildQueryString($params, ['page']);

// 最近5条
$recentStmt = $pdo->query('SELECT id, name, company, industry, created_at FROM survey_responses ORDER BY created_at DESC LIMIT 5');
$recentResponses = $recentStmt->fetchAll();

// 问卷 ID -> 标题 映射
$qnrMap = [];
$qnrsForMap = getQuestionnaires($pdo);
foreach ($qnrsForMap as $qn) {
    $qnrMap[$qn['id']] = $qn['title'];
}

$pageTitle = '仪表盘';
$pageSubtitle = '市场调研数据总览';
$currentPage = 'dashboard';
require __DIR__ . '/sidebar.php';
?>

<!-- 指标卡片 -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon" style="background:#e8f0fe;color:#1a73e8;">📝</div>
        <div class="stat-info">
            <div class="stat-value"><?php echo $totalCount; ?></div>
            <div class="stat-label">总提交数</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:#e6f4ea;color:#1e8e3e;">📅</div>
        <div class="stat-info">
            <div class="stat-value"><?php echo $todayCount; ?></div>
            <div class="stat-label">今日新增</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:#fef7e0;color:#e37400;">📈</div>
        <div class="stat-info">
            <div class="stat-value"><?php echo $weekCount; ?></div>
            <div class="stat-label">近7天提交</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:#fce8e6;color:#c5221f;">📋</div>
        <div class="stat-info">
            <div class="stat-value"><?php echo $qnrCount; ?></div>
            <div class="stat-label">问卷总数</div>
        </div>
    </div>
</div>

<div class="dashboard-grid">
    <!-- 左侧：提醒 + 图表 -->
    <div class="dashboard-col-left">
        <!-- 当前问卷提示 -->
        <div class="dashboard-card">
            <div class="card-header">
                <h3>📋 当前问卷</h3>
                <a href="questionnaires.php" class="card-link">管理</a>
            </div>
            <div class="card-body">
                <p class="current-qnr"><?php echo htmlspecialchars($activeQnrTitle); ?></p>
                <a href="../index.php" target="_blank" class="card-link">预览前端 →</a>
            </div>
        </div>

        <!-- 提交趋势图 -->
        <div class="dashboard-card">
            <div class="card-header">
                <h3>📈 近30天提交趋势</h3>
            </div>
            <div class="card-body">
                <canvas id="dashboardTrendChart" height="220"></canvas>
            </div>
        </div>
    </div>

    <!-- 右侧：最近提交 + 分布 -->
    <div class="dashboard-col-right">
        <!-- 最近提交 -->
        <div class="dashboard-card">
            <div class="card-header">
                <h3>🕐 最近提交</h3>
            </div>
            <div class="card-body recent-list">
                <?php if (empty($recentResponses)): ?>
                    <div class="empty-text">暂无提交记录</div>
                <?php else: ?>
                    <?php foreach ($recentResponses as $r): ?>
                        <div class="recent-item">
                            <div class="recent-info">
                                <strong><?php echo htmlspecialchars($r['name'] ?: '匿名用户'); ?></strong>
                                <span><?php echo htmlspecialchars($r['company'] ?: $r['industry'] ?: '-'); ?></span>
                            </div>
                            <div class="recent-time"><?php echo date('m-d H:i', strtotime($r['created_at'])); ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- 快速入口 -->
        <div class="dashboard-card">
            <div class="card-header">
                <h3>⚡ 快捷操作</h3>
            </div>
            <div class="card-body quick-actions">
                <a href="questionnaires.php" class="quick-btn">📋 问卷管理</a>
                <a href="admin_analysis.php" class="quick-btn">🔍 问卷分析</a>
                <a href="admin_charts.php" class="quick-btn">📈 图表统计</a>
                <a href="admin_users.php" class="quick-btn">👤 用户管理</a>
                <a href="admin_site_settings.php" class="quick-btn">🔧 网站设置</a>
                <a href="../index.php" target="_blank" class="quick-btn">🌐 前台预览</a>
            </div>
        </div>
    </div>
</div>

<!-- 筛选 + 数据列表 -->
<div class="dashboard-card" style="margin-top:20px;">
    <div class="card-header">
        <h3>📊 调研数据列表 <span class="badge">共 <?php echo $filteredCount; ?> 条</span></h3>
        <div class="card-actions">
            <div class="export-group">
                <button type="button" class="action-link dropdown-toggle" style="background:linear-gradient(135deg, #1a73e8, #1557b0);color:#fff;font-weight:600;">📤 导出数据</button>
                <div class="dropdown-menu">
                    <button type="submit" class="dropdown-item" form="filterForm" formaction="admin_export.php?format=html">🌐 在线预览</button>
                    <div class="dropdown-divider"></div>
                    <button type="submit" class="dropdown-item" form="filterForm" formaction="admin_export.php?format=csv">📄 导出 CSV</button>
                    <button type="submit" class="dropdown-item" form="filterForm" formaction="admin_export.php?format=excel">📊 导出 Excel</button>
                    <button type="submit" class="dropdown-item" form="filterForm" formaction="admin_export.php?format=json">📋 导出 JSON</button>
                    <div class="dropdown-divider"></div>
                    <button type="submit" class="dropdown-item" form="filterForm" formaction="admin_export_attachments.php">📎 导出附件</button>
                </div>
            </div>
            <a href="admin_charts.php" class="action-link">📈 图表统计</a>
        </div>
    </div>
    <div class="card-body">
        <!-- 筛选 -->
        <div class="filter-wrap">
            <form id="filterForm" action="./index.php" method="get">
                <div class="filter-grid">
                    <label>姓名<input type="text" name="q_name" value="<?php echo htmlspecialchars($params['q_name'] ?? ''); ?>"></label>
                    <label>手机号<input type="text" name="q_phone" value="<?php echo htmlspecialchars($params['q_phone'] ?? ''); ?>"></label>
                    <label>邮箱<input type="text" name="q_email" value="<?php echo htmlspecialchars($params['q_email'] ?? ''); ?>"></label>
                    <label>公司<input type="text" name="q_company" value="<?php echo htmlspecialchars($params['q_company'] ?? ''); ?>"></label>
                    <label>行业<input type="text" name="q_industry" value="<?php echo htmlspecialchars($params['q_industry'] ?? ''); ?>"></label>
                    <label>渠道<input type="text" name="q_source" value="<?php echo htmlspecialchars($params['q_source'] ?? ''); ?>"></label>
                    <label>预算<select name="q_budget">
                        <option value="">全部</option>
                        <option value="<10k" <?php echo ($params['q_budget'] ?? '') === '<10k' ? 'selected' : ''; ?>>小于1万</option>
                        <option value="10k-50k" <?php echo ($params['q_budget'] ?? '') === '10k-50k' ? 'selected' : ''; ?>>1万-5万</option>
                        <option value="50k-100k" <?php echo ($params['q_budget'] ?? '') === '50k-100k' ? 'selected' : ''; ?>>5万-10万</option>
                        <option value=">100k" <?php echo ($params['q_budget'] ?? '') === '>100k' ? 'selected' : ''; ?>>大于10万</option>
                    </select></label>
                    <label>关注点<select name="q_rating">
                        <option value="">全部</option>
                        <option value="5" <?php echo ($params['q_rating'] ?? '') === '5' ? 'selected' : ''; ?>>服务和体验</option>
                        <option value="4" <?php echo ($params['q_rating'] ?? '') === '4' ? 'selected' : ''; ?>>价格与预算</option>
                        <option value="3" <?php echo ($params['q_rating'] ?? '') === '3' ? 'selected' : ''; ?>>技术实现</option>
                        <option value="2" <?php echo ($params['q_rating'] ?? '') === '2' ? 'selected' : ''; ?>>交付时效</option>
                        <option value="1" <?php echo ($params['q_rating'] ?? '') === '1' ? 'selected' : ''; ?>>品牌口碑</option>
                    </select></label>
                    <label>问卷<select name="q_questionnaire">
                        <option value="">全部</option>
                        <?php foreach ($qnrsForMap as $qn): ?>
                            <option value="<?php echo $qn['id']; ?>" <?php echo $qnrFilter === (int)$qn['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($qn['title']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select></label>
                    <label>开始日期<input type="date" name="q_start_date" value="<?php echo htmlspecialchars($params['q_start_date'] ?? ''); ?>"></label>
                    <label>结束日期<input type="date" name="q_end_date" value="<?php echo htmlspecialchars($params['q_end_date'] ?? ''); ?>"></label>
                    <label>状态<select name="q_status">
                        <option value="">全部</option>
                        <option value="submitted" <?php echo ($params['q_status'] ?? '') === 'submitted' ? 'selected' : ''; ?>>已提交</option>
                        <option value="reviewing" <?php echo ($params['q_status'] ?? '') === 'reviewing' ? 'selected' : ''; ?>>待审核</option>
                        <option value="approved" <?php echo ($params['q_status'] ?? '') === 'approved' ? 'selected' : ''; ?>>审核通过</option>
                        <option value="returned" <?php echo ($params['q_status'] ?? '') === 'returned' ? 'selected' : ''; ?>>已回退</option>
                    </select></label>
                </div>
                <div class="filter-actions">
                    <button type="submit" class="submit-btn">🔍 查询</button>
                    <a class="action-link" href="./index.php">重置</a>
                </div>
            </form>
        </div>

        <!-- 统计摘要 -->
        <div class="stats-mini-row">
            <div class="stats-mini">
                <span class="stats-mini-label">关注点分布：</span>
                <?php foreach ($ratingSummary as $item): ?>
                    <span class="tag"><?php echo htmlspecialchars($item['rating'] ?: '未选择'); ?> <?php echo $item['count']; ?></span>
                <?php endforeach; ?>
            </div>
            <div class="stats-mini">
                <span class="stats-mini-label">预算分布：</span>
                <?php foreach ($budgetSummary as $item): ?>
                    <span class="tag"><?php echo htmlspecialchars($item['budget'] ?: '未选择'); ?> <?php echo $item['count']; ?></span>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- 数据卡片列表 -->
        <?php if (empty($responses)): ?>
            <div class="data-empty-state">
                <div class="data-empty-icon">📭</div>
                <p>暂无记录</p>
            </div>
        <?php else: ?>
            <div class="data-card-list">
                <?php foreach ($responses as $row): 
                    $qnrTitle = '';
                    if (!empty($row['questionnaire_id']) && isset($qnrMap[$row['questionnaire_id']])) {
                        $qnrTitle = htmlspecialchars($qnrMap[$row['questionnaire_id']]);
                    }
                    $hasExtra = ($row['phone'] || $row['email'] || $row['industry'] || $row['need'] || $row['source'] || $row['extra_data']);
                ?>
                <div class="data-card" data-id="<?php echo $row['id']; ?>">
                    <div class="data-card-main" onclick="this.parentElement.classList.toggle('data-card-expanded')">
                        <div class="data-card-left">
                            <span class="data-card-id">#<?php echo $row['id']; ?></span>
                            <div class="data-card-user">
                                <div class="data-card-avatar"><?php echo mb_substr(htmlspecialchars($row['name'] ?: '?'), 0, 1); ?></div>
                                <div class="data-card-name-group">
                                    <strong class="data-card-name"><?php echo htmlspecialchars($row['name'] ?: '匿名用户'); ?></strong>
                                    <?php if ($row['company']): ?>
                                        <span class="data-card-company"><?php echo htmlspecialchars($row['company']); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="data-card-mid">
                            <?php if ($qnrTitle): ?>
                                <span class="data-card-qnr" title="<?php echo $qnrTitle; ?>">📋 <?php echo $qnrTitle; ?></span>
                            <?php endif; ?>
                            <?php if ($row['budget']): ?>
                                <span class="data-card-tag">💰 <?php echo htmlspecialchars($row['budget']); ?></span>
                            <?php endif; ?>
                            <?php if ($row['rating']): ?>
                                <span class="data-card-tag">⭐ <?php echo htmlspecialchars($row['rating']); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="data-card-right">
                            <?php $rowStatus = $row['status'] ?? 'submitted'; ?>
                            <span class="status-badge status-badge-sm <?php echo getResponseStatusClass($rowStatus); ?>"><?php echo getResponseStatusLabel($rowStatus); ?></span>
                            <span class="data-card-time"><?php echo date('m-d H:i', strtotime($row['created_at'])); ?></span>
                            <div class="data-card-actions" onclick="event.stopPropagation()">
                                <a href="admin_response_detail.php?id=<?php echo $row['id']; ?>" class="data-card-btn data-card-btn-view" title="查看详情">👁</a>
                                <a href="admin_edit.php?id=<?php echo $row['id']; ?>" class="data-card-btn data-card-btn-edit" title="编辑">✏️</a>
                                <form method="post" action="./index.php<?php echo $qs ? '?' . $qs : ''; ?>" onsubmit="return confirm('确定删除？');" style="display:inline;">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="delete_id" value="<?php echo $row['id']; ?>">
                                    <button type="submit" class="data-card-btn data-card-btn-del" title="删除">🗑</button>
                                </form>
                            </div>
                        </div>
                        <span class="data-card-expand-icon">▾</span>
                    </div>
                    <!-- 展开详情 -->
                    <div class="data-card-detail">
                        <div class="data-card-detail-grid">
                            <?php if ($row['phone']): ?>
                                <div class="detail-item"><span class="detail-label">📱 手机号</span><span class="detail-value"><?php echo htmlspecialchars($row['phone']); ?></span></div>
                            <?php endif; ?>
                            <?php if ($row['email']): ?>
                                <div class="detail-item"><span class="detail-label">📧 邮箱</span><span class="detail-value"><?php echo htmlspecialchars($row['email']); ?></span></div>
                            <?php endif; ?>
                            <?php if ($row['industry']): ?>
                                <div class="detail-item"><span class="detail-label">🏭 行业</span><span class="detail-value"><?php echo htmlspecialchars($row['industry']); ?></span></div>
                            <?php endif; ?>
                            <?php if ($row['need']): ?>
                                <div class="detail-item"><span class="detail-label">📝 需求</span><span class="detail-value"><?php echo htmlspecialchars($row['need']); ?></span></div>
                            <?php endif; ?>
                            <?php if ($row['source']): ?>
                                <div class="detail-item"><span class="detail-label">🌐 渠道</span><span class="detail-value"><?php echo htmlspecialchars($row['source']); ?></span></div>
                            <?php endif; ?>
                            <?php if ($row['budget']): ?>
                                <div class="detail-item"><span class="detail-label">💰 预算</span><span class="detail-value"><?php echo htmlspecialchars($row['budget']); ?></span></div>
                            <?php endif; ?>
                            <?php if ($row['rating']): ?>
                                <div class="detail-item"><span class="detail-label">⭐ 关注点</span><span class="detail-value"><?php echo htmlspecialchars($row['rating']); ?></span></div>
                            <?php endif; ?>
                            <?php if ($row['extra_data']): ?>
                                <div class="detail-item detail-item-full"><span class="detail-label">📎 附加数据</span><span class="detail-value" style="white-space:pre-wrap;word-break:break-all;"><?php echo htmlspecialchars($row['extra_data']); ?></span></div>
                            <?php endif; ?>
                            <div class="detail-item"><span class="detail-label">🕐 提交时间</span><span class="detail-value"><?php echo $row['created_at']; ?></span></div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <a href="./index.php?<?php echo $qs ? $qs . '&page=' . $i : 'page=' . $i; ?>" class="page-item <?php echo $i === $page ? 'active' : ''; ?>"><?php echo $i; ?></a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script src="../script.js"></script>
<script>
new Chart(document.getElementById('dashboardTrendChart'), {
    type: 'line',
    data: {
        labels: <?php echo $dailyLabels; ?>,
        datasets: [{
            label: '提交数量',
            data: <?php echo $dailyCounts; ?>,
            borderColor: '#1a73e8',
            backgroundColor: 'rgba(26,115,232,0.06)',
            fill: true,
            tension: 0.35,
            pointRadius: 2,
            pointHoverRadius: 5,
            borderWidth: 2,
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            x: { grid: { display: false }, ticks: { maxTicksLimit: 8, font: { size: 11 } } },
            y: { beginAtZero: true, ticks: { stepSize: 1, font: { size: 11 } }, grid: { color: '#f0f0f0' } }
        }
    }
});
</script>

<?php require __DIR__ . '/sidebar_close.php'; ?>
