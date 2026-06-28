<?php
require_once __DIR__ . '/config.php';
requireAdmin();

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$qnr = getQuestionnaireById($pdo, $id);
if (!$qnr) {
    header('Location: questionnaires.php');
    exit;
}

$success = '';
$error = '';

// 更新问卷信息
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_questionnaire'])) {
    csrfCheck();
    $title = trim($_POST['title'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    if ($title !== '') {
        $stmt = $pdo->prepare('UPDATE questionnaires SET title = ?, description = ? WHERE id = ?');
        $stmt->execute([$title, $desc, $id]);
        $qnr = getQuestionnaireById($pdo, $id);
        $success = '问卷信息已保存';
    }
}

// 添加题目
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_question'])) {
    csrfCheck();
    insertQuestion($pdo, $id, $_POST);
    header('Location: questionnaire_edit.php?id=' . $id . '#questions');
    exit;
}

// 编辑题目
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_question'])) {
    csrfCheck();
    $qid = (int)$_POST['edit_question'];
    updateQuestion($pdo, $qid, $_POST);
    header('Location: questionnaire_edit.php?id=' . $id . '#questions');
    exit;
}

// 删除题目
if (isset($_GET['del_q'])) {
    $qid = (int)$_GET['del_q'];
    $stmt = $pdo->prepare('DELETE FROM questionnaire_questions WHERE id = ? AND questionnaire_id = ?');
    $stmt->execute([$qid, $id]);
    header('Location: questionnaire_edit.php?id=' . $id . '#questions');
    exit;
}

// 上移/下移
if (isset($_GET['move'])) {
    $qid = (int)$_GET['move'];
    $dir = $_GET['dir'] ?? 'up';
    $stmt = $pdo->prepare('SELECT * FROM questionnaire_questions WHERE id = ? AND questionnaire_id = ? LIMIT 1');
    $stmt->execute([$qid, $id]);
    $current = $stmt->fetch();
    if ($current) {
        $questions = getQuestionnaireQuestions($pdo, $id);
        $ids = array_column($questions, 'id');
        $pos = array_search($current['id'], $ids);
        if ($pos !== false) {
            $swapPos = $dir === 'up' ? $pos - 1 : $pos + 1;
            if (isset($ids[$swapPos])) {
                $stmt = $pdo->prepare('UPDATE questionnaire_questions SET sort_order = ? WHERE id = ?');
                $stmt->execute([$current['sort_order'], $ids[$swapPos]]);
                $stmt->execute([$questions[$swapPos]['sort_order'], $current['id']]);
            }
        }
    }
    header('Location: questionnaire_edit.php?id=' . $id . '#questions');
    exit;
}

// 编辑现有题目（弹窗表单数据）
$editingQuestion = null;
if (isset($_GET['edit_q'])) {
    $stmt = $pdo->prepare('SELECT * FROM questionnaire_questions WHERE id = ? AND questionnaire_id = ? LIMIT 1');
    $stmt->execute([(int)$_GET['edit_q'], $id]);
    $editingQuestion = $stmt->fetch();
}

$questions = getQuestionnaireQuestions($pdo, $id);
$questionTypes = [
    'text'      => '单行文本',
    'textarea'  => '多行文本',
    'number'    => '数字输入',
    'select'    => '下拉选择',
    'radio'     => '单选题',
    'checkbox'  => '多选题',
    'date'      => '日期时间选择',
    'file'      => '文件上传',
    'agreement_sign' => '协议签署',
    'rating'    => '星级评分',
    'matrix'    => '矩阵量表',
    'sort'      => '排序题',
    'section'   => '问题分类',
    'pagebreak' => '分页分割',
];

function hasOptions($type): bool {
    return in_array($type, ['select','radio','checkbox','sort','matrix','agreement_sign']);
}

function buildFileOptions(array $post): string {
    return json_encode([
        'extensions' => trim($post['file_extensions'] ?? ''),
        'max_count'  => max(1, (int)($post['file_max_count'] ?? 1)),
        'max_size'   => max(0.1, (float)($post['file_max_size'] ?? 5)),
    ], JSON_UNESCAPED_UNICODE);
}

