<?php
require_once __DIR__ . '/config.php';
requireAdmin();

// 删除
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    csrfCheck();
    $id = (int)$_POST['delete_id'];
    $stmt = $pdo->prepare('DELETE FROM survey_responses WHERE id = ?');
    $stmt->execute([$id]);
    header('Location: ./index.php');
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
$countStmt = $pdo->query('SELECT COUNT(*) AS total FROM survey_responses');
$filteredCount = $countStmt->fetchColumn();
$page = max(1, intval($_GET['page'] ?? 1));
$perPage = 10;
$totalPages = max(1, ceil($filteredCount / $perPage));
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $perPage;

// 列表 — JOIN 获取实际填写的用户信息
$sql = 'SELECT r.*, u.username AS user_name FROM survey_responses r LEFT JOIN questionnaire_assignments qa ON r.assignment_id = qa.id LEFT JOIN site_users u ON qa.user_id = u.id ORDER BY r.created_at DESC LIMIT ' . (int)$perPage . ' OFFSET ' . (int)$offset;
$stmt = $pdo->query($sql);
$responses = $stmt->fetchAll();

// 统计
$ratingStmt = $pdo->query('SELECT rating, COUNT(*) AS count FROM survey_responses GROUP BY rating ORDER BY count DESC');
$ratingSummary = $ratingStmt->fetchAll();

$budgetStmt = $pdo->query('SELECT budget, COUNT(*) AS count FROM survey_responses GROUP BY budget ORDER BY count DESC');
$budgetSummary = $budgetStmt->fetchAll();

// 最近5条 — JOIN 获取实际填写的用户信息和问卷名称
$recentStmt = $pdo->query('SELECT r.id, r.name, r.company, r.industry, r.created_at, r.questionnaire_id, u.username AS user_name FROM survey_responses r LEFT JOIN questionnaire_assignments qa ON r.assignment_id = qa.id LEFT JOIN site_users u ON qa.user_id = u.id ORDER BY r.created_at DESC LIMIT 5');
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
    <div class="stat-card stat-card-blue">
        <div class="stat-icon">📝</div>
        <div class="stat-info">
            <div class="stat-value"><?php echo $totalCount; ?></div>
            <div class="stat-label">总提交数</div>
        </div>
    </div>
    <div class="stat-card stat-card-green">
        <div class="stat-icon">📅</div>
        <div class="stat-info">
            <div class="stat-value"><?php echo $todayCount; ?></div>
            <div class="stat-label">今日新增</div>
        </div>
    </div>
    <div class="stat-card stat-card-orange">
        <div class="stat-icon">📈</div>
        <div class="stat-info">
            <div class="stat-value"><?php echo $weekCount; ?></div>
            <div class="stat-label">近7天提交</div>
        </div>
    </div>
    <div class="stat-card stat-card-red">
        <div class="stat-icon">📋</div>
        <div class="stat-info">
            <div class="stat-value"><?php echo $qnrCount; ?></div>
            <div class="stat-label">问卷总数</div>
        </div>
    </div>
</div>

<div class="dashboard-grid">
    <!-- 左侧：提醒 -->
    <div class="dashboard-col-left">
        <!-- 当前问卷提示 -->
        <div class="dashboard-card">
            <div class="card-header">
                <h3>📋 当前问卷</h3>
                <a href="questionnaires.php" class="card-link">管理</a>
            </div>
            <div class="card-body">
                <p class="current-qnr"><?php echo htmlspecialchars($activeQnrTitle); ?></p>
                <p class="current-qnr-sub">已收到 <?php echo $totalCount; ?> 份提交，今日 <?php echo $todayCount; ?> 份</p>
                <div class="current-qnr-actions">
                    <a href="../index.php" target="_blank" class="card-link">👁 预览前端</a>
                    <a href="admin_export.php?format=excel" class="card-link card-link-outline">📊 导出 Excel</a>
                    <a href="admin_charts.php" class="card-link card-link-outline">📈 数据分析</a>
                </div>
            </div>
        </div>
    </div>

    <!-- 右侧：最近提交 -->
    <div class="dashboard-col-right">
        <!-- 最近提交 -->
        <div class="dashboard-card">
            <div class="card-header">
                <h3>🕐 最近提交</h3>
            </div>
            <div class="card-body" style="padding:0;">
                <?php if (empty($recentResponses)): ?>
                    <div class="empty-text" style="padding:20px;">暂无提交记录</div>
                <?php else: ?>
                    <div class="recent-table">
                        <div class="recent-header">
                            <span class="recent-col-qnr">问卷名称</span>
                            <span class="recent-col-user">提交人</span>
                            <span class="recent-col-time">提交时间</span>
                        </div>
                        <?php foreach ($recentResponses as $r): 
                            $rQnrTitle = '';
                            if (!empty($r['questionnaire_id']) && isset($qnrMap[$r['questionnaire_id']])) {
                                $rQnrTitle = htmlspecialchars($qnrMap[$r['questionnaire_id']]);
                            }
                            $submitter = htmlspecialchars($r['name'] ?: ($r['user_name'] ?: '—'));
                            $submitTime = date('Y-m-d H:i:s', strtotime($r['created_at']));
                        ?>
                        <div class="recent-row">
                            <span class="recent-col-qnr" title="<?php echo $rQnrTitle; ?>"><?php echo $rQnrTitle ?: '—'; ?></span>
                            <span class="recent-col-user"><?php echo $submitter; ?></span>
                            <span class="recent-col-time"><?php echo $submitTime; ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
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
                    <a href="admin_export.php?format=html" class="dropdown-item">🌐 在线预览</a>
                    <div class="dropdown-divider"></div>
                    <a href="admin_export.php?format=csv" class="dropdown-item">📄 导出 CSV</a>
                    <a href="admin_export.php?format=excel" class="dropdown-item">📊 导出 .xlsx</a>
                    <a href="admin_export.php?format=json" class="dropdown-item">📋 导出 JSON</a>
                    <div class="dropdown-divider"></div>
                    <a href="admin_export_attachments.php" class="dropdown-item">📎 导出附件</a>
                </div>
            </div>
            <a href="admin_charts.php" class="action-link">📈 数据分析</a>
        </div>
    </div>
    <div class="card-body">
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
                                <div class="data-card-avatar"><?php echo mb_substr(htmlspecialchars($row['name'] ?: ($row['user_name'] ?: '?')), 0, 1); ?></div>
                                <div class="data-card-name-group">
                                    <strong class="data-card-name"><?php echo htmlspecialchars($row['name'] ?: ($row['user_name'] ?: '—')); ?></strong>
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
                                <form method="post" action="./index.php" onsubmit="return confirm('确定删除？');" style="display:inline;">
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
                    <a href="./index.php?page=<?php echo $i; ?>" class="page-item <?php echo $i === $page ? 'active' : ''; ?>"><?php echo $i; ?></a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    </div>
</div>


<script src="../script.js"></script>

<?php require __DIR__ . '/sidebar_close.php'; ?>
