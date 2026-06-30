<?php
require_once __DIR__ . '/config.php';
requireAdmin();

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    header('Location: index.php');
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM survey_responses WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$row = $stmt->fetch();

if (!$row) {
    header('Location: index.php');
    exit;
}

// 处理状态变更
$message = '';
$messageType = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    csrfCheck();
    $action = $_POST['action'];
    if ($action === 'approve') {
        updateResponseStatus($pdo, $id, 'approved');
        $message = '问卷已审核通过';
        $messageType = 'success';
    } elseif ($action === 'reviewing') {
        updateResponseStatus($pdo, $id, 'reviewing');
        $message = '问卷已标记为待审核';
        $messageType = 'success';
    } elseif ($action === 'return') {
        updateResponseStatus($pdo, $id, 'returned');
        // 重置分配状态为 pending，让用户可重新填写
        if (!empty($row['assignment_id'])) {
            resetAssignmentToPending($pdo, (int)$row['assignment_id']);
        }
        $message = '问卷已回退，用户可重新填写';
        $messageType = 'success';
    }

    // 刷新数据
    $stmt = $pdo->prepare('SELECT * FROM survey_responses WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
}

$status = $row['status'] ?? 'submitted';
$statusLabel = getResponseStatusLabel($status);
$statusClass = getResponseStatusClass($status);

// 获取问卷标题
$qnrTitle = '';
if (!empty($row['questionnaire_id'])) {
    $qnr = getQuestionnaireById($pdo, (int)$row['questionnaire_id']);
    $qnrTitle = $qnr ? $qnr['title'] : '';
}

// 获取附件
$attachments = getAttachmentsByResponseId($pdo, $id);

// 构建签字PDF附件索引（field_name = 'q_X_pdf' → attachment记录）
$signaturePdfAttachments = [];
foreach ($attachments as $att) {
    $fn = $att['field_name'] ?? '';
    if (preg_match('/^q_(\d+)_pdf$/', $fn, $m)) {
        $signaturePdfAttachments['q_' . $m[1]] = $att;
    }
}

// 解析 extra_data
$extraData = !empty($row['extra_data']) ? json_decode($row['extra_data'], true) : [];

// 获取问卷题目（用于标签映射）
$questionsMap = [];
if (!empty($row['questionnaire_id'])) {
    $questions = getQuestionnaireQuestions($pdo, (int)$row['questionnaire_id']);
    foreach ($questions as $q) {
        $questionsMap['q_' . $q['id']] = $q;
    }
}

// 返回链接处理
$backPage = $_GET['back'] ?? '';
$backQnr = $_GET['qnr'] ?? '';
$backStatus = $_GET['status'] ?? '';
if ($backPage === 'analysis' && $backQnr) {
    $backUrl = 'admin_analysis.php?questionnaire_id=' . urlencode($backQnr) . ($backStatus ? '&status=' . urlencode($backStatus) : '');
} else {
    $backUrl = 'index.php';
}

$pageTitle = '回答详情 #' . $id;
$pageSubtitle = '查看并审核问卷回答';
$currentPage = $backPage === 'analysis' ? 'analysis' : 'dashboard';
require __DIR__ . '/sidebar.php';
?>

<?php if ($message): ?>
    <div class="<?php echo $messageType === 'success' ? 'success-msg' : 'error-msg'; ?>"><?php echo htmlspecialchars($message); ?></div>
<?php endif; ?>

