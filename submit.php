<?php
require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index');
}

$errors = [];
$extraData = [];
$fileQuestionIds = [];
$signatureQuestionIds = []; // 签字题 ID 列表

// 提前检测是否为重新提交（后续校验需用到）
$existingResponseId = isset($_POST['response_id']) ? (int)$_POST['response_id'] : 0;
$isResubmit = $existingResponseId > 0;

// 获取问题列表（优先问卷模式，兼容旧版字段模式）
$questionnaireId = isset($_POST['questionnaire_id']) ? (int)$_POST['questionnaire_id'] : 0;
$usingQuestionnaire = false;

if ($questionnaireId > 0) {
    $questions = getQuestionnaireQuestions($pdo, $questionnaireId);
    if (!empty($questions)) $usingQuestionnaire = true;
}

if (!$usingQuestionnaire) {
    // 兼容旧版 survey_fields
    $legacyFields = getActiveSurveyFields($pdo);
    $questions = array_map(function ($f) {
        return [
            'id'             => $f['id'],
            'question_title'  => $f['label'],
            'question_type'  => $f['field_type'],
            'required'       => $f['required'],
            'is_legacy'      => true,
            'field_name'     => $f['field_name'],
        ];
    }, $legacyFields);
}

foreach ($questions as $q) {
    $qId = $q['id'];
    $qType = $q['question_type'];
    $qTitle = $q['question_title'];
    $qRequired = $q['required'];
    $isLegacy = !empty($q['is_legacy']);

    // 跳过分隔符和分页标记
    if ($qType === 'section' || $qType === 'pagebreak') continue;

    $name = $isLegacy ? $q['field_name'] : ('q_' . $qId);
    $value = $_POST[$name] ?? '';

    // 逻辑配置：检查依赖条件，若未满足则跳过必填校验
    $isLogicVisible = true;
    $logicCfg = parseLogicConfig($q['logic_config'] ?? '');
    if ($logicCfg !== null && !$isLegacy) {
        $depQId = (int)$logicCfg['depends_on'];
        $depVal = $logicCfg['depends_value'];
        $depOp = $logicCfg['depends_op'] ?? 'equals';
        $depName = 'q_' . $depQId;
        $depAnswer = $_POST[$depName] ?? '';
        if (is_array($depAnswer)) $depAnswer = implode(',', $depAnswer);
        if ($depOp === 'equals') $isLogicVisible = ($depAnswer === $depVal);
        elseif ($depOp === 'not_equals') $isLogicVisible = ($depAnswer !== $depVal);
        elseif ($depOp === 'contains') $isLogicVisible = (strpos((string)$depAnswer, $depVal) !== false);
    }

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
        $agreed = !empty($_POST[$name . '_agree']);
        $sigData = $_POST[$name . '_sigdata'] ?? '';
        $value = ($agreed && !empty($sigData)) ? '已同意并签字' : ($agreed ? '已同意（未签字）' : '');
    }

    if ($qType === 'rating') {
        $value = $_POST[$name] ?? '';
    }

    // 校验必填（逻辑题隐藏时跳过）
    if ($qRequired && $isLogicVisible) {
        $empty = is_string($value) ? trim($value) === '' : empty($value);
        // 协议签署特殊校验：需同时满足同意协议 + 签名
        if ($qType === 'agreement_sign') {
            $agreed = !empty($_POST[$name . '_agree']);
            $sigData = $_POST[$name . '_sigdata'] ?? '';
            $empty = !$agreed || empty($sigData);
            // 重新提交时如已有旧签名则跳过必填校验
            if ($empty && $isResubmit) {
                $empty = false; // 旧数据在后续合并逻辑中保留
            }
        }

        // 签字题特殊校验
        if ($qType === 'signature') {
            $sigData = $_POST[$name . '_sigdata'] ?? '';
            $empty = empty($sigData);
            // 重新提交时如已有旧签名则跳过必填校验
            if ($empty && $isResubmit) {
                $empty = false;
            }
        }
        // 文件题必填校验
        if ($qType === 'file') {
            $empty = true;
            $fileKey = 'q_' . $qId;
            // 重新提交时检查是否已有旧附件
            if ($isResubmit && $existingResponseId > 0) {
                $chkStmt = $pdo->prepare('SELECT COUNT(*) as cnt FROM survey_attachments WHERE response_id = ? AND field_name = ? AND field_name NOT LIKE ?');
                $chkStmt->execute([$existingResponseId, $fileKey, '%_thumb']);
                $oldCnt = (int)$chkStmt->fetchColumn();
                if ($oldCnt > 0) {
                    $empty = false; // 已有旧文件，跳过必填校验
                }
            }
            if ($empty && isset($_FILES[$fileKey])) {
                $raw = $_FILES[$fileKey];
                if (is_array($raw['name'])) {
                    foreach ($raw['error'] as $errCode) {
                        if ($errCode === UPLOAD_ERR_OK) { $empty = false; break; }
                    }
                } elseif ($raw['error'] === UPLOAD_ERR_OK) {
                    $empty = false;
                }
            }
        }
        if ($empty) {
            $errors[] = $qTitle . ' 为必填项';
        }
    }

    // 文件题服务端校验
    if ($qType === 'file' && !$isLegacy) {
        $fileCfg = parseFileUploadConfig($q['options'] ?? '');
        $fileQuestionIds[$qId] = $fileCfg;
        $fileKey = 'q_' . $qId;
        if (isset($_FILES[$fileKey])) {
            $allowedExts = [];
            if (!empty($fileCfg['extensions'])) {
                $allowedExts = array_map('trim', explode(',', $fileCfg['extensions']));
            }
            $maxCount = $fileCfg['max_count'];
            $maxBytes = $fileCfg['max_size'] * 1024 * 1024;

            $raw = $_FILES[$fileKey];
            $fileNames = is_array($raw['name']) ? $raw['name'] : [$raw['name']];
            $fileSizes = is_array($raw['size']) ? $raw['size'] : [$raw['size']];
            $fileErrors = is_array($raw['error']) ? $raw['error'] : [$raw['error']];
            $uploadedCount = 0;
            foreach ($fileErrors as $i => $errCode) {
                if ($errCode === UPLOAD_ERR_OK) $uploadedCount++;
            }
            if ($uploadedCount > $maxCount) {
                $errors[] = $qTitle . ' 最多上传 ' . $maxCount . ' 个文件，当前 ' . $uploadedCount . ' 个';
            }
            foreach ($fileErrors as $i => $errCode) {
                if ($errCode !== UPLOAD_ERR_OK) continue;
                $fname = $fileNames[$i];
                $fsize = $fileSizes[$i];
                $ext = strtolower(pathinfo($fname, PATHINFO_EXTENSION));
                if ($fsize > $maxBytes) {
                    $errors[] = '文件 "' . $fname . '" 超过 ' . $fileCfg['max_size'] . ' MB 上限';
                }
                if (!empty($allowedExts) && !in_array($ext, $allowedExts, true)) {
                    $errors[] = '文件 "' . $fname . '" 类型不支持，允许：' . implode(', ', $allowedExts);
                }
            }
        }
    }

    // 存入 extra_data
    $key = $isLegacy ? $q['field_name'] : ('q_' . $qId);
    $extraData[$key] = [
        'title' => $qTitle,
        'type'  => $qType,
        'value' => $value,
    ];

    if (($qType === 'signature' || $qType === 'agreement_sign') && !$isLegacy) {
        $sigData = $_POST[$name . '_sigdata'] ?? '';
        if (!empty($sigData)) {
            $signatureQuestionIds[$qId] = [
                'sigdata' => $sigData,
                'title'   => $qTitle,
                'options' => $q['options'] ?? '',
                'type'    => $qType,
            ];
        }
    }
}

