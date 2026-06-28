<?php
require_once __DIR__ . '/config.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    http_response_code(404);
    exit('附件不存在');
}

$stmt = $pdo->prepare('SELECT * FROM survey_attachments WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$attachment = $stmt->fetch();

if (!$attachment) {
    http_response_code(404);
    exit('附件不存在');
}

$filePath = __DIR__ . '/' . $attachment['file_path'];
if (!file_exists($filePath)) {
    http_response_code(404);
    exit('文件不存在');
}

// MIME 类型 — 优先按实际存储文件的扩展名判断（防止 PDF 降级回退到 PNG 后 MIME 不匹配）
$realExt = strtolower(pathinfo($attachment['file_path'], PATHINFO_EXTENSION));
$nameExt = strtolower(pathinfo($attachment['original_name'], PATHINFO_EXTENSION));
// 以实际文件扩展名为准；若无法识别则回退到原名扩展名
$ext = !empty($realExt) && $realExt !== $nameExt ? $realExt : $nameExt;
$mimeTypes = [
    'pdf'  => 'application/pdf',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'gif'  => 'image/gif',
    'webp' => 'image/webp',
    'doc'  => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls'  => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'zip'  => 'application/zip',
];
$mime = $mimeTypes[$ext] ?? 'application/octet-stream';

// 图片和 PDF 内联显示，其他下载
$inline = in_array($ext, ['jpg','jpeg','png','gif','webp','pdf']);

// 清理可能的输出缓冲
while (ob_get_level()) ob_end_clean();

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($filePath));
// 下载文件名仍使用 original_name，保持用户友好的文件名
$downloadName = $attachment['original_name'];
if ($inline) {
    header('Content-Disposition: inline; filename="' . $downloadName . '"');
} else {
    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
}
header('Cache-Control: public, max-age=3600');

readfile($filePath);
