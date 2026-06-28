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

$fields = getSurveyFields($pdo);
$attachments = getAttachmentsByResponseId($pdo, $id);
$extraData = !empty($row['extra_data']) ? json_decode($row['extra_data'], true) : [];

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    // 服务端检查：已审核通过的记录不允许编辑
    $responseStatus = $row['status'] ?? 'submitted';
    if ($responseStatus === 'approved') {
        $error = '该记录已审核通过，内容已锁定，无法修改。如需修改请先回退该记录。';
    } else {
        $updateData = [];
        $updateExtra = [];
        $builtinFields = ['name','phone','email','company','industry','budget','need','rating','source'];

        foreach ($_POST as $key => $value) {
            if (in_array($key, $builtinFields)) {
                $updateData[$key] = is_array($value) ? implode(',', $value) : trim($value);
            } elseif ($key !== 'id') {
                $updateExtra[$key] = is_array($value) ? implode(',', $value) : trim($value);
            }
        }

        try {
            $sets = [];
            $vals = [];
            foreach ($updateData as $col => $val) {
                $sets[] = "$col = ?";
                $vals[] = $val;
            }
            $sets[] = 'extra_data = ?';
            $vals[] = json_encode($updateExtra, JSON_UNESCAPED_UNICODE);
            $vals[] = $id;

            $sql = 'UPDATE survey_responses SET ' . implode(', ', $sets) . ' WHERE id = ?';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($vals);

            $success = '修改已保存';

            // 刷新数据
            $stmt = $pdo->prepare('SELECT * FROM survey_responses WHERE id = ? LIMIT 1');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            $extraData = $updateExtra;
        } catch (Exception $e) {
            $error = '保存失败：' . $e->getMessage();
        }
    }
}

$pageTitle = '编辑记录 #' . $id;
$pageSubtitle = '修改调研提交数据';
$currentPage = '';
require __DIR__ . '/sidebar.php';

$responseStatus = $row['status'] ?? 'submitted';
$statusLabel = getResponseStatusLabel($responseStatus);
$statusClass = getResponseStatusClass($responseStatus);
$isLocked = $responseStatus === 'approved';
?>

<?php if ($error): ?><div class="error-msg"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
<?php if ($success): ?><div class="success-msg"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>

<?php if ($isLocked): ?>
<div class="status-notice-card status-notice-approved" style="margin-bottom:16px;">
    <div class="status-notice-icon">🔒</div>
    <div class="status-notice-content">
        <h3>该回答已审核通过</h3>
        <p>此问卷已审核通过，内容已锁定，如需修改请先回退问卷。</p>
        <div class="status-notice-meta">
            <span class="status-badge <?php echo $statusClass; ?>"><?php echo htmlspecialchars($statusLabel); ?></span>
            <a href="admin_response_detail.php?id=<?php echo $id; ?>" class="action-link">返回详情页操作</a>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($error): ?><div class="error-msg"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
<?php if ($success): ?><div class="success-msg"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>

