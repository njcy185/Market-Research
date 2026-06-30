<?php
session_start();

// 项目根目录
define('PROJECT_ROOT', dirname(__DIR__));

// ==============================
// 数据库配置
// ==============================

$DB_HOST = '127.0.0.1';
$DB_NAME = 'market_survey';
$DB_USER = 'root';
$DB_PASS = '';

try {
    $pdo = new PDO(
        "mysql:host={$DB_HOST};dbname={$DB_NAME};charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    echo '数据库连接失败：' . htmlspecialchars($e->getMessage());
    exit;
}

// ==============================
// 网站设置
// ==============================

function getSiteSettings(PDO $pdo): array
{
    $stmt = $pdo->prepare('SELECT * FROM site_settings WHERE id = 1');
    $stmt->execute();
    $row = $stmt->fetch();
    $defaults = [
        'site_title'       => '市场调研系统',
        'site_description' => '',
        'footer_record'    => '',
        'copyright'        => '',
        'closed_message'   => '',
        'site_logo'        => '',
        'site_icon'        => '',
    ];
    if ($row) {
        return array_merge($defaults, $row);
    }
    return $defaults;
}

function saveSiteSettings(PDO $pdo, array $data): void
{
    $cols = ['site_title', 'site_description', 'footer_record', 'copyright', 'closed_message', 'site_logo', 'site_icon'];
    $values = [];
    $setParts = [];
    foreach ($cols as $c) {
        $values[] = $data[$c] ?? '';
        $setParts[] = "$c = VALUES($c)";
    }
    $placeholders = implode(', ', array_fill(0, count($cols), '?'));

    $stmt = $pdo->prepare(
        "INSERT INTO site_settings (id, " . implode(', ', $cols) . ")
         VALUES (1, $placeholders)
         ON DUPLICATE KEY UPDATE " . implode(', ', $setParts)
    );
    $stmt->execute($values);
}

// ==============================
// 调研字段（旧版兼容）
// ==============================

function getSurveyFields(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT * FROM survey_fields ORDER BY sort_order ASC, id ASC');
    return $stmt->fetchAll();
}

function getActiveSurveyFields(PDO $pdo): array
{
    $stmt = $pdo->prepare('SELECT * FROM survey_fields WHERE active = 1 ORDER BY sort_order ASC, id ASC');
    $stmt->execute();
    return $stmt->fetchAll();
}

// ==============================
// 问卷模块
// ==============================

function getQuestionnaires(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT q.*, (SELECT COUNT(*) FROM questionnaire_questions WHERE questionnaire_id = q.id) AS question_count FROM questionnaires q ORDER BY q.created_at DESC');
    return $stmt->fetchAll();
}

function getQuestionnaireById(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM questionnaires WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function getActiveQuestionnaire(PDO $pdo): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM questionnaires WHERE is_active = 1 LIMIT 1');
    $stmt->execute();
    return $stmt->fetch() ?: null;
}

function setActiveQuestionnaire(PDO $pdo, int $id): void
{
    $pdo->exec('UPDATE questionnaires SET is_active = 0');
    $stmt = $pdo->prepare('UPDATE questionnaires SET is_active = 1 WHERE id = ?');
    $stmt->execute([$id]);
}

function getQuestionnaireQuestions(PDO $pdo, int $questionnaireId): array
{
    $stmt = $pdo->prepare('SELECT * FROM questionnaire_questions WHERE questionnaire_id = ? ORDER BY sort_order ASC, id ASC');
    $stmt->execute([$questionnaireId]);
    return $stmt->fetchAll();
}

function getFrontendQuestions(PDO $pdo): array
{
    $qnr = getActiveQuestionnaire($pdo);
    if ($qnr) {
        return getQuestionnaireQuestions($pdo, $qnr['id']);
    }
    // 兼容旧版：无问卷时使用 survey_fields
    $fields = getActiveSurveyFields($pdo);
    return array_map(function ($f) {
        return [
            'id'             => $f['id'],
            'question_title' => $f['label'],
            'question_type'  => $f['field_type'],
            'options'        => $f['options'],
            'required'       => $f['required'],
            'sort_order'     => $f['sort_order'],
            'placeholder'    => '',
        ];
    }, $fields);
}

function parseFieldOptions(string $options): array
{
    $options = trim($options);
    if ($options === '') return [];
    $items = explode('|', $options);
    $result = [];
    foreach ($items as $item) {
        $item = trim($item);
        if ($item === '') continue;
        if (strpos($item, ':') !== false) {
            [$label, $value] = explode(':', $item, 2);
            $result[] = ['label' => trim($label), 'value' => trim($value)];
        } else {
            $result[] = ['label' => $item, 'value' => $item];
        }
    }
    return $result;
}

/**
 * 解析逻辑配置 JSON
 * @return array|null 返回配置数组或 null（无逻辑配置）
 */
function parseLogicConfig(?string $logicConfig): ?array
{
    if (empty($logicConfig)) return null;
    $cfg = json_decode($logicConfig, true);
    if (!is_array($cfg)) return null;
    // depends_on 必须大于 0
    if (empty($cfg['depends_on']) || (int)$cfg['depends_on'] <= 0) return null;
    // depends_value 和 depends_op 必须存在
    if (!array_key_exists('depends_value', $cfg) || !isset($cfg['depends_op'])) return null;
    // depends_value 允许 '0' 字符串（允许数字0作为触发值）
    $dv = $cfg['depends_value'];
    if ($dv === null || (is_string($dv) && $dv === '')) return null;
    return $cfg;
}

// ==============================
// 附件
// ==============================

function getAttachmentsByResponseId(PDO $pdo, int $responseId): array
{
    $stmt = $pdo->prepare('SELECT * FROM survey_attachments WHERE response_id = ? ORDER BY id ASC');
    $stmt->execute([$responseId]);
    return $stmt->fetchAll();
}

// ==============================
// 用户
// ==============================

function getSiteUsers(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT id, username, created_at FROM site_users ORDER BY id DESC');
    return $stmt->fetchAll();
}

function getSiteUserByUsername(PDO $pdo, string $username): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM site_users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    return $stmt->fetch() ?: null;
}

