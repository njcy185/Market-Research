<?php
require_once __DIR__ . '/config.php';
requireAdmin();

$qnrId = isset($_GET['questionnaire_id']) ? (int)$_GET['questionnaire_id'] : 0;
$qnr = $qnrId > 0 ? getQuestionnaireById($pdo, $qnrId) : null;

if (!$qnr) {
    // 无指定问卷时给出选择
    $questionnaires = getQuestionnaires($pdo);
    $pageTitle = '导出问卷附件';
    $pageSubtitle = '选择一个问卷导出其所有提交附件';
    $currentPage = 'questionnaires';
    require __DIR__ . '/sidebar.php';
    ?>
    <div class="dashboard-card" style="max-width:600px;">
        <div class="card-header"><h3>📎 选择问卷</h3></div>
        <div class="card-body">
            <?php if (empty($questionnaires)): ?>
                <div class="empty-text">暂无问卷</div>
            <?php else: ?>
                <ul style="list-style:none;display:flex;flex-direction:column;gap:8px;">
                    <?php foreach ($questionnaires as $qn): ?>
                        <li>
                            <a href="?questionnaire_id=<?php echo $qn['id']; ?>" class="action-link" style="display:block;text-align:left;padding:14px 18px;">
                                📋 <?php echo htmlspecialchars($qn['title']); ?>
                                <span style="float:right;color:#888;font-size:12px;"><?php echo $qn['question_count']; ?> 题</span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
    <?php
    require __DIR__ . '/sidebar_close.php';
    exit;
}

// 获取该问卷的所有提交
$stmt = $pdo->prepare('SELECT id FROM survey_responses WHERE questionnaire_id = ? ORDER BY id DESC');
$stmt->execute([$qnrId]);
$responseIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

// 获取这些提交的附件
$attachments = [];
if (!empty($responseIds)) {
    $placeholders = implode(',', array_fill(0, count($responseIds), '?'));
    $stmt = $pdo->prepare("SELECT a.* FROM survey_attachments a WHERE a.response_id IN ($placeholders) ORDER BY a.response_id, a.id");
    $stmt->execute($responseIds);
    $attachments = $stmt->fetchAll();
}

// 如果有打包下载请求
if (isset($_GET['download'])) {
    if (empty($attachments)) {
        header('Content-Type: text/html; charset=utf-8');
        echo '该问卷暂无附件可导出';
        exit;
    }

    $uploadsDir = __DIR__ . '/../uploads';
    $tmpZip = sys_get_temp_dir() . '/qnr_attachments_' . uniqid() . '.zip';
    $zip = new ZipArchive();
    $zip->open($tmpZip, ZipArchive::CREATE);

    $added = 0;
    foreach ($attachments as $att) {
        // 文件路径：uploads/{questionnaire_id}/{stored_name} 或旧路径
        $filePath = __DIR__ . '/../' . $att['file_path'];
        if (!file_exists($filePath)) {
            // 兼容旧路径 uploads/{stored_name}
            $filePath = $uploadsDir . '/' . $att['stored_name'];
        }
        if (!file_exists($filePath)) {
            // 兼容旧签名路径
            $filePath = $uploadsDir . '/signatures/' . $att['stored_name'];
        }
        if (file_exists($filePath)) {
            $zipName = 'response_' . $att['response_id'] . '/' . $att['original_name'];
            $counter = 1;
            $baseName = $zipName;
            while ($zip->locateName($zipName) !== false) {
                $info = pathinfo($baseName);
                $zipName = $info['dirname'] . '/' . $info['filename'] . '_' . $counter . '.' . ($info['extension'] ?? '');
                $counter++;
            }
            $zip->addFile($filePath, $zipName);
            $added++;
        }
    }

    $zip->close();

    if ($added > 0) {
        $safeTitle = preg_replace('/[^a-zA-Z0-9_\x{4e00}-\x{9fa5}]/u', '_', $qnr['title']);
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="问卷附件_' . $safeTitle . '_' . date('Ymd_His') . '.zip"');
        header('Content-Length: ' . filesize($tmpZip));
        readfile($tmpZip);
        unlink($tmpZip);
        exit;
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo '附件文件不存在';
        unlink($tmpZip);
        exit;
    }
}