function insertQuestion(PDO $pdo, int $qnrId, array $post): void {
    $type = $post['question_type'] ?? 'text';

    // pagebreak 无需填写标题、选项等信息，自动设空
    if ($type === 'pagebreak') {
        $title = '';
        $options = '';
        $required = 0;
        $placeholder = '';
        $logicConfig = '';
    } else {
        $title = trim($post['question_title'] ?? '');
        $required = !empty($post['required']) ? 1 : 0;
        $placeholder = trim($post['placeholder'] ?? '');
        if ($type === 'file') {
            $options = buildFileOptions($post);
        } else {
            $options = trim($post['options'] ?? '');
        }
        // 逻辑配置（任意题型可选属性）
        $logicConfig = buildLogicConfig($post);
    }

    $maxSort = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM questionnaire_questions WHERE questionnaire_id = ?');
    $maxSort->execute([$qnrId]);
    $sortOrder = (int)$maxSort->fetchColumn();

    $stmt = $pdo->prepare('INSERT INTO questionnaire_questions (questionnaire_id, question_title, question_type, options, required, sort_order, placeholder, logic_config) VALUES (?,?,?,?,?,?,?,?)');
    $stmt->execute([$qnrId, $title, $type, $options, $required, $sortOrder, $placeholder, $logicConfig]);
}

function updateQuestion(PDO $pdo, int $qId, array $post): void {
    $type = $post['question_type'] ?? 'text';

    // pagebreak 无需填写标题、选项等信息，自动设空
    if ($type === 'pagebreak') {
        $title = '';
        $options = '';
        $required = 0;
        $placeholder = '';
        $logicConfig = '';
    } else {
        $title = trim($post['question_title'] ?? '');
        $required = !empty($post['required']) ? 1 : 0;
        $placeholder = trim($post['placeholder'] ?? '');
        if ($type === 'file') {
            $options = buildFileOptions($post);
        } else {
            $options = trim($post['options'] ?? '');
        }
        // 逻辑配置（任意题型可选属性）
        $logicConfig = buildLogicConfig($post);
    }

    $stmt = $pdo->prepare('UPDATE questionnaire_questions SET question_title=?, question_type=?, options=?, required=?, placeholder=?, logic_config=? WHERE id=?');
    $stmt->execute([$title, $type, $options, $required, $placeholder, $logicConfig, $qId]);
}

/**
 * 从 POST 数据构建逻辑配置 JSON
 */
function buildLogicConfig(array $post): string {
    $dependsOn = (int)($post['logic_depends_on'] ?? 0);
    if ($dependsOn <= 0) return '';
    return json_encode([
        'depends_on' => $dependsOn,
        'depends_value' => trim($post['logic_depends_value'] ?? ''),
        'depends_op' => trim($post['logic_depends_op'] ?? 'equals'),
        'auto_score' => !empty($post['logic_auto_score']),
    ], JSON_UNESCAPED_UNICODE);
}

$pageTitle = '编辑问卷';
$pageSubtitle = htmlspecialchars($qnr['title']) . ' · ' . count($questions) . ' 条记录（含分类/分页）';
$currentPage = 'questionnaires';
require __DIR__ . '/sidebar.php';
?>

<?php if ($success): ?>
    <div class="success-msg"><?php echo htmlspecialchars($success); ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="error-msg"><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>

<!-- 问卷基本信息 -->
<div class="dashboard-card" style="margin-bottom:20px;">
    <div class="card-header"><h3>📋 基本信息</h3></div>
    <div class="card-body">
        <form method="post">
            <?php echo csrfField(); ?>
            <input type="hidden" name="save_questionnaire" value="1">
            <div style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap;">
                <div style="flex:1;min-width:200px;">
                    <label class="form-label">问卷标题</label>
                    <input type="text" name="title" value="<?php echo htmlspecialchars($qnr['title']); ?>" class="form-input" required>
                </div>
                <div style="flex:2;min-width:250px;">
                    <label class="form-label">问卷说明</label>
                    <input type="text" name="description" value="<?php echo htmlspecialchars($qnr['description'] ?? ''); ?>" class="form-input" placeholder="首页显示">
                </div>
                <button type="submit" class="submit-btn" style="flex:0 0 auto;padding:12px 24px;">保存信息</button>
            </div>
        </form>
    </div>