function createSiteUser(PDO $pdo, string $username, string $password): bool
{
    if (getSiteUserByUsername($pdo, $username) !== null) return false;
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare('INSERT INTO site_users (username, password_hash) VALUES (?, ?)');
    return $stmt->execute([$username, $hash]);
}

function deleteSiteUser(PDO $pdo, int $id): void
{
    $stmt = $pdo->prepare('DELETE FROM site_users WHERE id = ?');
    $stmt->execute([$id]);
}

function verifySiteUser(PDO $pdo, string $username, string $password): bool
{
    $user = getSiteUserByUsername($pdo, $username);
    return $user !== null && password_verify($password, $user['password_hash']);
}

// ==============================
// 管理员
// ==============================

function isAdmin(): bool
{
    return !empty($_SESSION['admin_logged']) && $_SESSION['admin_logged'] === true;
}

function requireAdmin(): void
{
    if (!isAdmin()) {
        redirect('admin/admin_login');
    }
}

// ==============================
// 前台用户会话
// ==============================

function isSiteUserLogged(): bool
{
    return !empty($_SESSION['site_user_logged']) && $_SESSION['site_user_logged'] === true;
}

function requireSiteUserLogin(): void
{
    if (!isSiteUserLogged()) {
        redirect('user/login');
    }
}

// ==============================
// PDF 生成（手写签字）
// ==============================

