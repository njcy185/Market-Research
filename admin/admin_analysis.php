<?php
require_once __DIR__ . '/config.php';
requireAdmin();

$qnrId = isset($_GET['questionnaire_id']) ? (int)$_GET['questionnaire_id'] : 0;
$questionnaires = getQuestionnaires($pdo);

// 自动选中第一个有提交数据的问卷
if ($qnrId === 0 && !empty($questionnaires)) {
    $qnrId = $questionnaires[0]['id'];
}

$qnr = $qnrId > 0 ? getQuestionnaireById($pdo, $qnrId) : null;
$questions = $qnr ? getQuestionnaireQuestions($pdo, $qnrId) : [];
$activeQnr = getActiveQuestionnaire($pdo);

// ==============================
// 审核操作处理
// ==============================
$auditMessage = '';
$auditMessageType = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $actionId = (int)($_POST['response_id'] ?? 0);
    $action = $_POST['action'];
    if ($actionId > 0) {
        if ($action === 'approve') {
            updateResponseStatus($pdo, $actionId, 'approved');
            $auditMessage = '回答 #' . $actionId . ' 已审核通过';
            $auditMessageType = 'success';
        } elseif ($action === 'return') {
            $stmt = $pdo->prepare('SELECT assignment_id FROM survey_responses WHERE id = ?');
            $stmt->execute([$actionId]);
            $resp = $stmt->fetch();
            updateResponseStatus($pdo, $actionId, 'returned');
            if ($resp && !empty($resp['assignment_id'])) {
                resetAssignmentToPending($pdo, (int)$resp['assignment_id']);
            }
            $auditMessage = '回答 #' . $actionId . ' 已回退，用户可重新填写';
            $auditMessageType = 'success';
        } elseif ($action === 'reviewing') {
            updateResponseStatus($pdo, $actionId, 'reviewing');
            $auditMessage = '回答 #' . $actionId . ' 已标记为待审核';
            $auditMessageType = 'success';
        }
    }
}

// 状态筛选
$statusFilter = $_GET['status'] ?? '';

// 统计概览（按 questionnaire_id 精确过滤）
$totalResponses = 0;
$todayResponses = 0;
$signatureCount = 0;
if ($qnr) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM survey_responses WHERE questionnaire_id = ?');
    $stmt->execute([$qnrId]);
    $totalResponses = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM survey_responses WHERE questionnaire_id = ? AND DATE(created_at) = CURDATE()");
    $stmt->execute([$qnrId]);
    $todayResponses = (int)$stmt->fetchColumn();

    // 统计签字题数量
    foreach ($questions as $q) {
        if ($q['question_type'] === 'signature') {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM survey_attachments a JOIN survey_responses r ON a.response_id = r.id WHERE a.field_name = ? AND r.questionnaire_id = ?');
            $stmt->execute(['q_' . $q['id'], $qnrId]);
            $signatureCount += (int)$stmt->fetchColumn();
        }
    }
}

// 该问卷的状态统计
$qnrStatusCounts = [];
$qnrTotalCount = 0;
if ($qnr) {
    $stmt = $pdo->prepare("SELECT status, COUNT(*) AS cnt FROM survey_responses WHERE questionnaire_id = ? GROUP BY status");
    $stmt->execute([$qnrId]);
    foreach ($stmt->fetchAll() as $sc) {
        $qnrStatusCounts[$sc['status']] = (int)$sc['cnt'];
        $qnrTotalCount += (int)$sc['cnt'];
    }
}

// 回答列表数据
$page = isset($_GET['p']) ? max(1, (int)$_GET['p']) : 1;
$perPage = 15;
$responsesList = [];
$totalResponseCount = 0;
if ($qnr) {
    $where = 'WHERE r.questionnaire_id = ?';
    $binds = [$qnrId];
    if ($statusFilter !== '') {
        $where .= ' AND r.status = ?';
        $binds[] = $statusFilter;
    }

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM survey_responses r $where");
    $countStmt->execute($binds);
    $totalResponseCount = (int)$countStmt->fetchColumn();

    $offset = ($page - 1) * $perPage;
    $listStmt = $pdo->prepare("SELECT r.* FROM survey_responses r $where ORDER BY r.created_at DESC LIMIT $perPage OFFSET $offset");
    $listStmt->execute($binds);
    $responsesList = $listStmt->fetchAll();
}
$totalPages = max(1, (int)ceil($totalResponseCount / $perPage));