<div class="dashboard-card" style="max-width:700px;">
    <div class="card-header">
        <h3>📝 编辑记录 <span class="status-badge <?php echo $statusClass; ?>"><?php echo htmlspecialchars($statusLabel); ?></span></h3>
        <a href="admin_response_detail.php?id=<?php echo $id; ?>" class="card-link">查看详情</a>
    </div>
    <div class="card-body">
        <?php if ($isLocked): ?>
        <form method="post" onsubmit="return false;">
        <?php else: ?>
        <form method="post">
        <?php endif; ?>
            <?php echo csrfField(); ?>
            <input type="hidden" name="id" value="<?php echo $id; ?>">

            <div class="form-group">
                <label class="form-label">姓名</label>
                <input type="text" name="name" value="<?php echo htmlspecialchars($row['name']); ?>" class="form-input">
            </div>
            <div class="form-group">
                <label class="form-label">手机号</label>
                <input type="text" name="phone" value="<?php echo htmlspecialchars($row['phone']); ?>" class="form-input">
            </div>
            <div class="form-group">
                <label class="form-label">邮箱</label>
                <input type="text" name="email" value="<?php echo htmlspecialchars($row['email']); ?>" class="form-input">
            </div>
            <div class="form-group">
                <label class="form-label">公司</label>
                <input type="text" name="company" value="<?php echo htmlspecialchars($row['company']); ?>" class="form-input">
            </div>
            <div class="form-group">
                <label class="form-label">行业</label>
                <input type="text" name="industry" value="<?php echo htmlspecialchars($row['industry']); ?>" class="form-input">
            </div>
            <div class="form-group">
                <label class="form-label">预算</label>
                <input type="text" name="budget" value="<?php echo htmlspecialchars($row['budget']); ?>" class="form-input">
            </div>
            <div class="form-group">
                <label class="form-label">需求</label>
                <textarea name="need" class="form-textarea" rows="4"><?php echo htmlspecialchars($row['need']); ?></textarea>
            </div>
            <div class="form-group">
                <label class="form-label">关注点</label>
                <input type="text" name="rating" value="<?php echo htmlspecialchars($row['rating']); ?>" class="form-input">
            </div>
            <div class="form-group">
                <label class="form-label">渠道</label>
                <input type="text" name="source" value="<?php echo htmlspecialchars($row['source']); ?>" class="form-input">
            </div>

            <!-- 动态字段 -->
            <?php foreach ($fields as $f):
                $fn = $f['field_name'];
                if (in_array($fn, ['name','phone','email','company','industry','budget','need','rating','source'])) continue;
                $val = $extraData[$fn] ?? '';
            ?>
            <div class="form-group">
                <label class="form-label"><?php echo htmlspecialchars($f['label']); ?></label>
                <?php if ($f['field_type'] === 'textarea'): ?>
                    <textarea name="<?php echo htmlspecialchars($fn); ?>" class="form-textarea" rows="3"><?php echo htmlspecialchars($val); ?></textarea>
                <?php else: ?>
                    <input type="text" name="<?php echo htmlspecialchars($fn); ?>" value="<?php echo htmlspecialchars($val); ?>" class="form-input">
                <?php endif; ?>
            </div>
            <?php endforeach; ?>

            <!-- 附件 -->
            <?php
            $imageExts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'];
            $displayAttachments = [];
            foreach ($attachments as $att) {
                $fn = $att['field_name'] ?? '';
                if (preg_match('/_(thumb|pdf)$/', $fn)) continue;
                $displayAttachments[] = $att;
            }
            if (!empty($displayAttachments)): ?>
            <div class="form-group">
                <label class="form-label">附件</label>
                <div class="edit-attachment-list">
                    <?php foreach ($displayAttachments as $att): 
                        $ext = strtolower(pathinfo($att['original_name'], PATHINFO_EXTENSION));
                        $isImage = in_array($ext, $imageExts);
                    ?>
                        <?php if ($isImage): ?>
                            <a href="../view_attachment.php?id=<?php echo $att['id']; ?>" target="_blank" class="edit-attachment-image-item">
                                <img src="../view_attachment.php?id=<?php echo $att['id']; ?>" alt="<?php echo htmlspecialchars($att['original_name']); ?>" class="attachment-thumb">
                                <span class="edit-attachment-name"><?php echo htmlspecialchars($att['original_name']); ?></span>
                            </a>
                        <?php else: ?>
                            <div style="padding:6px 0;">
                                <a href="../view_attachment.php?id=<?php echo $att['id']; ?>" target="_blank" style="color:#1a73e8;">
                                    📎 <?php echo htmlspecialchars($att['original_name']); ?>
                                </a>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <div style="display:flex;gap:12px;margin-top:20px;">
                <?php if ($isLocked): ?>
                    <button type="button" class="submit-btn" style="flex:0 0 auto;padding:10px 32px;background:#ccc;cursor:not-allowed;" disabled>已锁定</button>
                <?php else: ?>
                    <button type="submit" class="submit-btn" style="flex:0 0 auto;padding:10px 32px;">保存修改</button>
                <?php endif; ?>
                <a href="index.php" class="action-link" style="display:flex;align-items:center;">取消</a>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/sidebar_close.php'; ?>