function generateSignaturePDF(PDO $pdo, string $agreementText, string $signaturePngPath, string $outputDir, int $responseId, int $questionId): ?string
{
    require_once PROJECT_ROOT . '/lib/SimplePDF.php';

    // 设置 PDF 临时目录（避免 IIS sys_get_temp_dir 不可写）
    $localTmp = $outputDir . '/tmp';
    if (!is_dir($localTmp)) @mkdir($localTmp, 0755, true);
    SimplePDF::setTempDir($localTmp);

    $fontPath = SimplePDF::findCJKFont();
    if (!$fontPath) {
        // 无中文字体时，直接保存签名图片作为备选输出
        $fallbackDir = $outputDir . '/signatures';
        if (!is_dir($fallbackDir)) @mkdir($fallbackDir, 0755, true);
        $fallbackPath = $fallbackDir . '/sig_' . $responseId . '_' . $questionId . '_' . date('YmdHis') . '.png';
        @copy($signaturePngPath, $fallbackPath);
        return $fallbackPath;
    }

    try {
        $pdf = new SimplePDF();

        // 1. 渲染协议文本为图片
        $textHeight = 0;
        $textImg = $pdf->renderTextToImage($agreementText, $fontPath, 13, 595, $textHeight);

        // 2. 处理签名图片
        $sigImg = null;
        if (file_exists($signaturePngPath) && function_exists('imagecreatefrompng')) {
            $sigImg = @imagecreatefrompng($signaturePngPath);
            if (!$sigImg) $sigImg = null;
        }

        // 3. 合并为整页图片
        $pdf->addFullPageImage($textImg, $sigImg);

        if ($sigImg && function_exists('imagedestroy')) imagedestroy($sigImg);
        if (function_exists('imagedestroy')) imagedestroy($textImg);

        // 4. 输出 PDF
        $pdfDir = $outputDir . '/signatures';
        if (!is_dir($pdfDir)) @mkdir($pdfDir, 0755, true);
        $pdfName = 'agreement_' . $responseId . '_' . $questionId . '_' . date('YmdHis') . '.pdf';
        $pdfPath = $pdfDir . '/' . $pdfName;

        $pdfContent = $pdf->outputPDF();
        if (empty($pdfContent)) {
            throw new \RuntimeException('PDF 内容为空');
        }
        file_put_contents($pdfPath, $pdfContent);

        return $pdfPath;
    } catch (\Throwable $e) {
        // 记录 PDF 生成失败日志
        $logDir = PROJECT_ROOT . '/uploads/logs';
        if (!is_dir($logDir)) @mkdir($logDir, 0755, true);
        $logMsg = '[' . date('Y-m-d H:i:s') . '] PDF 生成失败: ' . $e->getMessage() . "\n";
        $logMsg .= 'File: ' . $e->getFile() . ':' . $e->getLine() . "\n";
        $logMsg .= 'ResponseID: ' . $responseId . ', QuestionID: ' . $questionId . "\n";
        $logMsg .= 'Trace: ' . $e->getTraceAsString() . "\n---\n";
        @file_put_contents($logDir . '/pdf_error.log', $logMsg, FILE_APPEND);

        // 降级：保存签名图片（不中断提交流程）
        $fallbackDir = $outputDir . '/signatures';
        if (!is_dir($fallbackDir)) @mkdir($fallbackDir, 0755, true);
        $fallbackPath = $fallbackDir . '/sig_' . $responseId . '_' . $questionId . '_' . date('YmdHis') . '.png';
        @copy($signaturePngPath, $fallbackPath);
        return $fallbackPath;
    }
}

// ==============================
// 文件上传配置解析
// ==============================

function parseFileUploadConfig(string $options): array
{
    $defaults = ['extensions' => '', 'max_count' => 1, 'max_size' => 5];
    $options = trim($options);
    if (empty($options)) return $defaults;

    $json = json_decode($options, true);
    if (is_array($json)) {
        $cfg = array_merge($defaults, $json);
        $cfg['max_count'] = max(1, (int)$cfg['max_count']);
        $cfg['max_size']  = max(0.1, (float)$cfg['max_size']);
        $cfg['extensions'] = strtolower(trim($cfg['extensions']));
        return $cfg;
    }

    return $defaults;
}

