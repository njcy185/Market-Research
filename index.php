<?php require_once __DIR__ . '/config.php'; ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <?php
    $siteSettings = getSiteSettings($pdo);
    if (!empty($siteSettings['site_icon'])): ?>
    <link rel="icon" type="image/<?php echo pathinfo($siteSettings['site_icon'], PATHINFO_EXTENSION) === 'ico' ? 'x-icon' : pathinfo($siteSettings['site_icon'], PATHINFO_EXTENSION); ?>" href="<?php echo htmlspecialchars(siteBaseUrl() . '/' . $siteSettings['site_icon']); ?>">
    <link rel="shortcut icon" href="<?php echo htmlspecialchars(siteBaseUrl() . '/' . $siteSettings['site_icon']); ?>">
    <?php endif; ?>
    <title><?php echo htmlspecialchars($siteSettings['site_title']); ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="page-wrap">
        <?php requireSiteUserLogin(); ?>

        <?php
        // 检测用户登录状态和分配
        $isLoggedIn = isSiteUserLogged();
        $userId = $isLoggedIn ? ($_SESSION['site_user_id'] ?? 0) : 0;
        $username = $_SESSION['site_username'] ?? '';
        $assignments = $isLoggedIn && $userId > 0 ? getAssignmentsByUser($pdo, $userId) : [];

        // 无具体问卷分配时，重定向到用户中心（必须在任何HTML输出之前）
        $requestedAssignmentId = isset($_GET['assignment_id']) ? (int)$_GET['assignment_id'] : 0;
        $currentAssignment = null;
        if ($requestedAssignmentId > 0 && $isLoggedIn) {
            foreach ($assignments as $asgn) {
                if ((int)$asgn['id'] === $requestedAssignmentId) {
                    $currentAssignment = $asgn;
                    break;
                }
            }
        }

        if ($isLoggedIn && !$currentAssignment) {
            redirect('user/index');
        }

        // 检测已存在的回答记录（用于状态判断）
        $existingResponse = null;
        $responseStatus = null;
        $frontendQuestions = [];
        $activeQnr = null;
        $extraDataMap = [];

        if ($currentAssignment) {
            $activeQnr = getQuestionnaireById($pdo, (int)$currentAssignment['questionnaire_id']);
            if ($activeQnr && !empty($activeQnr['is_active'])) {
                $frontendQuestions = getQuestionnaireQuestions($pdo, (int)$currentAssignment['questionnaire_id']);
            } elseif ($activeQnr && empty($activeQnr['is_active'])) {
                $activeQnr = null;
                $frontendQuestions = [];
            }
            $existingResponse = getResponseByAssignment($pdo, (int)$currentAssignment['id']);
            if ($existingResponse) {
                $responseStatus = $existingResponse['status'];
                $extraDataMap = !empty($existingResponse['extra_data']) ? json_decode($existingResponse['extra_data'], true) : [];
            }
        }
        // 查找该问卷的草稿记录（用于恢复未完成填写）
        $draftResponse = null;
        $draftId = 0;
        if ($isLoggedIn && $activeQnr && !$existingResponse) {
            $stmt = $pdo->prepare('SELECT id, extra_data FROM survey_responses WHERE questionnaire_id = ? AND assignment_id = ? AND status = ? ORDER BY id DESC LIMIT 1');
            $stmt->execute([$activeQnr['id'], $currentAssignment ? $currentAssignment['id'] : 0, 'draft']);
            $draftResponse = $stmt->fetch();
            if ($draftResponse) {
                $draftId = (int)$draftResponse['id'];
            }
        }
        ?>

        <?php if ($currentAssignment && $activeQnr && !empty($activeQnr['description'])): ?>
            <div class="questionnaire-desc">
                <p><?php echo nl2br(htmlspecialchars($activeQnr['description'])); ?></p>
            </div>
        <?php elseif ($activeQnr && !empty($activeQnr['description'])): ?>
            <div class="questionnaire-desc">
                <p><?php echo nl2br(htmlspecialchars($activeQnr['description'])); ?></p>
            </div>
        <?php endif; ?>

        <?php
        // 问卷已关闭（后台停用）：无法填写，显示提示
        if ($isLoggedIn && $currentAssignment && !$activeQnr) {
            $showForm = false;
            $isReadonly = true;
        }
        ?>

        <?php if ($isLoggedIn && $currentAssignment && !$activeQnr): 
            $siteSettings = getSiteSettings($pdo);
            $closedMsg = !empty($siteSettings['closed_message']) ? $siteSettings['closed_message'] : '该问卷已被管理员关闭，暂时无法填写。如有疑问请联系管理员。';
        ?>
            <!-- 问卷已关闭提示 -->
            <div class="status-notice-card status-notice-closed">
                <div class="status-notice-icon">🚫</div>
                <div class="status-notice-content">
                    <h3>问卷已关闭</h3>
                    <p><?php echo nl2br(htmlspecialchars($closedMsg)); ?></p>
                </div>
            </div>
            <div style="text-align:center;margin-top:20px;">
                <a href="<?php echo url('user/index'); ?>" class="submit-btn" style="display:inline-block;text-decoration:none;">返回用户中心</a>
            </div>
        <?php endif; ?>

        <?php
        // ==============================
        // 回答状态处理
        // ==============================
        $showForm = true;
        $statusLabel = '';
        $statusClass = '';
        $isReadonly = false;
        $isModifying = false; // 修改模式（submitted/reviewing）：允许修改但签名锁定
        if ($existingResponse && $responseStatus) {
            $statusLabel = getResponseStatusLabel($responseStatus);
            $statusClass = getResponseStatusClass($responseStatus);
            if ($responseStatus === 'approved') {
                // 审核通过：显示只读视图，不允许修改
                $showForm = false;
                $isReadonly = true;
            } elseif ($responseStatus === 'submitted' || $responseStatus === 'reviewing') {
                // 已提交/待审核：可查看和修改，重新提交（签名不可修改）
                $showForm = true;
                $isModifying = true;
            } elseif ($responseStatus === 'returned') {
                // 已回退：可重新填写，预填之前的数据
                $showForm = true;
            }
        }

        // 查询已有附件（用于所有编辑模式下的签名和文件预览）
        $existingAttachments = [];
        if ($existingResponse && ($isModifying || $responseStatus === 'returned')) {
            $attStmt = $pdo->prepare('SELECT id, field_name, file_path, stored_name, original_name FROM survey_attachments WHERE response_id = ?');
            $attStmt->execute([$existingResponse['id']]);
            while ($att = $attStmt->fetch()) {
                $fn = $att['field_name'];
                if (!isset($existingAttachments[$fn])) {
                    $existingAttachments[$fn] = [];
                }
                $existingAttachments[$fn][] = $att;
            }
        }

        if ($existingResponse && !$showForm): ?>
            <!-- 状态通知卡片（仅审核通过时） -->
            <div class="status-notice-card status-notice-approved">
                <div class="status-notice-icon">✅</div>
                <div class="status-notice-content">
                    <h3>问卷已审核通过</h3>
                    <p>您的问卷回答已通过管理员审核，内容已锁定，无法修改。</p>
                    <div class="status-notice-meta">
                        <span>提交时间：<?php echo htmlspecialchars($existingResponse['created_at']); ?></span>
                        <span class="status-badge <?php echo $statusClass; ?>"><?php echo htmlspecialchars($statusLabel); ?></span>
                    </div>
                </div>
            </div>

            <!-- 审核通过：只读展示已回答内容 -->
            <?php if (!empty($frontendQuestions)): ?>
            <div class="readonly-response">
                <h3 class="readonly-response-title">📋 您提交的回答</h3>
                <?php foreach ($frontendQuestions as $field): 
                    $type = $field['question_type'];
                    if ($type === 'section' || $type === 'pagebreak') continue;
                    $name = 'q_' . $field['id'];
                    $title = htmlspecialchars($field['question_title']);
                    $valueData = $extraDataMap[$name] ?? null;
                    $displayValue = '';
                    if ($valueData) {
                        if (is_array($valueData)) {
                            $displayValue = htmlspecialchars($valueData['value'] ?? '');
                        } else {
                            $displayValue = htmlspecialchars($valueData);
                        }
                    }
                ?>
                    <div class="readonly-item">
                        <div class="readonly-label"><?php echo $title; ?></div>
                        <div class="readonly-value"><?php echo $displayValue ?: '<span class="readonly-empty">—</span>'; ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <div style="text-align:center;margin-top:20px;">
                <a href="<?php echo url('user/index'); ?>" class="submit-btn" style="display:inline-block;text-decoration:none;">返回用户中心</a>
            </div>

        <?php else: ?>
            <?php if ($existingResponse && in_array($responseStatus, ['returned', 'submitted', 'reviewing'])): ?>
            <div style="text-align:center;margin-bottom:20px;">
                <a href="<?php echo url('user/index'); ?>" class="submit-btn" style="display:inline-block;text-decoration:none;background:#6c757d;">返回用户中心</a>
            </div>
            <?php endif; ?>
            <?php if ($existingResponse && $responseStatus === 'returned'): ?>
            <!-- 回退通知 -->
            <div class="status-notice-card status-notice-returned">
                <div class="status-notice-icon">↩️</div>
                <div class="status-notice-content">
                    <h3>问卷已回退，请修改后重新提交</h3>
                    <p>管理员已将您的问卷回退，请根据审核意见修改后重新提交。以下内容已预填您上次的回答。</p>
                </div>
            </div>
            <?php elseif ($existingResponse && ($responseStatus === 'submitted' || $responseStatus === 'reviewing')): ?>
            <!-- 已提交/待审核通知：可查看和修改 -->
            <div class="status-notice-card status-notice-submitted">
                <div class="status-notice-icon">📝</div>
                <div class="status-notice-content">
                    <h3>问卷<?php echo $responseStatus === 'reviewing' ? '审核中' : '已提交'; ?>，可修改后重新提交</h3>
                    <p>您的问卷已<?php echo htmlspecialchars($statusLabel); ?>，您可以查看已有回答并修改后重新提交。修改将直接更新原记录。</p>
                    <div class="status-notice-meta">
                        <span>提交时间：<?php echo htmlspecialchars($existingResponse['created_at']); ?></span>
                        <span class="status-badge <?php echo $statusClass; ?>"><?php echo htmlspecialchars($statusLabel); ?></span>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        <?php

        // 分页处理：按 pagebreak 题型分割页面，section 仅作视觉分类
        $pages = [];
        $currentPageItems = [];
        $hasPageBreaks = false;
        foreach ($frontendQuestions as $field) {
            if ($field['question_type'] === 'pagebreak') {
                if (!empty($currentPageItems)) {
                    $pages[] = $currentPageItems;
                    $currentPageItems = [];
                }
                $hasPageBreaks = true;
            } else {
                $currentPageItems[] = $field;
            }
        }
        if (!empty($currentPageItems)) {
            $pages[] = $currentPageItems;
        }

        // 过滤掉空页面（防止连续 pagebreak 或结尾 pagebreak 产生空页）
        $pages = array_values(array_filter($pages, function ($page) {
            return count($page) > 0;
        }));

        $totalPages = count($pages);
        // 无 pagebreak 时，只有一页，不启用分步导航
        $useStepper = $hasPageBreaks && $totalPages > 1;

        // 预填值辅助函数
        function getPrefillValue($extraDataMap, $fieldId, $type, $default = '') {
            $key = 'q_' . $fieldId;
            $data = $extraDataMap[$key] ?? null;
            if (!$data) return $default;
            $val = is_array($data) ? ($data['value'] ?? '') : $data;
            return htmlspecialchars((string)$val);
        }
        ?>

        <form class="survey-form" action="submit.php" method="post" enctype="multipart/form-data" id="surveyForm" data-use-stepper="<?php echo $useStepper ? '1' : '0'; ?>" data-draft-id="<?php echo $draftId; ?>" data-questionnaire-id="<?php echo $activeQnr ? $activeQnr['id'] : 0; ?>">
            <input type="hidden" name="questionnaire_id" value="<?php echo $activeQnr ? $activeQnr['id'] : 0; ?>">
            <?php if ($currentAssignment): ?>
            <input type="hidden" name="assignment_id" value="<?php echo $currentAssignment['id']; ?>">
            <?php endif; ?>
            <?php if ($existingResponse && ($responseStatus === 'returned' || $responseStatus === 'submitted' || $responseStatus === 'reviewing')): ?>
            <input type="hidden" name="response_id" value="<?php echo $existingResponse['id']; ?>">
            <?php endif; ?>
            <input type="hidden" name="draft_id" id="draftIdInput" value="<?php echo $draftId; ?>">

            <?php if ($useStepper): ?>
            <!-- 步骤指示器 -->
            <div class="step-indicator-wrapper">
                <div class="step-indicator" id="stepIndicator">
                    <?php foreach ($pages as $pi => $pageItems):
                        // 取本页第一个 section 标题作为步骤标签
                        $stepLabel = '第 ' . ($pi + 1) . ' 步';
                        foreach ($pageItems as $piItem) {
                            if ($piItem['question_type'] === 'section') {
                                $stepLabel = htmlspecialchars(mb_strlen($piItem['question_title']) > 6 ? mb_substr($piItem['question_title'], 0, 6) . '…' : $piItem['question_title']);
                                break;
                            }
                        }
                    ?>
                        <div class="step-item <?php echo $pi === 0 ? 'active' : ''; ?>" data-step="<?php echo $pi; ?>" title="<?php echo htmlspecialchars($stepLabel); ?>">
                            <div class="step-circle"><?php echo $pi + 1; ?></div>
                            <div class="step-label"><?php echo $stepLabel; ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="step-progress-text" id="stepProgressText">步骤 <strong>1</strong> / <?php echo $totalPages; ?></div>
            </div>
            <?php endif; ?>

            <?php
            $totalFields = 0;
            foreach ($pages as $pageIndex => $pageItems):
                $isLastPage = $pageIndex === $totalPages - 1;
            ?>
            <div class="form-step" data-step="<?php echo $pageIndex; ?>" style="<?php echo $pageIndex > 0 ? 'display:none;' : ''; ?>">
                <?php
                foreach ($pageItems as $field):
                    $type = $field['question_type'];

                    // section 分类标题（纯视觉，不分割页面，仅显示居中标题）
                    if ($type === 'section'):
                        $sectionTitle = htmlspecialchars($field['question_title']);
                ?>
                    <div class="section-header">
                        <h3 class="section-title"><?php echo $sectionTitle; ?></h3>
                    </div>
                    <?php continue; endif; ?>

                    <?php // pagebreak 分页标记（不渲染内容，仅用于步骤导航）
                    if ($type === 'pagebreak'): continue; endif; ?>

                    <?php // 逻辑配置：任意题型可设置条件显示
                    $logicAttrs = '';
                    $logicCfg = parseLogicConfig($field['logic_config'] ?? '');
                    if ($logicCfg !== null) {
                        $logicAttrs = ' data-logic-depends="q_' . (int)$logicCfg['depends_on'] . '" data-logic-value="' . htmlspecialchars($logicCfg['depends_value']) . '" data-logic-op="' . htmlspecialchars($logicCfg['depends_op'] ?? 'equals') . '"';
                    }
                    ?>


                <?php
                    $required = $field['required'] ? 'required' : '';
                    $requiredMark = $field['required'] ? ' <span class="required-mark">*</span>' : '';
                    $options = parseFieldOptions($field['options'] ?? '');
                    $name = 'q_' . $field['id'];
                    $title = htmlspecialchars($field['question_title']);
                    $placeholder = $field['placeholder'] ?: '请输入' . $title;
                    $fieldId = 'field_' . $field['id'];
                    $totalFields++;
                    $prefillValue = getPrefillValue($extraDataMap, $field['id'], $type);
                ?>
                <div class="form-group<?php echo $logicAttrs ? ' logic-group' : ''; ?>"<?php echo $logicAttrs; ?>>
                    <label class="form-label" for="<?php echo $fieldId; ?>">
                        <?php echo $title . $requiredMark; ?>
                    </label>

                    <?php if ($type === 'text'): ?>
                        <input type="text" id="<?php echo $fieldId; ?>" name="<?php echo $name; ?>"
                               class="form-input" <?php echo $required; ?> placeholder="<?php echo htmlspecialchars($placeholder); ?>"
                               value="<?php echo $prefillValue; ?>">

                    <?php elseif ($type === 'number'): ?>
                        <input type="number" id="<?php echo $fieldId; ?>" name="<?php echo $name; ?>"
                               class="form-input" <?php echo $required; ?> placeholder="<?php echo htmlspecialchars($placeholder); ?>"
                               value="<?php echo $prefillValue; ?>">

                    <?php elseif ($type === 'textarea'): ?>
                        <textarea id="<?php echo $fieldId; ?>" name="<?php echo $name; ?>"
                                  class="form-textarea" <?php echo $required; ?> rows="4"
                                  placeholder="<?php echo htmlspecialchars($placeholder); ?>"><?php echo $prefillValue; ?></textarea>

                    <?php elseif ($type === 'select'): ?>
                        <select id="<?php echo $fieldId; ?>" name="<?php echo $name; ?>"
                                class="form-select" <?php echo $required; ?>>
                            <option value="">请选择<?php echo $title; ?></option>
                            <?php foreach ($options as $opt): ?>
                                <option value="<?php echo htmlspecialchars($opt['value']); ?>" <?php echo $prefillValue === $opt['value'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($opt['label']); ?></option>
                            <?php endforeach; ?>
                        </select>

                    <?php elseif ($type === 'radio'): ?>
                        <div class="radio-group">
                            <?php foreach ($options as $opt): ?>
                                <label class="radio-option">
                                    <input type="radio" name="<?php echo $name; ?>"
                                           value="<?php echo htmlspecialchars($opt['value']); ?>" <?php echo $required; ?> <?php echo $prefillValue === $opt['value'] ? 'checked' : ''; ?>>
                                    <span class="radio-label"><?php echo htmlspecialchars($opt['label']); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>

                    <?php elseif ($type === 'rating'): ?>
                        <div class="star-rating">
                            <?php $ratingMax = count($options) >= 2 ? count($options) : 5; ?>
                            <?php for ($i = $ratingMax; $i >= 1; $i--): ?>
                                <input type="radio" name="<?php echo $name; ?>" value="<?php echo $i; ?>"
                                       id="<?php echo $fieldId . '_' . $i; ?>" <?php echo $required; ?> <?php echo (string)$prefillValue === (string)$i ? 'checked' : ''; ?>>
                                <label for="<?php echo $fieldId . '_' . $i; ?>" title="<?php echo $i; ?>分">&#9733;</label>
                            <?php endfor; ?>
                        </div>

                    <?php elseif ($type === 'checkbox'): ?>
                        <div class="checkbox-group">
                            <?php 
                            $checkedValues = !empty($prefillValue) ? array_map('trim', explode(',', $prefillValue)) : [];
                            foreach ($options as $opt): ?>
                                <label class="checkbox-option">
                                    <input type="checkbox" name="<?php echo $name; ?>[]"
                                           value="<?php echo htmlspecialchars($opt['value']); ?>" <?php echo in_array($opt['value'], $checkedValues) ? 'checked' : ''; ?>>
                                    <span class="checkbox-label"><?php echo htmlspecialchars($opt['label']); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>

                    <?php elseif ($type === 'sort'): ?>
                        <div class="sort-list">
                            <?php foreach ($options as $idx => $opt): ?>
                                <div class="sort-item">
                                    <span class="sort-handle">&#9776;</span>
                                    <span class="sort-text"><?php echo htmlspecialchars($opt['label']); ?></span>
                                    <select name="<?php echo $name; ?>[]" class="sort-select">
                                        <option value="">排第</option>
                                        <?php for ($r = 1; $r <= count($options); $r++): ?>
                                            <option value="<?php echo $r; ?>"><?php echo $r; ?></option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                            <?php endforeach; ?>
                        </div>

                    <?php elseif ($type === 'matrix'): ?>
                        <?php
                        $matrixRows = $options;
                        $matrixCols = [
                            ['label' => '非常满意', 'value' => '5'],
                            ['label' => '满意', 'value' => '4'],
                            ['label' => '一般', 'value' => '3'],
                            ['label' => '不满意', 'value' => '2'],
                            ['label' => '非常不满意', 'value' => '1'],
                        ];
                        ?>
                        <div class="matrix-table-wrap">
                            <table class="matrix-table">
                                <thead>
                                    <tr><th></th>
                                        <?php foreach ($matrixCols as $col): ?>
                                            <th><?php echo htmlspecialchars($col['label']); ?></th>
                                        <?php endforeach; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($matrixRows as $ri => $row): ?>
                                        <tr>
                                            <td class="matrix-row-label"><?php echo htmlspecialchars($row['label']); ?></td>
                                            <?php foreach ($matrixCols as $ci => $col): ?>
                                                <td class="matrix-radio">
                                                    <input type="radio" name="<?php echo $name; ?>[<?php echo $ri; ?>]"
                                                           value="<?php echo htmlspecialchars($col['value']); ?>" <?php echo $required && $ci === 0 ? 'required' : ''; ?>>
                                                </td>
                                            <?php endforeach; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                    <?php elseif ($type === 'file'): ?>
                        <?php
                        $fileCfg = parseFileUploadConfig($field['options']);
                        $acceptAttr = '';
                        $isImageOnly = false;
                        if (!empty($fileCfg['extensions'])) {
                            $exts = array_map('trim', explode(',', $fileCfg['extensions']));
                            $acceptAttr = 'accept="' . htmlspecialchars(implode(',', array_map(fn($e) => '.' . $e, $exts))) . '"';
                            // 检测是否仅允许图片类型（支持拍照）
                            $imgExts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'];
                            $isImageOnly = count(array_diff($exts, $imgExts)) === 0;
                        }
                        $multipleAttr = $fileCfg['max_count'] > 1 ? 'multiple' : '';
                        $fileName = $fileCfg['max_count'] > 1 ? $name . '[]' : $name;
                        // 仅图片时添加 capture 属性以支持移动端拍照
                        $captureAttr = $isImageOnly ? ' capture="environment"' : '';
                        $hintParts = [];
                        if (!empty($fileCfg['extensions'])) $hintParts[] = '支持类型：' . strtoupper($fileCfg['extensions']);
                        if ($fileCfg['max_count'] > 1) $hintParts[] = '最多上传 ' . $fileCfg['max_count'] . ' 个文件';
                        $hintParts[] = '单文件 ≤ ' . $fileCfg['max_size'] . ' MB';
                        $fileHint = implode(' | ', $hintParts);
                        // 获取该字段已有的附件（排除缩略图和签名文件）
                        $fieldExistingFiles = [];
                        if (isset($existingAttachments[$name])) {
                            foreach ($existingAttachments[$name] as $ef) {
                                if (stripos($ef['field_name'], '_thumb') !== false) continue;
                                $fieldExistingFiles[] = $ef;
                            }
                        }
                        $hasExistingFiles = !empty($fieldExistingFiles);
                        ?>
                        <?php if (!empty($fieldExistingFiles)): ?>
                        <div class="existing-files-section">
                            <div class="existing-files-label">📎 已上传的文件（<?php echo count($fieldExistingFiles); ?>个）：</div>
                            <div class="existing-files-list">
                                <?php foreach ($fieldExistingFiles as $efIdx => $ef): 
                                    $isImageFile = preg_match('/\.(jpg|jpeg|png|gif|webp|bmp)$/i', $ef['file_path']);
                                    $displayName = !empty($ef['original_name']) ? $ef['original_name'] : $ef['stored_name'];
                                ?>
                                <div class="existing-file-item" data-file-id="<?php echo $ef['id']; ?>">
                                    <?php if ($isImageFile): ?>
                                    <img src="<?php echo htmlspecialchars($ef['file_path']); ?>" class="existing-file-thumb" alt="<?php echo htmlspecialchars($displayName); ?>">
                                    <?php else: ?>
                                    <div class="existing-file-icon">📄</div>
                                    <?php endif; ?>
                                    <span class="existing-file-name" title="<?php echo htmlspecialchars($displayName); ?>"><?php echo htmlspecialchars(mb_strlen($displayName) > 20 ? mb_substr($displayName, 0, 17) . '...' : $displayName); ?></span>
                                    <button type="button" class="existing-file-delete-btn" title="删除此文件" data-field="<?php echo $name; ?>" data-attachment-id="<?php echo $ef['id']; ?>">×</button>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <input type="hidden" name="<?php echo $name; ?>_keep_existing" value="1" class="keep-existing-flag">
                        <input type="hidden" name="<?php echo $name; ?>_deleted_ids" value="" class="deleted-ids-input">
                        <?php endif; ?>
                        <input type="file" id="<?php echo $fieldId; ?>" name="<?php echo $fileName; ?>"
                               class="form-file" <?php echo $acceptAttr; ?> <?php echo $multipleAttr; ?> <?php echo ($hasExistingFiles ? '' : $required); ?><?php echo $captureAttr; ?>
                               data-max-size="<?php echo $fileCfg['max_size']; ?>"
                               data-max-count="<?php echo $fileCfg['max_count']; ?>"
                               data-is-image="<?php echo $isImageOnly ? '1' : '0'; ?>"
                               data-extensions="<?php echo htmlspecialchars($fileCfg['extensions']); ?>">
                        <small class="file-upload-hint"><?php echo $fileHint; ?><?php if (!empty($fieldExistingFiles)): ?> 上传新文件将替换旧文件。<?php endif; ?></small>
                        <div class="file-preview-container" id="<?php echo $fieldId; ?>_preview" style="display:none;margin-top:8px;"></div>

                    <?php elseif ($type === 'date'): ?>
                        <input type="datetime-local" id="<?php echo $fieldId; ?>" name="<?php echo $name; ?>"
                               class="form-input" <?php echo $required; ?> value="<?php echo $prefillValue; ?>">

                    <?php elseif ($type === 'agreement_sign'): ?>
                        <?php
                        $agreementText = trim($field['options'] ?? '');
                        if ($agreementText === '') $agreementText = '请仔细阅读并同意本协议内容。';
                        $sigId = 'agsign_' . $field['id'];
                        // 获取已有签名图片（修改模式 + 回退模式）
                        $sigAttKey = 'q_' . $field['id'];
                        $sigImageUrl = '';
                        $sigDataValue = '';
                        $showExistingSig = ($isModifying || $responseStatus === 'returned');
                        if ($showExistingSig && isset($existingAttachments[$sigAttKey])) {
                            foreach ($existingAttachments[$sigAttKey] as $sigAtt) {
                                $sigFilePath = $sigAtt['file_path'];
                                // 只取签名PNG，跳过PDF
                                if (stripos($sigFilePath, '.png') !== false || stripos($sigFilePath, '.jpg') !== false) {
                                    $sigImageUrl = $sigFilePath;
                                    break;
                                }
                            }
                            // 旧值
                            $oldVal = $extraDataMap[$name] ?? null;
                            $sigDataValue = is_array($oldVal) ? ($oldVal['value'] ?? '') : (string)$oldVal;
                        }
                        $prefillAgreed = $prefillValue;
                        ?>
                        <div class="agreement-sign-block">
                            <div class="agreement-box">
                                <div class="agreement-content"><?php echo nl2br(htmlspecialchars($agreementText)); ?></div>
                            </div>
                            <?php if ($isModifying && !empty($sigDataValue)): ?>
                            <!-- 修改模式：签名已锁定，仅显示已有签名 -->
                            <div class="sig-locked-notice">
                                <span class="sig-locked-icon">🔒</span>
                                <span>签字信息已确认，不可修改</span>
                            </div>
                            <?php if (!empty($sigImageUrl)): ?>
                            <div class="signature-preview-wrap" style="display:block;">
                                <img src="<?php echo htmlspecialchars($sigImageUrl); ?>" class="signature-preview-img" alt="已签字" style="max-width:300px;border:1px solid #e0e0e0;border-radius:6px;">
                            </div>
                            <?php endif; ?>
                            <input type="hidden" name="<?php echo $name; ?>_sigdata" value="">
                            <input type="hidden" name="<?php echo $name; ?>" value="1">
                            <input type="hidden" name="<?php echo $name; ?>_agree" value="1">
                            <?php elseif ($responseStatus === 'returned' && !empty($sigImageUrl)): ?>
                            <!-- 回退模式：显示已有签名，可重新签署 -->
                            <div class="sig-locked-notice" style="background:#fef3c7;border-color:#f59e0b;color:#92400e;">
                                <span class="sig-locked-icon">📋</span>
                                <span>以下是您之前的签名，如需修改请重新签署</span>
                            </div>
                            <div class="signature-preview-wrap" style="display:block;">
                                <img src="<?php echo htmlspecialchars($sigImageUrl); ?>" class="signature-preview-img" alt="已有签名" style="max-width:300px;border:1px solid #e0e0e0;border-radius:6px;">
                            </div>
                            <label class="agreement-check" id="<?php echo $sigId; ?>_check_label">
                                <input type="checkbox" name="<?php echo $name; ?>_agree"
                                       value="1" <?php echo $required; ?> id="<?php echo $sigId; ?>_agree" checked>
                                <span>我已阅读并同意上述协议</span>
                            </label>
                            <div class="signature-pad-wrap">
                                <div class="signature-pad-header">
                                    <span class="signature-pad-label">✍️ 如需重新签名，请在下方区域手写</span>
                                    <div class="sig-btn-row">
                                        <button type="button" class="sig-confirm-btn" data-sig="<?php echo $sigId; ?>">确认签字</button>
                                        <button type="button" class="sig-clear-btn" data-sig="<?php echo $sigId; ?>">清除重签</button>
                                    </div>
                                </div>
                                <div class="signature-canvas-wrap" id="<?php echo $sigId; ?>_canvas_wrap">
                                    <canvas id="<?php echo $sigId; ?>_canvas"
                                            class="signature-canvas"
                                            width="500" height="160"
                                            data-sig="<?php echo $sigId; ?>"
                                            data-has-existing-sig="1"></canvas>
                                </div>
                                <div class="signature-preview-wrap" id="<?php echo $sigId; ?>_preview" style="display:none;">
                                    <img id="<?php echo $sigId; ?>_preview_img" class="signature-preview-img" alt="签名预览">
                                    <button type="button" class="sig-re-sign-btn" data-sig="<?php echo $sigId; ?>">重新签名</button>
                                </div>
                                <input type="hidden" name="<?php echo $name; ?>_sigdata" id="<?php echo $sigId; ?>_data" value="existing">
                                <input type="hidden" name="<?php echo $name; ?>" value="1">
                            </div>
                            <?php else: ?>
                            <label class="agreement-check" id="<?php echo $sigId; ?>_check_label">
                                <input type="checkbox" name="<?php echo $name; ?>_agree"
                                       value="1" <?php echo $required; ?> id="<?php echo $sigId; ?>_agree" <?php echo !empty($prefillAgreed) ? 'checked' : ''; ?>>
                                <span>我已阅读并同意上述协议</span>
                            </label>
                            <div class="signature-pad-wrap">
                                <div class="signature-pad-header">
                                    <span class="signature-pad-label">✍️ 请在下方区域手写签名</span>
                                    <div class="sig-btn-row">
                                        <button type="button" class="sig-confirm-btn" data-sig="<?php echo $sigId; ?>">确认签字</button>
                                        <button type="button" class="sig-clear-btn" data-sig="<?php echo $sigId; ?>">清除重签</button>
                                    </div>
                                </div>
                                <div class="signature-canvas-wrap" id="<?php echo $sigId; ?>_canvas_wrap">
                                    <canvas id="<?php echo $sigId; ?>_canvas"
                                            class="signature-canvas"
                                            width="500" height="160"
                                            data-sig="<?php echo $sigId; ?>"></canvas>
                                </div>
                                <div class="signature-preview-wrap" id="<?php echo $sigId; ?>_preview" style="display:none;">
                                    <img id="<?php echo $sigId; ?>_preview_img" class="signature-preview-img" alt="签名预览">
                                    <button type="button" class="sig-re-sign-btn" data-sig="<?php echo $sigId; ?>">重新签名</button>
                                </div>
                                <input type="hidden" name="<?php echo $name; ?>_sigdata" id="<?php echo $sigId; ?>_data"<?php echo $required ? ' data-required="1"' : ''; ?>>
                                <input type="hidden" name="<?php echo $name; ?>" value="1">
                                <?php if ($required): ?>
                                    <small class="sig-required-hint">* 请勾选同意协议并完成手写签名</small>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>

                    <?php elseif ($type === 'agreement'): ?>
                        <?php $agreementText = $field['options'] ? trim($field['options']) : '请仔细阅读并同意本协议内容。'; ?>
                        <div class="agreement-box">
                            <div class="agreement-content"><?php echo nl2br(htmlspecialchars($agreementText)); ?></div>
                            <label class="agreement-check">
                                <input type="checkbox" name="<?php echo $name; ?>"
                                       value="1" <?php echo $required; ?>>
                                <span>我已阅读并同意上述协议</span>
                            </label>
                        </div>

                    <?php elseif ($type === 'signature'): ?>
                        <?php
                        $sigAgreementText = $field['options'] ? trim($field['options']) : '请仔细阅读以下协议内容，确认无误后在下方手写签名。';
                        $sigId = 'signature_' . $field['id'];
                        // 获取已有签名图片（修改模式 + 回退模式）
                        $sigAttKey = 'q_' . $field['id'];
                        $sigImageUrl2 = '';
                        $sigDataValue2 = '';
                        $showExistingSig2 = ($isModifying || $responseStatus === 'returned');
                        if ($showExistingSig2 && isset($existingAttachments[$sigAttKey])) {
                            foreach ($existingAttachments[$sigAttKey] as $sigAtt) {
                                $sigFilePath = $sigAtt['file_path'];
                                if (stripos($sigFilePath, '.png') !== false || stripos($sigFilePath, '.jpg') !== false) {
                                    $sigImageUrl2 = $sigFilePath;
                                    break;
                                }
                            }
                            $oldVal2 = $extraDataMap[$name] ?? null;
                            $sigDataValue2 = is_array($oldVal2) ? ($oldVal2['value'] ?? '') : (string)$oldVal2;
                        }
                        ?>
                        <div class="signature-block">
                            <div class="agreement-box">
                                <div class="agreement-content"><?php echo nl2br(htmlspecialchars($sigAgreementText)); ?></div>
                            </div>
                            <?php if ($isModifying && !empty($sigDataValue2)): ?>
                            <!-- 修改模式：签名已锁定 -->
                            <div class="sig-locked-notice">
                                <span class="sig-locked-icon">🔒</span>
                                <span>签字信息已确认，不可修改</span>
                            </div>
                            <?php if (!empty($sigImageUrl2)): ?>
                            <div class="signature-preview-wrap" style="display:block;">
                                <img src="<?php echo htmlspecialchars($sigImageUrl2); ?>" class="signature-preview-img" alt="已签字" style="max-width:300px;border:1px solid #e0e0e0;border-radius:6px;">
                            </div>
                            <?php endif; ?>
                            <input type="hidden" name="<?php echo $name; ?>_sigdata" value="">
                            <input type="hidden" name="<?php echo $name; ?>" value="1">
                            <?php elseif ($responseStatus === 'returned' && !empty($sigImageUrl2)): ?>
                            <!-- 回退模式：显示已有签名，可重新签署 -->
                            <div class="sig-locked-notice" style="background:#fef3c7;border-color:#f59e0b;color:#92400e;">
                                <span class="sig-locked-icon">📋</span>
                                <span>以下是您之前的签名，如需修改请重新签署</span>
                            </div>
                            <div class="signature-preview-wrap" style="display:block;">
                                <img src="<?php echo htmlspecialchars($sigImageUrl2); ?>" class="signature-preview-img" alt="已有签名" style="max-width:300px;border:1px solid #e0e0e0;border-radius:6px;">
                            </div>
                            <div class="signature-pad-wrap">
                                <div class="signature-pad-header">
                                    <span class="signature-pad-label">✍️ 如需重新签名，请在下方区域手写</span>
                                    <div class="sig-btn-row">
                                        <button type="button" class="sig-confirm-btn" data-sig="<?php echo $sigId; ?>">确认签字</button>
                                        <button type="button" class="sig-clear-btn" data-sig="<?php echo $sigId; ?>">清除重签</button>
                                    </div>
                                </div>
                                <div class="signature-canvas-wrap" id="<?php echo $sigId; ?>_canvas_wrap">
                                    <canvas id="<?php echo $sigId; ?>_canvas"
                                            class="signature-canvas"
                                            width="500" height="160"
                                            data-sig="<?php echo $sigId; ?>"
                                            data-has-existing-sig="1"></canvas>
                                </div>
                                <div class="signature-preview-wrap" id="<?php echo $sigId; ?>_preview" style="display:none;">
                                    <img id="<?php echo $sigId; ?>_preview_img" class="signature-preview-img" alt="签名预览">
                                    <button type="button" class="sig-re-sign-btn" data-sig="<?php echo $sigId; ?>">重新签名</button>
                                </div>
                                <input type="hidden" name="<?php echo $name; ?>_sigdata" id="<?php echo $sigId; ?>_data" value="existing">
                                <input type="hidden" name="<?php echo $name; ?>" value="1">
                            </div>
                            <?php else: ?>
                            <div class="signature-pad-wrap">
                                <div class="signature-pad-header">
                                    <span class="signature-pad-label">✍️ 请在下方区域手写签名</span>
                                    <div class="sig-btn-row">
                                        <button type="button" class="sig-confirm-btn" data-sig="<?php echo $sigId; ?>">确认签字</button>
                                        <button type="button" class="sig-clear-btn" data-sig="<?php echo $sigId; ?>">清除重签</button>
                                    </div>
                                </div>
                                <div class="signature-canvas-wrap" id="<?php echo $sigId; ?>_canvas_wrap">
                                    <canvas id="<?php echo $sigId; ?>_canvas"
                                            class="signature-canvas"
                                            width="500" height="160"
                                            data-sig="<?php echo $sigId; ?>"></canvas>
                                </div>
                                <div class="signature-preview-wrap" id="<?php echo $sigId; ?>_preview" style="display:none;">
                                    <img id="<?php echo $sigId; ?>_preview_img" class="signature-preview-img" alt="签名预览">
                                    <button type="button" class="sig-re-sign-btn" data-sig="<?php echo $sigId; ?>">重新签名</button>
                                </div>
                                <input type="hidden" name="<?php echo $name; ?>_sigdata" id="<?php echo $sigId; ?>_data"<?php echo $required ? ' data-required="1"' : ''; ?>>
                                <input type="hidden" name="<?php echo $name; ?>" value="1">
                                <?php if ($required): ?>
                                    <small class="sig-required-hint">* 请完成手写签名后再提交</small>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>

                <!-- 步骤导航按钮 -->
                <div class="step-nav">
                    <?php if ($useStepper && $pageIndex > 0): ?>
                        <button type="button" class="step-prev-btn" data-goto="<?php echo $pageIndex - 1; ?>">← 上一步</button>
                    <?php endif; ?>
                    <button type="button" class="save-draft-btn" id="saveDraftBtn" title="暂存当前填写进度">💾 暂存草稿</button>
                    <?php if ($useStepper && !$isLastPage): ?>
                        <button type="button" class="step-next-btn" data-goto="<?php echo $pageIndex + 1; ?>">下一步 →</button>
                    <?php elseif ($isLastPage): ?>
                        <button type="submit" class="submit-btn" id="submitSurveyBtn"><?php echo ($existingResponse && in_array($responseStatus, ['returned', 'submitted', 'reviewing'])) ? '重新提交' : '提交调研'; ?></button>
                    <?php endif; ?>
                    <?php if (!$useStepper || $pageIndex === 0): ?>
                        <button type="reset" class="reset-btn">重新填写</button>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>

            <?php if ($totalFields === 0): ?>
                <div class="empty-notice">
                    <p>暂无可用的调研字段，请联系管理员配置。</p>
                </div>
            <?php endif; ?>
        </form>
        <?php endif; ?><!-- end if !$showForm -->

        <footer class="site-footer">
            <?php $settings = getSiteSettings($pdo); ?>
            <p><?php echo htmlspecialchars($settings['copyright']); ?></p>
            <?php if (!empty($settings['footer_record'])): ?>
                <p><?php echo htmlspecialchars($settings['footer_record']); ?></p>
            <?php endif; ?>
        </footer>
    </div>

    <div class="toast" id="toast"></div>
    <script src="script.js"></script>
</body>
</html>