if (!empty($errors)) {
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>提交失败</title><link rel="stylesheet" href="style.css"></head><body><div class="page-wrap"><div class="error-box"><h2>提交失败</h2><ul>';
    foreach ($errors as $e) echo '<li>' . htmlspecialchars($e) . '</li>';
    echo '</ul><a href="' . url('index') . '" class="submit-btn" style="display:inline-block;text-decoration:none;">返回重新填写</a></div></div></body></html>';
    exit;
}

// 检测用户是否通过分配提交
$assignmentId = 0;
if (isSiteUserLogged() && $questionnaireId > 0) {
    $userId = $_SESSION['site_user_id'] ?? 0;
    // 同时检查问卷是否启用
    $stmt = $pdo->prepare('SELECT a.id FROM questionnaire_assignments a JOIN questionnaires q ON a.questionnaire_id = q.id WHERE a.questionnaire_id = ? AND a.user_id = ? AND a.status = ? AND q.is_active = 1 LIMIT 1');
    $stmt->execute([$questionnaireId, $userId, 'pending']);
    $assignment = $stmt->fetch();
    if ($assignment) {
        $assignmentId = (int)$assignment['id'];
    }
}

// 问卷提交权限校验
if ($questionnaireId > 0 && $assignmentId === 0) {
    $chkStmt = $pdo->prepare('SELECT is_active, title FROM questionnaires WHERE id = ?');
    $chkStmt->execute([$questionnaireId]);
    $chkQnr = $chkStmt->fetch();

    if ($chkQnr && empty($chkQnr['is_active'])) {
        // 问卷已关闭
        echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>提交失败</title><link rel="stylesheet" href="style.css"></head><body><div class="page-wrap"><div class="error-box"><h2>提交失败</h2><p>该问卷已被管理员关闭，无法提交。</p><a href="' . url('user/index') . '" class="submit-btn" style="display:inline-block;text-decoration:none;">返回用户中心</a></div></div></body></html>';
        exit;
    }

    if ($chkQnr && !empty($chkQnr['is_active'])) {
        // 问卷启用了但用户无有效分配，可能是：未登录 / 已提交过 / 未被分配
        if (!isSiteUserLogged()) {
            echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>提交失败</title><link rel="stylesheet" href="style.css"></head><body><div class="page-wrap"><div class="error-box"><h2>提交失败</h2><p>请先登录后再提交问卷。</p><a href="' . url('user/login') . '" class="submit-btn" style="display:inline-block;text-decoration:none;">前往登录</a></div></div></body></html>';
        } else {
            echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>提交失败</title><link rel="stylesheet" href="style.css"></head><body><div class="page-wrap"><div class="error-box"><h2>提交失败</h2><p>您没有有效的问卷提交权限，可能原因：<br>1. 该问卷未分配给您<br>2. 您已提交过该问卷</p><a href="' . url('user/index') . '" class="submit-btn" style="display:inline-block;text-decoration:none;">返回用户中心</a></div></div></body></html>';
        }
        exit;
    }

    // 问卷不存在
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>提交失败</title><link rel="stylesheet" href="style.css"></head><body><div class="page-wrap"><div class="error-box"><h2>提交失败</h2><p>问卷不存在。</p><a href="' . url('index') . '" class="submit-btn" style="display:inline-block;text-decoration:none;">返回首页</a></div></div></body></html>';
    exit;
}