// ==============================
// 问卷分配
// ==============================

function getAssignmentsByQuestionnaire(PDO $pdo, int $questionnaireId): array
{
    $stmt = $pdo->prepare('
        SELECT a.*, u.username
        FROM questionnaire_assignments a
        JOIN site_users u ON a.user_id = u.id
        WHERE a.questionnaire_id = ?
        ORDER BY u.username ASC
    ');
    $stmt->execute([$questionnaireId]);
    return $stmt->fetchAll();
}

function getAssignmentsByUser(PDO $pdo, int $userId): array
{
    // 同一个用户同一份问卷只返回一个分配记录（取最新分配）+ 最新一个回答
    $stmt = $pdo->prepare('
        SELECT a.*, q.title AS questionnaire_title, q.description AS questionnaire_description,
               q.is_active AS questionnaire_is_active,
               r.status AS response_status, r.id AS response_id, r.created_at AS response_created_at
        FROM questionnaire_assignments a
        JOIN questionnaires q ON a.questionnaire_id = q.id
        LEFT JOIN survey_responses r ON r.assignment_id = a.id
            AND r.id = (
                SELECT MAX(sr.id) FROM survey_responses sr WHERE sr.assignment_id = a.id
            )
        WHERE a.user_id = ?
          AND a.id IN (
              SELECT MAX(a2.id) FROM questionnaire_assignments a2
              WHERE a2.user_id = ?
              GROUP BY a2.questionnaire_id
          )
        ORDER BY a.assigned_at DESC
    ');
    $stmt->execute([$userId, $userId]);
    return $stmt->fetchAll();
}

function isUserAssigned(PDO $pdo, int $questionnaireId, int $userId): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM questionnaire_assignments WHERE questionnaire_id = ? AND user_id = ?');
    $stmt->execute([$questionnaireId, $userId]);
    return (int)$stmt->fetchColumn() > 0;
}

function assignQuestionnaire(PDO $pdo, int $questionnaireId, int $userId): void
{
    if (!isUserAssigned($pdo, $questionnaireId, $userId)) {
        $stmt = $pdo->prepare('INSERT INTO questionnaire_assignments (questionnaire_id, user_id, status) VALUES (?, ?, ?)');
        $stmt->execute([$questionnaireId, $userId, 'pending']);
    }
}

function unassignQuestionnaire(PDO $pdo, int $questionnaireId, int $userId): void
{
    $stmt = $pdo->prepare('DELETE FROM questionnaire_assignments WHERE questionnaire_id = ? AND user_id = ?');
    $stmt->execute([$questionnaireId, $userId]);
}

function completeAssignment(PDO $pdo, int $assignmentId): void
{
    $stmt = $pdo->prepare('UPDATE questionnaire_assignments SET status = ?, completed_at = NOW() WHERE id = ?');
    $stmt->execute(['completed', $assignmentId]);
}

// ==============================
// 问卷导出/导入
// ==============================

function exportQuestionnaireData(PDO $pdo, int $questionnaireId): ?array
{
    $qnr = getQuestionnaireById($pdo, $questionnaireId);
    if (!$qnr) return null;

    $questions = getQuestionnaireQuestions($pdo, $questionnaireId);

    return [
        'version' => '2.0',
        'exported_at' => date('Y-m-d H:i:s'),
        'questionnaire' => [
            'title' => $qnr['title'],
            'description' => $qnr['description'],
        ],
        'questions' => array_map(function ($q) {
            return [
                'question_title' => $q['question_title'],
                'question_type' => $q['question_type'],
                'options' => $q['options'],
                'required' => $q['required'],
                'sort_order' => $q['sort_order'],
                'placeholder' => $q['placeholder'],
                'logic_config' => $q['logic_config'] ?? '',
            ];
        }, $questions),
    ];
}

function importQuestionnaireData(PDO $pdo, array $data): int
{
    $pdo->beginTransaction();
    try {
        $qnr = $data['questionnaire'];
        $stmt = $pdo->prepare('INSERT INTO questionnaires (title, description, is_active) VALUES (?, ?, 0)');
        $stmt->execute([
            trim($qnr['title'] ?? '导入问卷'),
            trim($qnr['description'] ?? ''),
        ]);
        $newId = (int)$pdo->lastInsertId();

        $questions = $data['questions'] ?? [];
        if (!empty($questions)) {
            $insStmt = $pdo->prepare('INSERT INTO questionnaire_questions (questionnaire_id, question_title, question_type, options, required, sort_order, placeholder, logic_config) VALUES (?,?,?,?,?,?,?,?)');
            foreach ($questions as $q) {
                $insStmt->execute([
                    $newId,
                    $q['question_title'] ?? '',
                    $q['question_type'] ?? 'text',
                    $q['options'] ?? '',
                    !empty($q['required']) ? 1 : 0,
                    (int)($q['sort_order'] ?? 0),
                    $q['placeholder'] ?? '',
                    $q['logic_config'] ?? '',
                ]);
            }
        }

        $pdo->commit();
        return $newId;
    } catch (Exception $e) {
        $pdo->rollBack();
        throw $e;
    }
}

// ==============================
// 上传目录按问卷ID组织
// ==============================

function getUploadDir(int $questionnaireId): string
{
    $baseDir = PROJECT_ROOT . '/uploads';
    if (!is_dir($baseDir)) mkdir($baseDir, 0755, true);
    $dir = $baseDir . '/' . $questionnaireId;
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    return $dir;
}

/**
 * 生成图片缩略图
 * @return string|null 缩略图文件名（存储在相同目录下），失败返回 null
 */
function generateThumbnail(string $sourcePath, string $outputDir, int $maxW = 200, int $maxH = 200): ?string
{
    // GD 扩展不可用时降级：不生成缩略图，但不中断流程
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagecreatefromjpeg')) {
        return null;
    }

    $ext = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
    $supported = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    if (!in_array($ext, $supported)) return null;

    // 检测具体格式的加载函数是否可用
    $formatFuncMap = [
        'jpg'  => 'imagecreatefromjpeg',
        'jpeg' => 'imagecreatefromjpeg',
        'png'  => 'imagecreatefrompng',
        'gif'  => 'imagecreatefromgif',
        'webp' => 'imagecreatefromwebp',
    ];
    $loadFunc = $formatFuncMap[$ext] ?? null;
    if ($loadFunc === null || !function_exists($loadFunc)) return null;

    // 根据类型创建源图像
    $srcImg = null;
    switch ($ext) {
        case 'jpg':
        case 'jpeg':
            $srcImg = @imagecreatefromjpeg($sourcePath);
            break;
        case 'png':
            $srcImg = @imagecreatefrompng($sourcePath);
            break;
        case 'gif':
            $srcImg = @imagecreatefromgif($sourcePath);
            break;
        case 'webp':
            $srcImg = @imagecreatefromwebp($sourcePath);
            break;
    }
    if (!$srcImg) return null;

    $srcW = imagesx($srcImg);
    $srcH = imagesy($srcImg);

    // 计算等比缩放尺寸
    $ratio = min($maxW / $srcW, $maxH / $srcH, 1.0);
    $newW = (int)round($srcW * $ratio);
    $newH = (int)round($srcH * $ratio);

    $thumb = @imagecreatetruecolor($newW, $newH);
    if (!$thumb) {
        imagedestroy($srcImg);
        return null;
    }

    // 保持透明背景（PNG/GIF/WebP）
    if ($ext === 'png' || $ext === 'gif' || $ext === 'webp') {
        imagealphablending($thumb, false);
        imagesavealpha($thumb, true);
    }

    imagecopyresampled($thumb, $srcImg, 0, 0, 0, 0, $newW, $newH, $srcW, $srcH);
    imagedestroy($srcImg);

    // 缩略图文件名：原文件_thumb.jpg（统一输出为 JPEG，体积更小）
    $baseName = pathinfo($sourcePath, PATHINFO_FILENAME);
    $thumbName = $baseName . '_thumb.jpg';
    $thumbPath = $outputDir . '/' . $thumbName;

    $saved = @imagejpeg($thumb, $thumbPath, 80);
    imagedestroy($thumb);
    return $saved ? $thumbName : null;
}

