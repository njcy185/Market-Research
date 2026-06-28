<?php
require_once __DIR__ . '/config.php';
requireAdmin();

// 激活
if (isset($_GET['activate'])) {
    setActiveQuestionnaire($pdo, (int)$_GET['activate']);
    header('Location: questionnaires.php');
    exit;
}

// 删除
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $stmt = $pdo->prepare('DELETE FROM questionnaires WHERE id = ?');
    $stmt->execute([$id]);
    header('Location: questionnaires.php');
    exit;
}

// 复制
if (isset($_GET['copy'])) {
    $id = (int)$_GET['copy'];
    $src = getQuestionnaireById($pdo, $id);
    if ($src) {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('INSERT INTO questionnaires (title, description, is_active) VALUES (?, ?, 0)');
            $stmt->execute([$src['title'] . ' - 副本', $src['description']]);
            $newId = (int)$pdo->lastInsertId();

            $questions = getQuestionnaireQuestions($pdo, $id);
            if ($questions) {
                $insStmt = $pdo->prepare('INSERT INTO questionnaire_questions (questionnaire_id, question_title, question_type, options, required, sort_order, placeholder, logic_config) VALUES (?,?,?,?,?,?,?,?)');
                foreach ($questions as $q) {
                    $insStmt->execute([$newId, $q['question_title'], $q['question_type'], $q['options'], $q['required'], $q['sort_order'], $q['placeholder'], $q['logic_config'] ?? '']);
                }
            }
            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
        }
    }
    header('Location: questionnaires.php');
    exit;
}

// 导出问卷 JSON
if (isset($_GET['export'])) {
    $exportId = (int)$_GET['export'];
    $exportData = exportQuestionnaireData($pdo, $exportId);
    if ($exportData) {
        $json = json_encode($exportData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="questionnaire_' . $exportId . '_' . date('Ymd_His') . '.json"');
        echo $json;
        exit;
    }
}

// 导出问卷提交数据 CSV
if (isset($_GET['export_csv'])) {
    $qnrId = (int)$_GET['export_csv'];
    $qnr = getQuestionnaireById($pdo, $qnrId);
    if (!$qnr) { header('Location: questionnaires.php'); exit; }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^\x{4e00}-\x{9fa5}a-zA-Z0-9]/u', '_', $qnr['title']) . '_data_' . date('Ymd_His') . '.csv"');
    $bom = chr(0xEF) . chr(0xBB) . chr(0xBF);
    $fp = fopen('php://output', 'w');
    fwrite($fp, $bom);
    // 获取该问卷的题目作为表头
    $questions = getQuestionnaireQuestions($pdo, $qnrId);
    $qHeaders = ['ID', '提交时间'];
    foreach ($questions as $q) {
        if ($q['question_type'] === 'section' || $q['question_type'] === 'pagebreak') continue;
        $qHeaders[] = $q['question_title'];
    }
    fputcsv($fp, $qHeaders);
    // 获取提交数据
    $stmt = $pdo->prepare('SELECT * FROM survey_responses WHERE questionnaire_id = ? ORDER BY created_at DESC');
    $stmt->execute([$qnrId]);
    $responses = $stmt->fetchAll();
    foreach ($responses as $row) {
        $extra = json_decode($row['extra_data'] ?? '{}', true) ?: [];
        $line = [$row['id'], $row['created_at']];
        foreach ($questions as $q) {
            if ($q['question_type'] === 'section' || $q['question_type'] === 'pagebreak') continue;
            $key = 'q_' . $q['id'];
            $val = $extra[$key] ?? '';
            if (is_array($val)) $val = implode(', ', $val);
            $line[] = csvEscape((string)$val);
        }
        fputcsv($fp, $line);
    }
    fclose($fp);
    exit;
}

