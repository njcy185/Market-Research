<?php
/**
 * 暂存草稿接口 — 保存问卷填写进度到服务器
 * 不强制校验必填项，以 draft 状态入库
 */
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

// 登录校验
if (!isSiteUserLogged()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => '请先登录']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => '请求方式错误']);
    exit;
}

$questionnaireId = isset($_POST['questionnaire_id']) ? (int)$_POST['questionnaire_id'] : 0;
$assignmentId    = isset($_POST['assignment_id']) ? (int)$_POST['assignment_id'] : 0;
$draftId         = isset($_POST['draft_id']) ? (int)$_POST['draft_id'] : 0;

// 检查问卷是否已启用（未启用不允许保存草稿）
if ($questionnaireId > 0) {
    $qnr = getQuestionnaireById($pdo, $questionnaireId);
    if ($qnr && empty($qnr['is_active'])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => '该问卷已关闭，无法保存草稿']);
        exit;
    }
}

// 收集所有表单字段数据
$extraData = [];
$questions = [];

if ($questionnaireId > 0) {
    $questions = getQuestionnaireQuestions($pdo, $questionnaireId);
}

if (empty($questions)) {
    // 兼容旧版 survey_fields
    $legacyFields = getActiveSurveyFields($pdo);
    $questions = array_map(function ($f) {
        return [
            'id'             => $f['id'],
            'question_title' => $f['label'],
            'question_type'  => $f['field_type'],
            'is_legacy'      => true,
            'field_name'     => $f['field_name'],
        ];
    }, $legacyFields);
}

foreach ($questions as $q) {
    $qId    = $q['id'];
    $qType  = $q['question_type'];
    $qTitle = $q['question_title'];
    $isLegacy = !empty($q['is_legacy']);

    if ($qType === 'section' || $qType === 'pagebreak') continue;

    $name  = $isLegacy ? $q['field_name'] : ('q_' . $qId);
    $value = $_POST[$name] ?? '';

    if ($qType === 'checkbox') {
        $value = $_POST[$name] ?? [];
        if (is_array($value)) $value = implode(',', $value);
        else $value = '';
    }

    if ($qType === 'matrix' || $qType === 'sort') {
        $value = is_array($_POST[$name] ?? null) ? json_encode($_POST[$name], JSON_UNESCAPED_UNICODE) : '';
    }

    if ($qType === 'agreement') {
        $value = !empty($_POST[$name]) ? '已同意' : '';
    }

    if ($qType === 'signature') {
        $sigData = $_POST[$name . '_sigdata'] ?? '';
        $value = !empty($sigData) ? '已签字' : '';
    }

    if ($qType === 'agreement_sign') {
        $agreed  = !empty($_POST[$name . '_agree']);
        $sigData = $_POST[$name . '_sigdata'] ?? '';
        $value   = ($agreed && !empty($sigData)) ? '已同意并签字' : ($agreed ? '已同意（未签字）' : '');
    }

    $key = $isLegacy ? $q['field_name'] : ('q_' . $qId);
    $extraData[$key] = [
        'title' => $qTitle,
        'type'  => $qType,
        'value' => $value,
    ];
}

try {
    $pdo->beginTransaction();

    if ($draftId > 0) {
        // 更新已有草稿
        $stmt = $pdo->prepare(
            'UPDATE survey_responses SET extra_data = ?, updated_at = NOW() WHERE id = ? AND status = ?'
        );
        $stmt->execute([
            json_encode($extraData, JSON_UNESCAPED_UNICODE),
            $draftId,
            'draft',
        ]);
        $responseId = $draftId;
    } else {
        // 新建草稿
        $stmt = $pdo->prepare(
            'INSERT INTO survey_responses (questionnaire_id, assignment_id, extra_data, status)
             VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([
            $questionnaireId > 0 ? $questionnaireId : null,
            $assignmentId > 0 ? $assignmentId : null,
            json_encode($extraData, JSON_UNESCAPED_UNICODE),
            'draft',
        ]);
        $responseId = (int)$pdo->lastInsertId();
    }

    $pdo->commit();

    echo json_encode([
        'success'     => true,
        'message'     => '草稿已保存',
        'response_id' => $responseId,
    ]);
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    // 记录错误日志
    $logDir = __DIR__ . '/uploads/logs';
    if (!is_dir($logDir)) @mkdir($logDir, 0755, true);
    $logMsg = '[' . date('Y-m-d H:i:s') . '] ' . $e->getMessage() . "\n";
    $logMsg .= 'File: ' . $e->getFile() . ':' . $e->getLine() . "\n";
    $logMsg .= 'Trace: ' . $e->getTraceAsString() . "\n";
    $logMsg .= "---\n";
    @file_put_contents($logDir . '/save_draft_error.log', $logMsg, FILE_APPEND);

    echo json_encode(['success' => false, 'message' => '保存失败，请稍后再试']);
}