// ==============================
// 工具函数
// ==============================

function buildSurveyFilterQuery(array $params): array
{
    $conditions = [];
    $binds = [];

    if (!empty($params['q_name'])) {
        $conditions[] = 'name LIKE ?';
        $binds[] = '%' . $params['q_name'] . '%';
    }
    if (!empty($params['q_phone'])) {
        $conditions[] = 'phone LIKE ?';
        $binds[] = '%' . $params['q_phone'] . '%';
    }
    if (!empty($params['q_email'])) {
        $conditions[] = 'email LIKE ?';
        $binds[] = '%' . $params['q_email'] . '%';
    }
    if (!empty($params['q_company'])) {
        $conditions[] = 'company LIKE ?';
        $binds[] = '%' . $params['q_company'] . '%';
    }
    if (!empty($params['q_industry'])) {
        $conditions[] = 'industry LIKE ?';
        $binds[] = '%' . $params['q_industry'] . '%';
    }
    if (!empty($params['q_source'])) {
        $conditions[] = 'source LIKE ?';
        $binds[] = '%' . $params['q_source'] . '%';
    }
    if (!empty($params['q_budget'])) {
        $conditions[] = 'budget = ?';
        $binds[] = $params['q_budget'];
    }
    if (!empty($params['q_rating'])) {
        $conditions[] = 'rating = ?';
        $binds[] = $params['q_rating'];
    }
    if (!empty($params['q_start_date'])) {
        $conditions[] = 'DATE(created_at) >= ?';
        $binds[] = $params['q_start_date'];
    }
    if (!empty($params['q_end_date'])) {
        $conditions[] = 'DATE(created_at) <= ?';
        $binds[] = $params['q_end_date'];
    }
    if (!empty($params['q_status'])) {
        $conditions[] = 'status = ?';
        $binds[] = $params['q_status'];
    }

    $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
    return [$where, $binds];
}