</div>

<!-- 题目列表 -->
<div id="questions" class="dashboard-card" style="margin-bottom:20px;">
    <div class="card-header">
        <h3>📝 题目列表 <span class="badge">共 <?php 
                $realCount = 0;
                foreach ($questions as $q) { if (!in_array($q['question_type'], ['section','pagebreak'])) $realCount++; }
                echo $realCount;
            ?> 道</span></h3>
    </div>
    <div class="card-body" style="padding:0;">
        <?php if (empty($questions)): ?>
            <div style="text-align:center;padding:48px 24px;color:#999;border:2px dashed #e0e0e0;border-radius:8px;margin:20px;">
                📋 暂无题目，请在下方添加第一道题目
            </div>
        <?php else: ?>
            <div class="table-wrap" style="border-radius:0;box-shadow:none;">
                <table>
                    <thead>
                        <tr>
                            <th style="width:60px;">序号</th>
                            <th>题目</th>
                            <th style="width:100px;">题型</th>
                            <th style="width:60px;">必填</th>
                            <th style="width:220px;">操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($questions as $idx => $q): 
                            $isSection = $q['question_type'] === 'section';
                            $isPagebreak = $q['question_type'] === 'pagebreak';
                            $isAgreementSign = $q['question_type'] === 'agreement_sign';
                            $hasLogic = parseLogicConfig($q['logic_config'] ?? '') !== null;
                        ?>
                            <tr style="<?php echo $isSection ? 'background:#f0f4ff;border-left:4px solid #1a73e8;' : ($isPagebreak ? 'background:#fafafa;border-left:4px solid #ccc;opacity:0.75;border-top:2px dashed #e0e0e0;border-bottom:2px dashed #e0e0e0;' : ($isAgreementSign ? 'background:#e8f5e9;border-left:4px solid #2e7d32;' : ($hasLogic ? 'background:#fff8e1;border-left:4px solid #ffc107;' : ''))); ?>">
                                <td><?php echo $isPagebreak ? '<span style="color:#bbb;">—</span>' : ($idx + 1); ?></td>
                                <td>
                                    <?php if ($isPagebreak): ?>
                                        <em style="color:#aaa;">— 分页分割线 —</em>
                                    <?php else: ?>
                                        <strong style="<?php echo $isSection ? 'font-size:15px;' : ''; ?>"><?php echo htmlspecialchars($q['question_title']); ?></strong>
                                        <?php if ($isSection && !empty($q['options'])): ?>
                                            <br><small style="color:#666;"><?php echo htmlspecialchars($q['options']); ?></small>
                                        <?php elseif ($isAgreementSign && !empty($q['options'])): ?>
                                            <br><small style="color:#555;">📄 协议：<?php echo htmlspecialchars(mb_strlen($q['options']) > 80 ? mb_substr($q['options'], 0, 80) . '...' : $q['options']); ?></small>
                                        <?php elseif (!$isSection && !$isPagebreak && !empty($q['options'])): ?>
                                            <?php $opts = parseFieldOptions($q['options']); ?>
                                            <br><small style="color:#888;">选项：<?php echo htmlspecialchars(implode(' | ', array_map(fn($o) => $o['label'], $opts))); ?></small>
                                        <?php endif; ?>
                                        <?php if ($hasLogic): ?>
                                            <?php $dep = parseLogicConfig($q['logic_config']); ?>
                                            <br><small style="color:#e37400;">🔗 条件：题目 #<?php echo (int)$dep['depends_on']; ?> <?php echo htmlspecialchars($dep['depends_op'] ?? 'equals'); ?> "<?php echo htmlspecialchars($dep['depends_value'] ?? ''); ?>"</small>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="type-tag" style="<?php echo $isSection ? 'background:#1a73e8;color:#fff;' : ($isPagebreak ? 'background:#e0e0e0;color:#888;' : ($isAgreementSign ? 'background:#2e7d32;color:#fff;' : '')); ?>"><?php echo $questionTypes[$q['question_type']] ?? $q['question_type']; ?></span>
                                    <?php if ($isPagebreak): ?><br><small style="color:#bbb;font-size:11px;">非问答题</small><?php endif; ?>
                                </td>
                                <td><?php echo $isPagebreak ? '<span style="color:#ccc;">—</span>' : ($q['required'] ? '<span style="color:#e53935;font-weight:600;">是</span>' : '<span style="color:#aaa;">否</span>'); ?></td>
                                <td class="action-btns">
                                    <a href="?id=<?php echo $id; ?>&move=<?php echo $q['id']; ?>&dir=up#questions">↑上移</a>
                                    <a href="?id=<?php echo $id; ?>&move=<?php echo $q['id']; ?>&dir=down#questions">↓下移</a>
                                    <?php if ($isPagebreak): ?>
                                        <span style="color:#ccc;cursor:not-allowed;">编辑</span>
                                    <?php else: ?>
                                        <a href="?id=<?php echo $id; ?>&edit_q=<?php echo $q['id']; ?>#add-form">编辑</a>
                                    <?php endif; ?>
                                    <a href="?id=<?php echo $id; ?>&del_q=<?php echo $q['id']; ?>" class="btn-del" onclick="return confirm('确定删除？')">删除</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- 添加/编辑题目 -->