// 构建回答列表的问题列（取前3道非分隔题，用于表格展示）
$answerColumns = [];
foreach ($questions as $q) {
    if (in_array($q['question_type'], ['section', 'pagebreak'])) continue;
    $answerColumns[] = $q;
    if (count($answerColumns) >= 3) break;
}

// 近30天提交趋势
if ($qnr) {
    $dailyStmt = $pdo->prepare("SELECT DATE(created_at) AS d, COUNT(*) AS cnt FROM survey_responses WHERE questionnaire_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY DATE(created_at) ORDER BY d ASC");
    $dailyStmt->execute([$qnrId]);
} else {
    $dailyStmt = $pdo->query("SELECT DATE(created_at) AS d, COUNT(*) AS cnt FROM survey_responses WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY DATE(created_at) ORDER BY d ASC");
}
$dailyData = $dailyStmt->fetchAll();
$dailyLabels = json_encode(array_map(fn($r) => $r['d'], $dailyData));
$dailyCounts = json_encode(array_map(fn($r) => (int)$r['cnt'], $dailyData));

// 构建查询字符串辅助
function buildAnalysisQuery(array $overrides): string {
    $params = $_GET;
    foreach ($overrides as $k => $v) {
        if ($v === null || $v === '') {
            unset($params[$k]);
        } else {
            $params[$k] = $v;
        }
    }
    return http_build_query($params);
}

$pageTitle = '问卷审核';
$pageSubtitle = $qnr ? '审核问卷「' . htmlspecialchars($qnr['title']) . '」' : '请选择一个问卷';
$currentPage = 'analysis';
require __DIR__ . '/sidebar.php';
?>

<!-- 问卷选择器 -->
<div class="dashboard-card" style="margin-bottom:20px;">
    <div class="card-header">
        <h3>📋 选择问卷</h3>
    </div>
    <div class="card-body">
        <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;">
            <select onchange="var s=this.value; var st='<?php echo htmlspecialchars($statusFilter); ?>'; location.href='?questionnaire_id='+s+(st?'&status='+st:'');" class="form-select" style="max-width:400px;">
                <option value="">-- 请选择问卷 --</option>
                <?php foreach ($questionnaires as $qn): ?>
                    <option value="<?php echo $qn['id']; ?>" <?php echo $qn['id'] === $qnrId ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($qn['title']); ?> (<?php echo $qn['question_count']; ?>题)
                        <?php echo $qn['is_active'] ? ' ★' : ''; ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if ($activeQnr && $activeQnr['id'] === $qnrId): ?>
                <span class="tag tag-green">当前启用</span>
            <?php endif; ?>
            <a href="../index.php" target="_blank" class="action-link">预览前台 →</a>
            <a href="admin_charts.php<?php echo $qnrId ? '?questionnaire_id=' . $qnrId : ''; ?>" class="action-link">数据分析 →</a>
        </div>
        <?php if ($qnr): ?>
        <div style="margin-top:12px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
            <span style="font-size:13px;color:#888;font-weight:500;">审核筛选：</span>
            <a href="?questionnaire_id=<?php echo $qnrId; ?>" class="filter-tag <?php echo $statusFilter === '' ? 'filter-tag-active' : ''; ?>">全部 (<?php echo $qnrTotalCount; ?>)</a>
            <a href="?questionnaire_id=<?php echo $qnrId; ?>&status=submitted" class="filter-tag <?php echo $statusFilter === 'submitted' ? 'filter-tag-active' : ''; ?>">已提交 (<?php echo $qnrStatusCounts['submitted'] ?? 0; ?>)</a>
            <a href="?questionnaire_id=<?php echo $qnrId; ?>&status=reviewing" class="filter-tag <?php echo $statusFilter === 'reviewing' ? 'filter-tag-active' : ''; ?>">待审核 (<?php echo $qnrStatusCounts['reviewing'] ?? 0; ?>)</a>
            <a href="?questionnaire_id=<?php echo $qnrId; ?>&status=approved" class="filter-tag <?php echo $statusFilter === 'approved' ? 'filter-tag-active' : ''; ?>">审核通过 (<?php echo $qnrStatusCounts['approved'] ?? 0; ?>)</a>
            <a href="?questionnaire_id=<?php echo $qnrId; ?>&status=returned" class="filter-tag <?php echo $statusFilter === 'returned' ? 'filter-tag-active' : ''; ?>">已回退 (<?php echo $qnrStatusCounts['returned'] ?? 0; ?>)</a>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if (!$qnr): ?>
    <div class="dashboard-card">
        <div class="card-body">
            <div class="empty-text">📋 请先选择或创建一个问卷</div>
        </div>
    </div>