// ==============================
// 回答状态管理
// ==============================

function getResponseStatusLabel(string $status): string
{
    $map = [
        'draft'      => '草稿',
        'incomplete' => '未完成',
        'submitted'  => '已提交',
        'reviewing'  => '待审核',
        'approved'   => '审核通过',
        'returned'   => '已回退',
    ];
    return $map[$status] ?? $status;
}

function getResponseStatusClass(string $status): string
{
    $map = [
        'draft'      => 'status-draft',
        'incomplete' => 'status-incomplete',
        'submitted'  => 'status-submitted',
        'reviewing'  => 'status-reviewing',
        'approved'   => 'status-approved',
        'returned'   => 'status-returned',
    ];
    return $map[$status] ?? 'status-default';
}

function updateResponseStatus(PDO $pdo, int $responseId, string $status): void
{
    $stmt = $pdo->prepare('UPDATE survey_responses SET status = ? WHERE id = ?');
    $stmt->execute([$status, $responseId]);
}

// 根据 assignment_id 查找该分配的最近一条回答
function getResponseByAssignment(PDO $pdo, int $assignmentId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM survey_responses WHERE assignment_id = ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$assignmentId]);
    return $stmt->fetch() ?: null;
}

// 重置分配状态为 pending（回退时使用）
function resetAssignmentToPending(PDO $pdo, int $assignmentId): void
{
    $stmt = $pdo->prepare('UPDATE questionnaire_assignments SET status = ?, completed_at = NULL WHERE id = ?');
    $stmt->execute(['pending', $assignmentId]);
}

// 获取回答状态统计
function getResponseStatusCounts(PDO $pdo): array
{
    $stmt = $pdo->query("SELECT status, COUNT(*) AS cnt FROM survey_responses GROUP BY status");
    return $stmt->fetchAll();
}