<!-- 基础信息 -->
<div class="dashboard-card" style="margin-bottom:20px;">
    <div class="card-header">
        <h3>📋 回答信息 <span class="status-badge <?php echo $statusClass; ?>"><?php echo htmlspecialchars($statusLabel); ?></span></h3>
        <a href="<?php echo htmlspecialchars($backUrl); ?>" class="card-link">← 返回列表</a>
    </div>
    <div class="card-body">
        <div class="detail-info-grid">
            <div class="detail-info-item">
                <span class="detail-info-label">姓名</span>
                <span class="detail-info-value"><?php echo htmlspecialchars($row['name'] ?: '—'); ?></span>
            </div>
            <div class="detail-info-item">
                <span class="detail-info-label">手机号</span>
                <span class="detail-info-value"><?php echo htmlspecialchars($row['phone'] ?: '—'); ?></span>
            </div>
            <div class="detail-info-item">
                <span class="detail-info-label">邮箱</span>
                <span class="detail-info-value"><?php echo htmlspecialchars($row['email'] ?: '—'); ?></span>
            </div>
            <div class="detail-info-item">
                <span class="detail-info-label">公司</span>
                <span class="detail-info-value"><?php echo htmlspecialchars($row['company'] ?: '—'); ?></span>
            </div>
            <div class="detail-info-item">
                <span class="detail-info-label">行业</span>
                <span class="detail-info-value"><?php echo htmlspecialchars($row['industry'] ?: '—'); ?></span>
            </div>
            <div class="detail-info-item">
                <span class="detail-info-label">预算</span>
                <span class="detail-info-value"><?php echo htmlspecialchars($row['budget'] ?: '—'); ?></span>
            </div>
            <div class="detail-info-item">
                <span class="detail-info-label">关注点</span>
                <span class="detail-info-value"><?php echo htmlspecialchars($row['rating'] ?: '—'); ?></span>
            </div>
            <div class="detail-info-item">
                <span class="detail-info-label">渠道</span>
                <span class="detail-info-value"><?php echo htmlspecialchars($row['source'] ?: '—'); ?></span>
            </div>
            <?php if ($qnrTitle): ?>
            <div class="detail-info-item">
                <span class="detail-info-label">问卷</span>
                <span class="detail-info-value"><?php echo htmlspecialchars($qnrTitle); ?></span>
            </div>
            <?php endif; ?>
            <div class="detail-info-item">
                <span class="detail-info-label">提交时间</span>
                <span class="detail-info-value"><?php echo htmlspecialchars($row['created_at']); ?></span>
            </div>
        </div>

        <?php if ($row['need']): ?>
        <div class="detail-info-item detail-info-full" style="margin-top:12px;">
            <span class="detail-info-label">需求描述</span>
            <span class="detail-info-value"><?php echo nl2br(htmlspecialchars($row['need'])); ?></span>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- 问卷回答详情 -->