// 重新提交时，合并旧数据：签名信息保留原始，其余字段仅替换有变更的
if ($isResubmit) {
    $oldStmt = $pdo->prepare('SELECT extra_data FROM survey_responses WHERE id = ?');
    $oldStmt->execute([$existingResponseId]);
    $oldRow = $oldStmt->fetch();
    $oldExtraData = [];
    if ($oldRow && !empty($oldRow['extra_data'])) {
        $oldExtraData = json_decode($oldRow['extra_data'], true) ?: [];
    }
    // 签名、文件类型字段始终保留旧数据
    foreach ($oldExtraData as $key => $oldVal) {
        $oldType = $oldVal['type'] ?? '';
        if (in_array($oldType, ['signature', 'agreement_sign', 'file'])) {
            $extraData[$key] = $oldVal;
        }
    }
    // 对于旧数据中存在但新表单未提交的字段（如 unchecked checkbox），保留旧值
    foreach ($oldExtraData as $key => $oldVal) {
        if (!isset($extraData[$key])) {
            $extraData[$key] = $oldVal;
        }
    }
}

// 插入或更新记录
$pdo->beginTransaction();
try {
    if ($isResubmit) {
        // 重新提交：更新已有记录
        $stmt = $pdo->prepare(
            'UPDATE survey_responses SET name = ?, phone = ?, email = ?, company = ?, industry = ?, budget = ?, need = ?, rating = ?, source = ?, extra_data = ?, status = ? WHERE id = ?'
        );
        $stmt->execute([
            $_POST['name'] ?? '',
            $_POST['phone'] ?? '',
            $_POST['email'] ?? '',
            $_POST['company'] ?? '',
            $_POST['industry'] ?? '',
            $_POST['budget'] ?? '',
            $_POST['need'] ?? '',
            $_POST['rating'] ?? '',
            $_POST['source'] ?? '',
            json_encode($extraData, JSON_UNESCAPED_UNICODE),
            'submitted',
            $existingResponseId,
        ]);
        $responseId = $existingResponseId;
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO survey_responses (questionnaire_id, assignment_id, name, phone, email, company, industry, budget, need, rating, source, extra_data, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $questionnaireId > 0 ? $questionnaireId : null,
            $assignmentId > 0 ? $assignmentId : null,
            $_POST['name'] ?? '',
            $_POST['phone'] ?? '',
            $_POST['email'] ?? '',
            $_POST['company'] ?? '',
            $_POST['industry'] ?? '',
            $_POST['budget'] ?? '',
            $_POST['need'] ?? '',
            $_POST['rating'] ?? '',
            $_POST['source'] ?? '',
            json_encode($extraData, JSON_UNESCAPED_UNICODE),
            'submitted',
        ]);
        $responseId = (int)$pdo->lastInsertId();
    }

    // 完成分配
    if ($assignmentId > 0) {
        completeAssignment($pdo, $assignmentId);
    }

    $uploadDir = getUploadDir($questionnaireId > 0 ? $questionnaireId : 0);

    // 文件上传（服务端校验已在前面完成，此处仅执行上传）
    foreach ($fileQuestionIds as $qId => $fileCfg) {
        $fileKey = 'q_' . $qId;
        if (!isset($_FILES[$fileKey])) continue;

        // 归一化为文件数组
        $files = [];
        $raw = $_FILES[$fileKey];
        if (is_array($raw['name'])) {
            for ($i = 0; $i < count($raw['name']); $i++) {
                if ($raw['error'][$i] !== UPLOAD_ERR_OK) continue;
                $files[] = ['name' => $raw['name'][$i], 'tmp_name' => $raw['tmp_name'][$i], 'size' => $raw['size'][$i]];
            }
        } elseif ($raw['error'] === UPLOAD_ERR_OK) {
            $files[] = ['name' => $raw['name'], 'tmp_name' => $raw['tmp_name'], 'size' => $raw['size']];
        }

        // 二次防御：数量截断
        $files = array_slice($files, 0, $fileCfg['max_count']);

        // 重新提交时的附件处理
        if ($isResubmit) {
            // 1. 处理用户明确删除的文件
            $deletedIdsKey = $fileKey . '_deleted_ids';
            if (!empty($_POST[$deletedIdsKey])) {
                $deletedIds = array_map('intval', array_filter(explode(',', $_POST[$deletedIdsKey])));
                if (!empty($deletedIds)) {
                    $placeholders = implode(',', array_fill(0, count($deletedIds), '?'));
                    $delStmt = $pdo->prepare("SELECT id, file_path FROM survey_attachments WHERE response_id = ? AND id IN ($placeholders)");
                    $delStmt->execute(array_merge([$responseId], $deletedIds));
                    while ($delAtt = $delStmt->fetch()) {
                        $delPath = __DIR__ . '/' . $delAtt['file_path'];
                        if (file_exists($delPath)) @unlink($delPath);
                    }
                    $delExec = $pdo->prepare("DELETE FROM survey_attachments WHERE response_id = ? AND id IN ($placeholders)");
                    $delExec->execute(array_merge([$responseId], $deletedIds));
                }
            }

            // 2. 没有新文件上传，保留已有附件
            if (empty($files)) {
                continue;
            }

            // 3. 有新文件上传，删除该字段的旧附件（含缩略图），替换为新的
            $delStmt = $pdo->prepare('SELECT file_path, stored_name FROM survey_attachments WHERE response_id = ? AND (field_name = ? OR field_name = ?)');
            $delStmt->execute([$responseId, $fileKey, $fileKey . '_thumb']);
            while ($oldAtt = $delStmt->fetch()) {
                $oldPath = __DIR__ . '/' . $oldAtt['file_path'];
                if (file_exists($oldPath)) @unlink($oldPath);
            }
            $delExec = $pdo->prepare('DELETE FROM survey_attachments WHERE response_id = ? AND (field_name = ? OR field_name = ?)');
            $delExec->execute([$responseId, $fileKey, $fileKey . '_thumb']);
        }

        foreach ($files as $f) {
            $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
            $storedName = 'q_' . $qId . '_' . uniqid() . '.' . $ext;
            $targetPath = $uploadDir . '/' . $storedName;

            if (move_uploaded_file($f['tmp_name'], $targetPath)) {
                $relDir = 'uploads/' . ($questionnaireId > 0 ? $questionnaireId : '0');
                $stmt = $pdo->prepare(
                    'INSERT INTO survey_attachments (response_id, field_name, original_name, stored_name, file_path)
                     VALUES (?, ?, ?, ?, ?)'
                );
                $stmt->execute([$responseId, $fileKey, $f['name'], $storedName, $relDir . '/' . $storedName]);

                // 图片文件生成缩略图
                $imgExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                if (in_array($ext, $imgExts)) {
                    $thumbName = generateThumbnail($targetPath, $uploadDir, 200, 200);
                    if ($thumbName) {
                        $thumbStmt = $pdo->prepare(
                            'INSERT INTO survey_attachments (response_id, field_name, original_name, stored_name, file_path)
                             VALUES (?, ?, ?, ?, ?)'
                        );
                        $thumbStmt->execute([
                            $responseId,
                            $fileKey . '_thumb',
                            'thumb_' . $f['name'],
                            $thumbName,
                            $relDir . '/' . $thumbName,
                        ]);
                    }
                }
            }
        }
    }

    // 手写签字处理 + PDF 生成
    // 重新提交时：仅当用户提供了新签名（非占位符）时才处理，否则保留旧数据
    $hasNewSignature = false;
    foreach ($signatureQuestionIds as $qId => $sigInfo) {
        $sigDataUrl = $sigInfo['sigdata'];
        if (preg_match('#^data:image/(\w+);base64,(.+)$#', $sigDataUrl, $m)) {
            $hasNewSignature = true;
            break;
        }
    }
    if (!$isResubmit || $hasNewSignature) {
        // 重新提交且有新签名时，先删除旧签名文件
        if ($isResubmit && $hasNewSignature) {
            foreach ($signatureQuestionIds as $qId => $sigInfo) {
                $delSigStmt = $pdo->prepare('SELECT file_path FROM survey_attachments WHERE response_id = ? AND field_name = ?');
                $delSigStmt->execute([$responseId, 'q_' . $qId]);
                while ($oldSig = $delSigStmt->fetch()) {
                    $oldSigPath = __DIR__ . '/' . $oldSig['file_path'];
                    if (file_exists($oldSigPath)) @unlink($oldSigPath);
                }
                $delSigExec = $pdo->prepare('DELETE FROM survey_attachments WHERE response_id = ? AND field_name = ?');
                $delSigExec->execute([$responseId, 'q_' . $qId]);
                // 同时删除 PDF 记录
                $delSigExec->execute([$responseId, 'q_' . $qId . '_pdf']);
            }
        }

        $relDir = 'uploads/' . ($questionnaireId > 0 ? $questionnaireId : '0');
        foreach ($signatureQuestionIds as $qId => $sigInfo) {
            $sigDataUrl = $sigInfo['sigdata'];
            $agreementText = trim($sigInfo['options']) ?: '请仔细阅读并同意本协议内容。';

            // 解码 base64 数据 URL
            if (preg_match('#^data:image/(\w+);base64,(.+)$#', $sigDataUrl, $m)) {
                $sigBinary = base64_decode($m[2]);
                $sigDir = $uploadDir . '/signatures';
                if (!is_dir($sigDir)) mkdir($sigDir, 0755, true);
                $sigPngPath = $sigDir . '/sig_' . $responseId . '_' . $qId . '_' . uniqid() . '.png';
                file_put_contents($sigPngPath, $sigBinary);

                // 保存签名 PNG 作为附件
                $sigPngName = 'signature_' . $responseId . '_' . $qId . '.png';
                $stmt = $pdo->prepare(
                    'INSERT INTO survey_attachments (response_id, field_name, original_name, stored_name, file_path)
                     VALUES (?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $responseId,
                    'q_' . $qId,
                    $sigPngName,
                    basename($sigPngPath),
                    $relDir . '/signatures/' . basename($sigPngPath),
                ]);

                // 生成含协议 + 签名的 PDF
                $pdfPath = generateSignaturePDF($pdo, $agreementText, $sigPngPath, $uploadDir, $responseId, $qId);
                if ($pdfPath) {
                    $pdfName = '协议签署_' . $responseId . '_' . $qId . '.pdf';
                    $stmt = $pdo->prepare(
                        'INSERT INTO survey_attachments (response_id, field_name, original_name, stored_name, file_path)
                         VALUES (?, ?, ?, ?, ?)'
                    );
                    $stmt->execute([
                        $responseId,
                        'q_' . $qId . '_pdf',
                        $pdfName,
                        basename($pdfPath),
                        $relDir . '/signatures/' . basename($pdfPath),
                    ]);
                }
            }
        }
    }

    // 更新文件题的 extra_data 值为实际上传/保留的文件数
    foreach ($fileQuestionIds as $qId => $fileCfg) {
        $fileKey = 'q_' . $qId;
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM survey_attachments WHERE response_id = ? AND field_name = ? AND field_name NOT LIKE '%_thumb' AND field_name NOT LIKE '%_pdf'");
        $cntStmt->execute([$responseId, $fileKey]);
        $fileCount = (int)$cntStmt->fetchColumn();
        $extraData[$fileKey]['value'] = $fileCount > 0 ? '已上传 ' . $fileCount . ' 个文件' : '';
    }

    // 将更新后的 extra_data 写回数据库
    $updateExtraStmt = $pdo->prepare('UPDATE survey_responses SET extra_data = ? WHERE id = ?');
    $updateExtraStmt->execute([json_encode($extraData, JSON_UNESCAPED_UNICODE), $responseId]);

    $pdo->commit();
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
    $logMsg .= 'POST: ' . json_encode($_POST, JSON_UNESCAPED_UNICODE) . "\n";
    $logMsg .= "---\n";
    @file_put_contents($logDir . '/submit_error.log', $logMsg, FILE_APPEND);

    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>提交失败</title><link rel="stylesheet" href="style.css"></head><body><div class="page-wrap"><div class="error-box"><h2>提交失败</h2><p>系统错误，请稍后再试。如问题持续，请联系管理员。</p><a href="' . url('index') . '" class="submit-btn" style="display:inline-block;text-decoration:none;">返回重新填写</a></div></div></body></html>';
    exit;
}

?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>提交成功</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="page-wrap">
        <div class="success-box">
            <div class="success-icon">&#10003;</div>
            <h2>提交成功</h2>
            <p>感谢您的参与！我们的工作人员将在24小时内审核完成。</p>
            <a href="<?php echo url('index'); ?>" class="submit-btn" style="display:inline-block;text-decoration:none;margin-top:20px;">返回首页</a>
        </div>
    </div>
</body>
</html>