// 导出问卷提交数据 + 附件 ZIP
if (isset($_GET['export_zip'])) {
    $qnrId = (int)$_GET['export_zip'];
    $qnr = getQuestionnaireById($pdo, $qnrId);
    if (!$qnr) { header('Location: questionnaires.php'); exit; }
    // 收集所有附件
    $stmt = $pdo->prepare('SELECT a.* FROM survey_attachments a JOIN survey_responses r ON a.response_id = r.id WHERE r.questionnaire_id = ? ORDER BY r.id, a.id');
    $stmt->execute([$qnrId]);
    $attachments = $stmt->fetchAll();
    // 生成 CSV
    $csvData = '';
    $questions = getQuestionnaireQuestions($pdo, $qnrId);
    $qHeaders = ['ID', '提交时间'];
    foreach ($questions as $q) {
        if ($q['question_type'] === 'section' || $q['question_type'] === 'pagebreak') continue;
        $qHeaders[] = $q['question_title'];
    }
    $csvData .= implode(',', array_map(function($h) { return '"' . str_replace('"', '""', $h) . '"'; }, $qHeaders)) . "\n";
    $stmt2 = $pdo->prepare('SELECT * FROM survey_responses WHERE questionnaire_id = ? ORDER BY created_at DESC');
    $stmt2->execute([$qnrId]);
    $responses = $stmt2->fetchAll();
    foreach ($responses as $row) {
        $extra = json_decode($row['extra_data'] ?? '{}', true) ?: [];
        $line = [$row['id'], $row['created_at']];
        foreach ($questions as $q) {
            if ($q['question_type'] === 'section' || $q['question_type'] === 'pagebreak') continue;
            $key = 'q_' . $q['id'];
            $val = $extra[$key] ?? '';
            if (is_array($val)) $val = implode(', ', $val);
            $line[] = '"' . str_replace('"', '""', csvEscape((string)$val)) . '"';
        }
        $csvData .= implode(',', $line) . "\n";
    }
    // 创建 ZIP
    $zipName = preg_replace('/[^\x{4e00}-\x{9fa5}a-zA-Z0-9]/u', '_', $qnr['title']) . '_data_' . date('Ymd_His') . '.zip';
    $tmpZip = sys_get_temp_dir() . '/' . uniqid('qnr_zip_') . '.zip';
    $zip = new ZipArchive();
    if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
        $zip->addFromString('data.csv', chr(0xEF) . chr(0xBB) . chr(0xBF) . $csvData);
        foreach ($attachments as $att) {
            $filePath = __DIR__ . '/../' . $att['file_path'];
            if (file_exists($filePath)) {
                $zip->addFile($filePath, 'attachments/' . $att['response_id'] . '/' . $att['original_name']);
            }
        }
        $zip->close();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $zipName . '"');
        header('Content-Length: ' . filesize($tmpZip));
        readfile($tmpZip);
        unlink($tmpZip);
        exit;
    }
    header('Location: questionnaires.php');
    exit;
}

// 快速创建
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['quick_create'])) {
    csrfCheck();
    $title = trim($_POST['title'] ?? '');
    if ($title !== '') {
        $stmt = $pdo->prepare('INSERT INTO questionnaires (title, description) VALUES (?, ?)');
        $stmt->execute([$title, trim($_POST['description'] ?? '')]);
        $newId = (int)$pdo->lastInsertId();
        header('Location: questionnaire_edit.php?id=' . $newId);
        exit;
    }
}

// 导入问卷 JSON
$importError = '';
$importSuccess = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_questionnaire'])) {
    csrfCheck();
    if (isset($_FILES['import_file']) && $_FILES['import_file']['error'] === UPLOAD_ERR_OK) {
        $importContent = file_get_contents($_FILES['import_file']['tmp_name']);
        $importData = json_decode($importContent, true);
        if ($importData && isset($importData['questionnaire'])) {
            try {
                $newId = importQuestionnaireData($pdo, $importData);
                $importSuccess = '问卷导入成功！<a href="questionnaire_edit.php?id=' . $newId . '">点击编辑</a>';
            } catch (Exception $e) {
                $importError = '导入失败：' . htmlspecialchars($e->getMessage());
            }
        } else {
            $importError = '无效的问卷 JSON 文件';
        }
    } else {
        $importError = '请选择一个 JSON 文件上传';
    }
}

$questionnaires = getQuestionnaires($pdo);
$activeQnr = getActiveQuestionnaire($pdo);
$activeId = $activeQnr ? $activeQnr['id'] : 0;

// 统计每个问卷的提交数和分配数
$qnrStats = [];
$stmt = $pdo->query('SELECT questionnaire_id, COUNT(*) as cnt FROM survey_responses WHERE questionnaire_id IS NOT NULL GROUP BY questionnaire_id');
foreach ($stmt->fetchAll() as $row) {
    $qnrStats[$row['questionnaire_id']] = ['responses' => (int)$row['cnt'], 'assignments' => 0, 'completed' => 0];
}
$stmt = $pdo->query('SELECT questionnaire_id, COUNT(*) as total, SUM(CASE WHEN status = "completed" THEN 1 ELSE 0 END) as done FROM questionnaire_assignments GROUP BY questionnaire_id');
foreach ($stmt->fetchAll() as $row) {
    if (!isset($qnrStats[$row['questionnaire_id']])) {
        $qnrStats[$row['questionnaire_id']] = ['responses' => 0, 'assignments' => 0, 'completed' => 0];
    }
    $qnrStats[$row['questionnaire_id']]['assignments'] = (int)$row['total'];
    $qnrStats[$row['questionnaire_id']]['completed'] = (int)$row['done'];
}