function buildQueryString(array $params, array $exclude = []): string
{
    $filtered = array_filter($params, function ($key) use ($exclude) {
        return !in_array($key, $exclude, true);
    }, ARRAY_FILTER_USE_KEY);
    return http_build_query($filtered);
}

// ==============================
// 伪静态 URL 生成
// ==============================

/**
 * 路由表：内部路径 → 伪静态 URL
 */
function getUrlMap(): array
{
    return [
        '' => '/',
        'index' => '/',
        'login' => '/login',
        'logout' => '/logout',

        'user/index'   => '/user',
        'user/login'   => '/user/login',
        'user/logout'  => '/user/logout',

        'submit'       => '/submit',
        'save_draft'   => '/save-draft',

        'admin/index'                      => '/admin',
        'admin/admin_login'                => '/admin/login',
        'admin/admin_logout'               => '/admin/logout',
        'admin/questionnaires'             => '/admin/questionnaires',
        'admin/questionnaire_edit'         => '/admin/questionnaire/',
        'admin/questionnaire_assign'       => '/admin/questionnaire/:id/assign',
        'admin/questionnaire_attachments'  => '/admin/questionnaire/:id/attachments',
        'admin/admin_analysis'             => '/admin/analysis',
        'admin/admin_charts'               => '/admin/charts',
        'admin/admin_users'                => '/admin/users',
        'admin/admin_site_settings'        => '/admin/settings',
        'admin/admin_export'               => '/admin/export',
        'admin/admin_export_attachments'   => '/admin/export-attachments',
        'admin/admin_excel'                => '/admin/excel',
        'admin/admin_response_detail'      => '/admin/response/',
        'admin/admin_edit'                 => '/admin/edit/',
    ];
}

/**
 * 生成伪静态 URL
 * @param string $internalPath  内部路径，如 'admin/questionnaires'
 * @param array  $params        查询参数，如 ['id' => 5, 'page' => 2]
 * @return string 伪静态 URL
 */
function url(string $internalPath = '', array $params = []): string
{
    $map = getUrlMap();

    if (isset($map[$internalPath])) {
        $cleanUrl = $map[$internalPath];

        // 处理带 ID 的路由占位符 (如 '/admin/questionnaire/:id/assign')
        if (strpos($cleanUrl, ':id') !== false && isset($params['id'])) {
            $cleanUrl = str_replace(':id', (int)$params['id'], $cleanUrl);
            unset($params['id']);
        }

        if ($params) {
            $cleanUrl .= '?' . http_build_query($params);
        }
        return $cleanUrl;
    }

    // 未匹配时回退为 .php 路径
    $query = $params ? '?' . http_build_query($params) : '';
    return '/' . ltrim($internalPath, '/') . $query;
}

/**
 * 获取站点基本 URL（不带尾部斜杠）
 */
function siteBaseUrl(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host;
}

/**
 * 跳转到指定内部路径
 */
function redirect(string $internalPath = '', array $params = []): void
{
    header('Location: ' . url($internalPath, $params));
    exit;
}

// ==============================
// CSRF 防护
// ==============================

/**
 * 获取或生成 CSRF Token
 */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * 输出 CSRF 隐藏字段（用于表单）
 */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrfToken()) . '">';
}

/**
 * 校验 CSRF Token（POST 请求调用）
 */
function csrfCheck(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        exit('CSRF 校验失败，请刷新页面后重试。');
    }
}

/**
 * 对 CSV 导出值进行安全转义（防公式注入）
 * 如果值以 =、+、-、@ 开头，在前面添加制表符阻止 Excel 公式执行
 */
function csvEscape(string $value): string
{
    if ($value === '') return '';
    // 防止 CSV 公式注入
    if (in_array($value[0], ['=', '+', '-', '@'], true)) {
        return "\t" . $value;
    }
    return $value;
}