<?php else: ?>

<?php if ($auditMessage): ?>
    <div class="<?php echo $auditMessageType === 'success' ? 'success-msg' : 'error-msg'; ?>"><?php echo htmlspecialchars($auditMessage); ?></div>
<?php endif; ?>

<!-- 概览指标 -->
<div class="stats-grid">
    <a href="?questionnaire_id=<?php echo $qnrId; ?>#responses-section" class="stat-card" style="text-decoration:none;color:inherit;">
        <div class="stat-icon" style="background:#e8f0fe;color:#1a73e8;">📝</div>
        <div class="stat-info">
            <div class="stat-value"><?php echo $totalResponses; ?></div>
            <div class="stat-label">总提交数</div>
        </div>
    </a>
    <div class="stat-card">
        <div class="stat-icon" style="background:#e6f4ea;color:#1e8e3e;">📅</div>
        <div class="stat-info">
            <div class="stat-value"><?php echo $todayResponses; ?></div>
            <div class="stat-label">今日提交</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:#fef7e0;color:#e37400;">❓</div>
        <div class="stat-info">
            <div class="stat-value"><?php echo count($questions); ?></div>
            <div class="stat-label">题目数量</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:#fce8e6;color:#c5221f;">✍️</div>
        <div class="stat-info">
            <div class="stat-value"><?php echo $signatureCount; ?></div>
            <div class="stat-label">签字数量</div>
        </div>
    </div>
</div>

<!-- 状态分布 -->
<div class="stats-grid" style="grid-template-columns: repeat(4, 1fr);">
    <a href="?questionnaire_id=<?php echo $qnrId; ?>&status=submitted#responses-section" class="stat-card stat-card-sm" style="text-decoration:none;color:inherit;">
        <div class="stat-icon" style="background:#e8f0fe;color:#1a73e8;">📨</div>
        <div class="stat-info">
            <div class="stat-value"><?php echo $qnrStatusCounts['submitted'] ?? 0; ?></div>
            <div class="stat-label">已提交</div>
        </div>
    </a>
    <a href="?questionnaire_id=<?php echo $qnrId; ?>&status=reviewing#responses-section" class="stat-card stat-card-sm" style="text-decoration:none;color:inherit;">
        <div class="stat-icon" style="background:#fef7e0;color:#e37400;">🔍</div>
        <div class="stat-info">
            <div class="stat-value"><?php echo $qnrStatusCounts['reviewing'] ?? 0; ?></div>
            <div class="stat-label">待审核</div>
        </div>
    </a>
    <a href="?questionnaire_id=<?php echo $qnrId; ?>&status=approved#responses-section" class="stat-card stat-card-sm" style="text-decoration:none;color:inherit;">
        <div class="stat-icon" style="background:#e6f4ea;color:#1e7e34;">✅</div>
        <div class="stat-info">
            <div class="stat-value"><?php echo $qnrStatusCounts['approved'] ?? 0; ?></div>
            <div class="stat-label">审核通过</div>
        </div>
    </a>
    <a href="?questionnaire_id=<?php echo $qnrId; ?>&status=returned#responses-section" class="stat-card stat-card-sm" style="text-decoration:none;color:inherit;">
        <div class="stat-icon" style="background:#fce8e6;color:#c5221f;">↩️</div>
        <div class="stat-info">
            <div class="stat-value"><?php echo $qnrStatusCounts['returned'] ?? 0; ?></div>
            <div class="stat-label">已回退</div>
        </div>
    </a>