$pageTitle = '问卷管理';
$pageSubtitle = '创建和管理调研问卷，设置题目和题型';
$currentPage = 'questionnaires';
require __DIR__ . '/sidebar.php';
?>


<!-- 快速创建 + 导入 合并卡片 -->
<div class="dashboard-card qnr-create-card">
    <div class="card-header qnr-create-header">
        <h3>📋 创建 / 导入问卷</h3>
        <button type="button" class="btn-toggle-import" id="toggleImportBtn" onclick="toggleImportBlock()">
            <span class="btn-icon">📥</span> 导入问卷
        </button>
    </div>
    <div class="card-body">
        <form method="post" class="qnr-create-form">
            <?php echo csrfField(); ?>
            <input type="hidden" name="quick_create" value="1">
            <div class="qnr-create-row">
                <div class="qnr-create-field">
                    <label class="form-label">问卷标题 <span class="required-mark">*</span></label>
                    <input type="text" name="title" class="form-input" required placeholder="例如：2026年度客户满意度调研">
                </div>
                <div class="qnr-create-field qnr-create-desc">
                    <label class="form-label">问卷说明（可选）</label>
                    <input type="text" name="description" class="form-input" placeholder="简要描述本次调研目的，将在首页显示">
                </div>
                <button type="submit" class="submit-btn qnr-create-btn">创建问卷</button>
            </div>
        </form>

        <!-- 导入面板 -->
        <div id="importBlock" class="qnr-import-panel" style="<?php echo ($importError || $importSuccess) ? '' : 'display:none;'; ?>">
            <div class="import-divider"><span>从 JSON 文件导入</span></div>
            <?php if ($importError): ?>
                <div class="error-msg"><?php echo $importError; ?></div>
            <?php endif; ?>
            <?php if ($importSuccess): ?>
                <div class="success-msg"><?php echo $importSuccess; ?></div>
            <?php endif; ?>
            <form method="post" enctype="multipart/form-data" class="qnr-create-row">
                <?php echo csrfField(); ?>
                <input type="hidden" name="import_questionnaire" value="1">
                <div class="qnr-create-field qnr-create-desc">
                    <input type="file" name="import_file" accept=".json" class="form-input" required>
                    <small class="form-hint">支持本系统导出的问卷 JSON 文件</small>
                </div>
                <button type="submit" class="submit-btn qnr-create-btn" style="background:linear-gradient(135deg, #34a853, #1e8e3e);">开始导入</button>
                <button type="button" class="btn-cancel-import" onclick="toggleImportBlock()">取消</button>
            </form>
        </div>
    </div>
</div>

<!-- 统计概览 -->
<div class="qnr-stats-row">
    <div class="qnr-stat-item">
        <span class="qnr-stat-num"><?php echo count($questionnaires); ?></span>
        <span class="qnr-stat-label">问卷总数</span>
    </div>
    <div class="qnr-stat-item">
        <span class="qnr-stat-num" style="color:#1a73e8;"><?php echo $activeQnr ? 1 : 0; ?></span>
        <span class="qnr-stat-label">当前启用</span>
    </div>
    <div class="qnr-stat-item">
        <span class="qnr-stat-num" style="color:#e37400;"><?php echo array_sum(array_column($qnrStats, 'responses')); ?></span>
        <span class="qnr-stat-label">总提交数</span>
    </div>
    <div class="qnr-stat-item">
        <span class="qnr-stat-num" style="color:#34a853;"><?php echo array_sum(array_column($qnrStats, 'completed')); ?></span>
        <span class="qnr-stat-label">已完成分配</span>
    </div>
</div>