<?php if (!empty($extraData)): ?>
<div class="dashboard-card" style="margin-bottom:20px;">
    <div class="card-header">
        <h3>📝 问卷题目回答</h3>
    </div>
    <div class="card-body">
        <div class="response-question-list">
            <?php 
            $index = 0;
            foreach ($extraData as $key => $data): 
                $index++;
                $title = is_array($data) ? ($data['title'] ?? $key) : $key;
                $type = is_array($data) ? ($data['type'] ?? 'text') : 'text';
                $value = is_array($data) ? ($data['value'] ?? '') : $data;
                
                // 格式化显示值
                $displayValue = '';
                if (is_string($value) && (strpos($value, '[') === 0 || strpos($value, '{') === 0)) {
                    $decoded = json_decode($value, true);
                    if (is_array($decoded)) {
                        if ($type === 'matrix' || $type === 'sort') {
                            $displayValue = htmlspecialchars(json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
                        } else {
                            $displayValue = htmlspecialchars(implode(', ', array_map(function($v) { return is_array($v) ? implode(': ', $v) : $v; }, $decoded)));
                        }
                    } else {
                        $displayValue = htmlspecialchars($value);
                    }
                } else {
                    $displayValue = nl2br(htmlspecialchars($value));
                }

                // 检查是否为签字题
                $isSignature = ($type === 'signature' || $type === 'agreement_sign');
                // 检查是否为协议题
                $isAgreement = ($type === 'agreement' || $type === 'agreement_sign');
            ?>
                <div class="response-question-item">
                    <div class="rq-header">
                        <span class="rq-number"><?php echo $index; ?></span>
                        <span class="rq-title"><?php echo htmlspecialchars($title); ?></span>
                        <span class="rq-type-tag"><?php echo htmlspecialchars($type); ?></span>
                    </div>
                    <div class="rq-value">
                        <?php if ($isSignature && !empty($value)): ?>
                            <span class="rq-sig-indicator">✍️ <?php echo $displayValue; ?></span>
                            <?php if (isset($signaturePdfAttachments[$key])): ?>
                                <a href="../view_attachment.php?id=<?php echo $signaturePdfAttachments[$key]['id']; ?>" class="rq-pdf-download" title="下载签署协议PDF">📄 下载签署协议</a>
                            <?php endif; ?>
                        <?php elseif ($isAgreement): ?>
                            <span class="rq-agreement-indicator"><?php echo $displayValue ?: '<em>未同意</em>'; ?></span>
                        <?php else: ?>
                            <?php echo $displayValue ?: '<span class="rq-empty">（未填写）</span>'; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- 附件 -->
<?php
// 过滤掉系统生成的缩略图和PDF（仅展示用户上传的原始文件）
$displayAttachments = [];
foreach ($attachments as $att) {
    $fn = $att['field_name'] ?? '';
    // 跳过系统自动生成的缩略图和签名PDF
    if (preg_match('/_(thumb|pdf)$/', $fn)) continue;
    $displayAttachments[] = $att;
}
if (!empty($displayAttachments)):
    $imageExts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'];
?>
<div class="dashboard-card" style="margin-bottom:20px;">
    <div class="card-header">
        <h3>📎 附件 (<?php echo count($displayAttachments); ?>)</h3>
    </div>
    <div class="card-body">
        <div class="attachment-list">
            <?php foreach ($displayAttachments as $att): 
                $ext = strtolower(pathinfo($att['original_name'], PATHINFO_EXTENSION));
                $isImage = in_array($ext, $imageExts);
            ?>
                <?php if ($isImage): ?>
                    <a href="../view_attachment.php?id=<?php echo $att['id']; ?>" target="_blank" class="attachment-item attachment-item-image">
                        <img src="../view_attachment.php?id=<?php echo $att['id']; ?>" alt="<?php echo htmlspecialchars($att['original_name']); ?>" class="attachment-thumb">
                        <div class="attachment-item-info">
                            <span class="attachment-name"><?php echo htmlspecialchars($att['original_name']); ?></span>
                            <span class="attachment-size">点击查看原图</span>
                        </div>
                    </a>
                <?php else: ?>
                    <a href="../view_attachment.php?id=<?php echo $att['id']; ?>" target="_blank" class="attachment-item">
                        <span class="attachment-icon">📎</span>
                        <span class="attachment-name"><?php echo htmlspecialchars($att['original_name']); ?></span>
                        <span class="attachment-size"><?php echo htmlspecialchars($att['field_name']); ?></span>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- 审核操作 -->
<div class="dashboard-card" style="margin-bottom:20px;">
    <div class="card-header">
        <h3>⚙️ 审核操作</h3>
    </div>
    <div class="card-body">
        <div class="review-actions">
            <?php if ($status === 'submitted' || $status === 'reviewing'): ?>
                <form method="post" style="display:inline;">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="reviewing">
                    <button type="submit" class="qnr-btn qnr-btn-info" <?php echo $status === 'reviewing' ? 'disabled' : ''; ?>>
                        🔍 标记为待审核
                    </button>
                </form>
                <form method="post" style="display:inline;" onsubmit="return confirm('确认审核通过？通过后用户将无法修改问卷内容。');">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="approve">
                    <button type="submit" class="qnr-btn qnr-btn-success">
                        ✅ 审核通过
                    </button>
                </form>
                <form method="post" style="display:inline;" onsubmit="return confirm('确认回退问卷？回退后用户可重新修改并提交。');">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="return">
                    <button type="submit" class="qnr-btn qnr-btn-warning">
                        ↩️ 回退问卷
                    </button>
                </form>
            <?php elseif ($status === 'approved'): ?>
                <div class="review-status-approved">
                    <span class="review-icon">✅</span>
                    <span>该问卷已审核通过，用户无法修改。</span>
                </div>
                <form method="post" style="display:inline;" onsubmit="return confirm('确认回退已通过的问卷？');">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="return">
                    <button type="submit" class="qnr-btn qnr-btn-warning">
                        ↩️ 回退问卷（允许重新修改）
                    </button>
                </form>
            <?php elseif ($status === 'returned'): ?>
                <div class="review-status-returned">
                    <span class="review-icon">↩️</span>
                    <span>该问卷已回退，等待用户重新提交。</span>
                </div>
                <form method="post" style="display:inline;" onsubmit="return confirm('确认审核通过？');">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="approve">
                    <button type="submit" class="qnr-btn qnr-btn-success">
                        ✅ 审核通过
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <div class="review-actions" style="margin-top:12px;padding-top:12px;border-top:1px solid #f0f0f0;">
            <a href="admin_edit.php?id=<?php echo $id; ?>" class="qnr-btn qnr-btn-default">✏️ 编辑记录</a>
            <a href="<?php echo htmlspecialchars($backUrl); ?>" class="qnr-btn qnr-btn-default">📋 返回列表</a>
        </div>
    </div>
</div>

<?php require __DIR__ . '/sidebar_close.php'; ?>