</div>

<!-- 趋势图 -->
<div class="dashboard-card" style="margin-bottom:20px;">
    <div class="card-header">
        <h3>📈 近30天提交趋势</h3>
    </div>
    <div class="card-body">
        <canvas id="analysisTrendChart" height="200"></canvas>
    </div>
</div>

<!-- 回答列表 + 审核 -->
<div class="dashboard-card" id="responses-section" style="margin-bottom:20px;">
    <div class="card-header">
        <h3>
            📋 回答列表
            <span style="font-size:13px;font-weight:400;color:#888;margin-left:8px;">
                <?php if ($statusFilter !== ''): ?>
                    筛选：<span class="status-badge status-badge-sm <?php echo getResponseStatusClass($statusFilter); ?>"><?php echo getResponseStatusLabel($statusFilter); ?></span>
                <?php endif; ?>
                共 <?php echo $totalResponseCount; ?> 条
            </span>
        </h3>
    </div>
    <div class="card-body" style="padding:0;">
        <?php if (empty($responsesList)): ?>
            <div class="empty-text" style="padding:40px;">📭 暂无回答数据</div>
        <?php else: ?>
            <div class="analysis-response-table-wrap">
            <table class="analysis-response-table">
                <thead>
                    <tr>
                        <th style="width:50px;">ID</th>
                        <?php foreach ($answerColumns as $ac): ?>
                            <th><?php echo htmlspecialchars(mb_strlen($ac['question_title']) > 10 ? mb_substr($ac['question_title'], 0, 10) . '…' : $ac['question_title']); ?></th>
                        <?php endforeach; ?>
                        <th>状态</th>
                        <th>提交时间</th>
                        <th style="width:180px;">操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($responsesList as $resp):
                        $rStatus = $resp['status'] ?? 'submitted';
                        $rStatusLabel = getResponseStatusLabel($rStatus);
                        $rStatusClass = getResponseStatusClass($rStatus);
                        $respExtra = !empty($resp['extra_data']) ? json_decode($resp['extra_data'], true) : [];
                    ?>
                    <tr class="analysis-row" onclick="if(!event.target.closest('button,a')) location.href='admin_response_detail.php?id=<?php echo $resp['id']; ?>&back=analysis&qnr=<?php echo $qnrId; ?><?php echo $statusFilter ? '&status=' . urlencode($statusFilter) : ''; ?>'">
                        <td class="cell-id">#<?php echo $resp['id']; ?></td>
                        <?php foreach ($answerColumns as $ac):
                            $acKey = 'q_' . $ac['id'];
                            $acVal = $respExtra[$acKey] ?? null;
                            $acDisplay = '';
                            if ($acVal !== null) {
                                $v = is_array($acVal) ? ($acVal['value'] ?? '') : $acVal;
                                if (is_string($v) && $v !== '' && (strpos($v, '[') === 0 || strpos($v, '{') === 0)) {
                                    $decoded = json_decode($v, true);
                                    $acDisplay = is_array($decoded) ? implode(', ', $decoded) : $v;
                                } else {
                                    $acDisplay = (string)$v;
                                }
                            }
                            $acDisplay = $acDisplay !== '' ? htmlspecialchars(mb_strlen($acDisplay) > 15 ? mb_substr($acDisplay, 0, 15) . '...' : $acDisplay) : '<span class="rq-empty">—</span>';
                        ?>
                            <td class="cell-answer"><?php echo $acDisplay; ?></td>
                        <?php endforeach; ?>
                        <td><span class="status-badge status-badge-sm <?php echo $rStatusClass; ?>"><?php echo $rStatusLabel; ?></span></td>
                        <td class="cell-time"><?php echo date('m-d H:i', strtotime($resp['created_at'])); ?></td>
                        <td class="cell-actions" onclick="event.stopPropagation()">
                            <div class="analysis-actions-row">
                                <a href="admin_response_detail.php?id=<?php echo $resp['id']; ?>&back=analysis&qnr=<?php echo $qnrId; ?><?php echo $statusFilter ? '&status=' . urlencode($statusFilter) : ''; ?>" class="qnr-btn qnr-btn-default" style="padding:3px 8px;font-size:11px;" title="查看详情">👁</a>
                                <?php if ($rStatus === 'submitted' || $rStatus === 'reviewing'): ?>
                                    <form method="post" style="display:inline;" onsubmit="return confirm('确认审核通过 #<?php echo $resp['id']; ?>？通过后用户将无法修改。');">
                                        <input type="hidden" name="response_id" value="<?php echo $resp['id']; ?>">
                                        <input type="hidden" name="action" value="approve">
                                        <button type="submit" class="qnr-btn qnr-btn-success" style="padding:3px 8px;font-size:11px;" title="审核通过">✅</button>
                                    </form>
                                    <form method="post" style="display:inline;" onsubmit="return confirm('确认回退 #<?php echo $resp['id']; ?>？回退后用户可重新填写。');">
                                        <input type="hidden" name="response_id" value="<?php echo $resp['id']; ?>">
                                        <input type="hidden" name="action" value="return">
                                        <button type="submit" class="qnr-btn qnr-btn-warning" style="padding:3px 8px;font-size:11px;" title="回退问卷">↩️</button>
                                    </form>
                                <?php elseif ($rStatus === 'approved'): ?>
                                    <form method="post" style="display:inline;" onsubmit="return confirm('确认回退已通过的 #<?php echo $resp['id']; ?>？');">
                                        <input type="hidden" name="response_id" value="<?php echo $resp['id']; ?>">
                                        <input type="hidden" name="action" value="return">
                                        <button type="submit" class="qnr-btn qnr-btn-warning" style="padding:3px 8px;font-size:11px;" title="回退">↩️ 回退</button>
                                    </form>
                                <?php elseif ($rStatus === 'returned'): ?>
                                    <form method="post" style="display:inline;" onsubmit="return confirm('确认审核通过 #<?php echo $resp['id']; ?>？');">
                                        <input type="hidden" name="response_id" value="<?php echo $resp['id']; ?>">
                                        <input type="hidden" name="action" value="approve">
                                        <button type="submit" class="qnr-btn qnr-btn-success" style="padding:3px 8px;font-size:11px;" title="审核通过">✅</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>

            <!-- 分页 -->
            <?php if ($totalPages > 1): ?>
            <div class="analysis-pagination">
                <div class="pagination-info">
                    第 <?php echo $page; ?>/<?php echo $totalPages; ?> 页，共 <?php echo $totalResponseCount; ?> 条
                </div>
                <div class="pagination-links">
                    <?php if ($page > 1): ?>
                        <a href="?questionnaire_id=<?php echo $qnrId; ?><?php echo $statusFilter ? '&status=' . urlencode($statusFilter) : ''; ?>&p=<?php echo $page - 1; ?>" class="qnr-btn qnr-btn-default">上一页</a>
                    <?php endif; ?>
                    <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                        <a href="?questionnaire_id=<?php echo $qnrId; ?><?php echo $statusFilter ? '&status=' . urlencode($statusFilter) : ''; ?>&p=<?php echo $i; ?>" class="qnr-btn <?php echo $i === $page ? 'qnr-btn-primary' : 'qnr-btn-default'; ?>" style="min-width:30px;justify-content:center;"><?php echo $i; ?></a>
                    <?php endfor; ?>
                    <?php if ($page < $totalPages): ?>
                        <a href="?questionnaire_id=<?php echo $qnrId; ?><?php echo $statusFilter ? '&status=' . urlencode($statusFilter) : ''; ?>&p=<?php echo $page + 1; ?>" class="qnr-btn qnr-btn-default">下一页</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php endif; // end $qnr check ?>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script src="../script.js"></script>
<script>
// 提交趋势图
new Chart(document.getElementById('analysisTrendChart'), {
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