<!-- 问卷卡片列表 -->
<div class="qnr-card-list">
    <?php if (empty($questionnaires)): ?>
        <div class="qnr-empty-state">
            <div class="qnr-empty-icon">📋</div>
            <h3>暂无问卷</h3>
            <p>请在上方创建第一份调研问卷</p>
        </div>
    <?php else: ?>
        <?php foreach ($questionnaires as $q): 
            $stat = $qnrStats[$q['id']] ?? ['responses' => 0, 'assignments' => 0, 'completed' => 0];
            $isActive = $q['id'] == $activeId;
        ?>
        <div class="qnr-card <?php echo $isActive ? 'qnr-card-active' : ''; ?>">
            <!-- 左侧：状态指示条 -->
            <div class="qnr-card-indicator <?php echo $isActive ? 'indicator-active' : ''; ?>"></div>
            
            <!-- 主体内容 -->
            <div class="qnr-card-body">
                <div class="qnr-card-top">
                    <div class="qnr-card-info">
                        <div class="qnr-card-title-row">
                            <h4 class="qnr-card-title"><?php echo htmlspecialchars($q['title']); ?></h4>
                            <?php if ($isActive): ?>
                                <span class="qnr-badge qnr-badge-active">● 当前启用</span>
                            <?php else: ?>
                                <span class="qnr-badge qnr-badge-inactive">未启用</span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($q['description'])): ?>
                            <p class="qnr-card-desc"><?php echo htmlspecialchars(mb_strlen($q['description']) > 80 ? mb_substr($q['description'], 0, 80) . '...' : $q['description']); ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="qnr-card-meta">
                        <span class="qnr-meta-item" title="题目数">📝 <?php echo $q['question_count']; ?> 题</span>
                        <span class="qnr-meta-item" title="提交数">📊 <?php echo $stat['responses']; ?> 条</span>
                        <?php if ($stat['assignments'] > 0): ?>
                        <span class="qnr-meta-item" title="分配完成">✅ <?php echo $stat['completed']; ?>/<?php echo $stat['assignments']; ?></span>
                        <?php endif; ?>
                        <span class="qnr-meta-item qnr-meta-time"><?php echo date('Y-m-d', strtotime($q['created_at'])); ?></span>
                    </div>
                </div>

                <!-- 操作按钮区 -->
                <div class="qnr-card-actions">
                    <div class="qnr-actions-left">
                        <a href="questionnaire_edit.php?id=<?php echo $q['id']; ?>" class="qnr-btn qnr-btn-primary">✏️ 编辑题目</a>
                        <?php if (!$isActive): ?>
                            <a href="questionnaires.php?activate=<?php echo $q['id']; ?>" class="qnr-btn qnr-btn-success">✅ 启用</a>
                        <?php else: ?>
                            <a href="questionnaires.php?activate=0" class="qnr-btn qnr-btn-warning">⏸ 停用</a>
                        <?php endif; ?>
                        <a href="questionnaire_assign.php?questionnaire_id=<?php echo $q['id']; ?>" class="qnr-btn qnr-btn-info">👥 分配</a>
                        <a href="questionnaires.php?copy=<?php echo $q['id']; ?>" class="qnr-btn qnr-btn-default">📋 复制</a>
                    </div>
                    <div class="qnr-actions-right">
                        <!-- 数据导出下拉 -->
                        <div class="qnr-dropdown">
                            <button type="button" class="qnr-btn qnr-btn-export" onclick="toggleDropdown(this)">📤 数据导出 ▾</button>
                            <div class="qnr-dropdown-menu">
                                <a href="questionnaires.php?export_csv=<?php echo $q['id']; ?>" class="qnr-dropdown-item">📄 导出提交数据 CSV</a>
                                <a href="questionnaires.php?export_zip=<?php echo $q['id']; ?>" class="qnr-dropdown-item">📦 导出数据+附件 ZIP</a>
                            </div>
                        </div>
                        <!-- 问卷模板导出 -->
                        <a href="questionnaires.php?export=<?php echo $q['id']; ?>" class="qnr-btn qnr-btn-default" title="导出问卷模板 JSON">📤 模板</a>
                        <a href="questionnaire_attachments.php?questionnaire_id=<?php echo $q['id']; ?>" class="qnr-btn qnr-btn-default">📎 附件</a>
                        <a href="questionnaires.php?delete=<?php echo $q['id']; ?>" class="qnr-btn qnr-btn-danger" onclick="return confirm('确定删除此问卷及其所有数据？此操作不可恢复！')">🗑 删除</a>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script>
function toggleImportBlock() {
    var block = document.getElementById('importBlock');
    var btn = document.getElementById('toggleImportBtn');
    if (block.style.display === 'none' || block.style.display === '') {
        block.style.display = 'block';
        btn.style.display = 'none';
    } else {
        block.style.display = 'none';
        btn.style.display = '';
    }
}
function toggleDropdown(btn) {
    var menu = btn.nextElementSibling;
    var isOpen = menu.classList.contains('show');
    // 关闭所有其他下拉
    document.querySelectorAll('.qnr-dropdown-menu.show').forEach(function(m) { m.classList.remove('show'); });
    if (!isOpen) {
        menu.classList.add('show');
    }
}
// 点击其他区域关闭下拉
document.addEventListener('click', function(e) {
    if (!e.target.closest('.qnr-dropdown')) {
        document.querySelectorAll('.qnr-dropdown-menu.show').forEach(function(m) { m.classList.remove('show'); });
    }
});
</script>

<?php require __DIR__ . '/sidebar_close.php'; ?>