// 附件按提交分组
$attGrouped = [];
foreach ($attachments as $att) {
    $attGrouped[$att['response_id']][] = $att;
}

$pageTitle = '导出问卷附件';
$pageSubtitle = htmlspecialchars($qnr['title']) . ' · ' . count($responseIds) . ' 条提交 · ' . count($attachments) . ' 个附件';
$currentPage = 'questionnaires';
require __DIR__ . '/sidebar.php';
?>

<div style="margin-bottom:16px;display:flex;gap:12px;align-items:center;flex-wrap:wrap;">
    <a href="questionnaires.php" class="action-link">← 返回问卷列表</a>
    <?php if (!empty($attachments)): ?>
        <a href="?questionnaire_id=<?php echo $qnrId; ?>&download=1" class="submit-btn" style="padding:10px 20px;font-size:14px;flex:none;text-decoration:none;display:inline-flex;align-items:center;gap:6px;">
            📦 打包下载全部附件 (<?php echo count($attachments); ?> 个)
        </a>
    <?php endif; ?>
</div>

<div class="dashboard-card">
    <div class="card-header">
        <h3>📎 附件列表 <span class="badge"><?php echo count($responseIds); ?> 条提交，<?php echo count($attachments); ?> 个附件</span></h3>
    </div>
    <div class="card-body" style="padding:0;">
        <?php if (empty($attGrouped)): ?>
            <div class="empty-text">该问卷暂无附件</div>
        <?php else: ?>
            <div class="table-wrap" style="border-radius:0;box-shadow:none;">
                <table>
                    <thead>
                        <tr>
                            <th style="width:60px;">附件ID</th>
                            <th style="width:80px;">提交ID</th>
                            <th>文件名</th>
                            <th style="width:100px;">大小</th>
                            <th style="width:140px;">上传时间</th>
                            <th style="width:60px;">预览</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($attachments as $att): 
                            $filePath = __DIR__ . '/../' . $att['file_path'];
                            $altPath = __DIR__ . '/../uploads/' . $att['stored_name'];
                            $altPath2 = __DIR__ . '/../uploads/signatures/' . $att['stored_name'];
                            $exists = file_exists($filePath) || file_exists($altPath) || file_exists($altPath2);
                            $realPath = file_exists($filePath) ? $filePath : (file_exists($altPath) ? $altPath : $altPath2);
                            $fileSize = $exists ? filesize($realPath) : 0;
                        ?>
                            <tr style="<?php echo !$exists ? 'opacity:0.4;' : ''; ?>">
                                <td><?php echo $att['id']; ?></td>
                                <td><?php echo $att['response_id']; ?></td>
                                <td>
                                    <?php if ($exists): ?>
                                        <a href="../view_attachment.php?id=<?php echo $att['id']; ?>" target="_blank" style="color:#1a73e8;">
                                            <?php echo htmlspecialchars($att['original_name']); ?>
                                        </a>
                                    <?php else: ?>
                                        <span style="color:#999;"><?php echo htmlspecialchars($att['original_name']); ?> (文件丢失)</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $exists ? round($fileSize / 1024, 1) . ' KB' : '-'; ?></td>
                                <td><?php echo substr($att['created_at'], 0, 16); ?></td>
                                <td>
                                    <?php if ($exists): 
                                        $ext = strtolower(pathinfo($att['original_name'], PATHINFO_EXTENSION));
                                        $imageExts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'];
                                        if (in_array($ext, $imageExts)): ?>
                                            <a href="../view_attachment.php?id=<?php echo $att['id']; ?>" target="_blank">
                                                <img src="../view_attachment.php?id=<?php echo $att['id']; ?>" alt="<?php echo htmlspecialchars($att['original_name']); ?>" class="attachment-thumb-table">
                                            </a>
                                        <?php else: ?>
                                            <a href="../view_attachment.php?id=<?php echo $att['id']; ?>" target="_blank">查看</a>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span style="color:#ccc;">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/sidebar_close.php'; ?>