<div id="add-form" class="dashboard-card">
    <div class="card-header">
        <h3><?php echo $editingQuestion ? '✏️ 编辑题目' : '➕ 添加题目'; ?></h3>
    </div>
    <div class="card-body">
        <form method="post">
            <?php echo csrfField(); ?>
            <input type="hidden" name="<?php echo $editingQuestion ? 'edit_question' : 'add_question'; ?>" value="<?php echo $editingQuestion ? $editingQuestion['id'] : '1'; ?>">

            <div id="titlePlaceholderRow" style="display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:16px;<?php echo ($editingQuestion && $editingQuestion['question_type'] === 'pagebreak') ? 'display:none;' : ''; ?>">
                <div>
                    <label class="form-label">题目标题</label>
                    <input type="text" name="question_title" id="questionTitleInput" value="<?php echo $editingQuestion ? htmlspecialchars($editingQuestion['question_title']) : ''; ?>" class="form-input" <?php echo ($editingQuestion && $editingQuestion['question_type'] === 'pagebreak') ? '' : 'required'; ?> placeholder="例如：您对我们的服务满意吗？">
                </div>
                <div>
                    <label class="form-label">题型</label>
                    <select name="question_type" class="form-select" id="questionTypeSelect" onchange="toggleOptionsField()">
                        <?php foreach ($questionTypes as $val => $label): ?>
                            <option value="<?php echo $val; ?>" <?php echo ($editingQuestion ? $editingQuestion['question_type'] : '') === $val ? 'selected' : ''; ?>><?php echo $label; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div id="placeholderReqRow" style="display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:16px;<?php echo ($editingQuestion && $editingQuestion['question_type'] === 'pagebreak') ? 'display:none;' : ''; ?>">
                <div>
                    <label class="form-label">输入提示</label>
                    <input type="text" name="placeholder" value="<?php echo $editingQuestion ? htmlspecialchars($editingQuestion['placeholder'] ?? '') : ''; ?>" class="form-input" placeholder="留空则使用默认提示文字">
                </div>
                <div style="display:flex;align-items:flex-end;gap:12px;">
                    <label style="display:flex;align-items:center;gap:6px;cursor:pointer;font-size:14px;">
                        <input type="checkbox" name="required" value="1" <?php echo ($editingQuestion && $editingQuestion['required']) ? 'checked' : ''; ?> style="width:18px;height:18px;">
                        此题必填
                    </label>
                </div>
            </div>

            <div id="optionsRow" style="margin-bottom:16px;<?php echo ($editingQuestion && hasOptions($editingQuestion['question_type'])) ? '' : 'display:none;'; ?>">
                <label class="form-label" id="optionsLabel">
                    选项 <small style="color:#999;font-weight:400;">（竖线分隔，格式：标签:值|标签:值）</small>
                </label>
                <input type="text" name="options" id="optionsInput" value="<?php echo $editingQuestion ? htmlspecialchars($editingQuestion['options']) : ''; ?>" class="form-input" placeholder="例如：非常满意:5|满意:4|一般:3|不满意:2|非常不满意:1">
                <small style="display:block;margin-top:4px;color:#999;" id="optionsHint">
                    select/radio/checkbox/sort：设置选项 | matrix：设置矩阵行
                </small>
            </div>

            <!-- section 分类标题：仅显示居中标题，无需额外配置 -->
            <div id="sectionDescRow" style="margin-bottom:16px;<?php echo ($editingQuestion && $editingQuestion['question_type'] === 'section') ? '' : 'display:none;'; ?>">
                <small style="display:block;padding:10px 14px;background:#f0f4ff;border-radius:8px;color:#1a73e8;border:1px solid #d4e4fc;">
                    💡 问题分类仅作为视觉分组标题在前端居中显示，不会分割页面，也不需要额外配置。
                </small>
            </div>

            <!-- pagebreak 分页：无需任何配置 -->
            <div id="pagebreakRow" style="margin-bottom:16px;<?php echo ($editingQuestion && $editingQuestion['question_type'] === 'pagebreak') ? '' : 'display:none;'; ?>">
                <small style="display:block;padding:12px 14px;background:#fafafa;border-radius:8px;color:#888;border:1px solid #e8e8e8;text-align:center;">
                    📄 分页分割仅作为页面上下页标识，不作为问答题型，无需填写任何内容。
                </small>
            </div>

            <!-- 逻辑配置（任意题型可选属性） -->
            <?php
            $logicCfg = ['depends_on' => 0, 'depends_value' => '', 'depends_op' => 'equals', 'auto_score' => false];
            if ($editingQuestion && !empty($editingQuestion['logic_config'])) {
                $parsed = json_decode($editingQuestion['logic_config'], true);
                if (is_array($parsed)) $logicCfg = array_merge($logicCfg, $parsed);
            }
            $hasLogic = $logicCfg['depends_on'] > 0;
            ?>
            <div id="logicConfigRow" style="margin-bottom:16px;">
                <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px;cursor:pointer;" onclick="var panel=document.getElementById('logicConfigPanel'); var arrow=document.getElementById('logicToggleArrow'); if(panel.style.display==='none'){panel.style.display='';arrow.textContent='▼';}else{panel.style.display='none';arrow.textContent='▶';}">
                    <span id="logicToggleArrow" style="font-size:11px;color:#888;"><?php echo $hasLogic ? '▼' : '▶'; ?></span>
                    <span style="font-size:13px;font-weight:600;color:#555;">🔗 条件显示逻辑</span>
                    <span style="font-size:11px;color:#999;">（可选，任意题型均适用）</span>
                    <?php if ($hasLogic): ?>
                        <span style="font-size:11px;background:#fff8e1;color:#e37400;padding:2px 8px;border-radius:4px;">已设置</span>
                    <?php endif; ?>
                </div>
                <div id="logicConfigPanel" style="padding:14px 16px;background:#fafbfc;border:1.5px solid #e0e4e8;border-radius:10px;<?php echo $hasLogic ? '' : 'display:none;'; ?>">
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
                        <div>
                            <label style="font-size:12px;color:#666;display:block;margin-bottom:4px;">依赖题目</label>
                            <select name="logic_depends_on" id="logic_depends_on" class="form-select" style="font-size:13px;">
                                <option value="0">-- 无条件显示 --</option>
                                <?php foreach ($questions as $prevQ): if ($prevQ['question_type'] === 'section' || $prevQ['question_type'] === 'pagebreak' || ($editingQuestion && $prevQ['id'] === $editingQuestion['id'])) continue; ?>
                                    <option value="<?php echo $prevQ['id']; ?>" <?php echo $logicCfg['depends_on'] === (int)$prevQ['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars(mb_strlen($prevQ['question_title']) > 25 ? mb_substr($prevQ['question_title'], 0, 25) . '...' : $prevQ['question_title']); ?>
                                        (ID:<?php echo $prevQ['id']; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small style="font-size:10px;color:#999;">选择此题目依赖的前置题目（仅限排在前面的题目）</small>
                        </div>
                        <div>
                            <label style="font-size:12px;color:#666;display:block;margin-bottom:4px;">触发值</label>
                            <input type="text" name="logic_depends_value" id="logic_depends_value" value="<?php echo htmlspecialchars($logicCfg['depends_value']); ?>" class="form-input" style="font-size:13px;" placeholder="如：是、同意、选项A">
                            <small style="font-size:10px;color:#999;">当前置题目回答与此值匹配时，本题才显示</small>
                        </div>
                    </div>
                    <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                        <label style="font-size:12px;color:#666;">比较方式：</label>
                        <select name="logic_depends_op" class="form-select" style="width:auto;font-size:12px;padding:4px 8px;">
                            <option value="equals" <?php echo $logicCfg['depends_op'] === 'equals' ? 'selected' : ''; ?>>等于</option>
                            <option value="not_equals" <?php echo $logicCfg['depends_op'] === 'not_equals' ? 'selected' : ''; ?>>不等于</option>
                            <option value="contains" <?php echo $logicCfg['depends_op'] === 'contains' ? 'selected' : ''; ?>>包含</option>
                        </select>
                        <label style="font-size:12px;color:#666;margin-left:10px;">快速填充：</label>
                        <button type="button" class="qnr-btn qnr-btn-default" style="padding:4px 10px;font-size:11px;" onclick="document.getElementById('logic_depends_value').value='是'; return false;">是</button>
                        <button type="button" class="qnr-btn qnr-btn-default" style="padding:4px 10px;font-size:11px;" onclick="document.getElementById('logic_depends_value').value='同意'; return false;">同意</button>
                    </div>
                    <div style="margin-top:10px;padding-top:10px;border-top:1px solid #e8eaed;">
                        <label style="display:flex;align-items:center;gap:6px;font-size:12px;color:#666;cursor:pointer;">
                            <input type="checkbox" name="logic_auto_score" value="1" <?php echo !empty($logicCfg['auto_score']) ? 'checked' : ''; ?> style="width:16px;height:16px;">
                            启用自动评分（选项值将作为得分累加）
                        </label>
                    </div>
                </div>
            </div>

            <!-- 文件上传专属配置（仅 file 题型显示） -->
            <div id="fileConfigRow" style="display:<?php echo ($editingQuestion && $editingQuestion['question_type'] === 'file') ? 'block' : 'none'; ?>; margin-bottom:16px; padding:14px 16px; background:#f9fafb; border:1.5px solid #e0e4e8; border-radius:10px;">
                <label class="form-label" style="margin-bottom:10px;">📎 文件上传限制配置</label>
                <?php
                    $fileCfg = ($editingQuestion && $editingQuestion['question_type'] === 'file')
                        ? parseFileUploadConfig($editingQuestion['options'])
                        : ['extensions' => '', 'max_count' => 1, 'max_size' => 5];
                ?>
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;">
                    <div>
                        <label style="font-size:12px;color:#666;display:block;margin-bottom:4px;">允许文件类型</label>
                        <input type="text" name="file_extensions" id="file_extensions" value="<?php echo htmlspecialchars($fileCfg['extensions']); ?>" class="form-input" placeholder="如：pdf,jpg,png,doc" style="padding:8px 10px;font-size:13px;">
                        <small style="font-size:11px;color:#999;">逗号分隔扩展名，留空不限</small>
                    </div>
                    <div>
                        <label style="font-size:12px;color:#666;display:block;margin-bottom:4px;">最大文件数</label>
                        <input type="number" name="file_max_count" id="file_max_count" value="<?php echo (int)$fileCfg['max_count']; ?>" class="form-input" min="1" max="20" style="padding:8px 10px;font-size:13px;">
                        <small style="font-size:11px;color:#999;">1~20，默认 1</small>
                    </div>
                    <div>
                        <label style="font-size:12px;color:#666;display:block;margin-bottom:4px;">单文件大小上限 (MB)</label>
                        <input type="number" name="file_max_size" id="file_max_size" value="<?php echo (float)$fileCfg['max_size']; ?>" class="form-input" min="0.1" step="0.1" style="padding:8px 10px;font-size:13px;">
                        <small style="font-size:11px;color:#999;">默认 5 MB</small>
                    </div>
                </div>
                <small style="display:block;margin-top:8px;color:#888;">此配置将自动保存为 JSON 格式到选项字段</small>
            </div>

            <div style="display:flex;gap:12px;align-items:center;">
                <button type="submit" class="submit-btn" style="flex:0 0 auto;padding:10px 28px;"><?php echo $editingQuestion ? '保存修改' : '添加题目'; ?></button>
                <?php if ($editingQuestion): ?>
                    <a href="?id=<?php echo $id; ?>#questions" class="action-link">取消编辑</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- 题型说明 -->
<div class="dashboard-card" style="margin-top:20px;">
    <div class="card-header"><h3>📖 支持题型说明</h3></div>
    <div class="card-body">
        <div class="type-grid">
            <?php foreach ($questionTypes as $val => $label): ?>
                <div class="type-item">
                    <strong><?php echo $label; ?></strong>
                    <span class="type-code"><?php echo $val; ?></span>
                    <?php if ($val === 'agreement_sign'): ?><span class="tag" style="background:#e8f5e9;color:#2e7d32;">协议+签字</span><?php endif; ?>
                    <?php if (hasOptions($val)): ?><span class="tag tag-blue">需选项</span><?php endif; ?>
                    <?php if ($val === 'section'): ?><span class="tag" style="background:#e8f0fe;color:#1a73e8;">非题型 · 分类标题</span><?php endif; ?>
                    <?php if ($val === 'pagebreak'): ?><span class="tag" style="background:#f5f5f5;color:#888;">非题型 · 分页标识</span><?php endif; ?>
                    <?php if ($val === 'radio' || $val === 'checkbox' || $val === 'select'): ?><span class="tag" style="background:#fff8e1;color:#e37400;">支持条件逻辑</span><?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<script>
function toggleOptionsField() {
    var sel = document.getElementById('questionTypeSelect');
    var row = document.getElementById('optionsRow');
    var fileRow = document.getElementById('fileConfigRow');
    var sectionRow = document.getElementById('sectionDescRow');
    var pagebreakRow = document.getElementById('pagebreakRow');
    var logicRow = document.getElementById('logicConfigRow');
    var titleRow = document.getElementById('titlePlaceholderRow');
    var placeholderReqRow = document.getElementById('placeholderReqRow');
    var titleInput = document.getElementById('questionTitleInput');
    var optsLabel = document.getElementById('optionsLabel');
    var optsInput = document.getElementById('optionsInput');
    var optsHint = document.getElementById('optionsHint');
    var needsOpts = ['select','radio','checkbox','sort','matrix','agreement_sign'].indexOf(sel.value) !== -1;
    var isFile = sel.value === 'file';
    var isSection = sel.value === 'section';
    var isPagebreak = sel.value === 'pagebreak';
    var isAgreementSign = sel.value === 'agreement_sign';
    row.style.display = needsOpts ? '' : 'none';
    fileRow.style.display = isFile ? 'block' : 'none';
    sectionRow.style.display = isSection ? '' : 'none';
    pagebreakRow.style.display = isPagebreak ? '' : 'none';
    // 逻辑配置面板始终显示（任意题型可用）
    if (logicRow) logicRow.style.display = isPagebreak ? 'none' : '';

    // agreement_sign 选项改为协议内容
    if (isAgreementSign) {
        optsLabel.innerHTML = '协议内容 <small style="color:#999;font-weight:400;">（前端显示并需用户确认签字）</small>';
        optsInput.placeholder = '请输入协议正文内容，支持多行文本...';
        optsHint.textContent = '协议签署题型：用户需阅读协议、勾选确认并在下方手写签名。';
    } else {
        optsLabel.innerHTML = '选项 <small style="color:#999;font-weight:400;">（竖线分隔，格式：标签:值|标签:值）</small>';
        optsInput.placeholder = '例如：非常满意:5|满意:4|一般:3|不满意:2|非常不满意:1';
        optsHint.textContent = 'select/radio/checkbox/sort：设置选项 | matrix：设置矩阵行';
    }

    // pagebreak 无需填写标题、提示等，隐藏相关字段
    if (isPagebreak) {
        titleRow.style.display = 'none';
        placeholderReqRow.style.display = 'none';
        if (titleInput) titleInput.removeAttribute('required');
    } else {
        titleRow.style.display = '';
        placeholderReqRow.style.display = '';
        if (titleInput) titleInput.setAttribute('required', '');
    }
}
</script>

<?php require __DIR__ . '/sidebar_close.php'; ?>
