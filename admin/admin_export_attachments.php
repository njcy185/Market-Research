<?php
require_once __DIR__ . '/config.php';
requireAdmin();

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="survey_attachments_' . date('Ymd_His') . '.zip"');

$uploadsDir = __DIR__ . '/../uploads';

$zip = new ZipArchive();
$tmpZip = sys_get_temp_dir() . '/attachments_' . uniqid() . '.zip';
$zip->open($tmpZip, ZipArchive::CREATE);

$allAttachments = $pdo->query('SELECT * FROM survey_attachments ORDER BY response_id, id')->fetchAll();

$added = 0;
foreach ($allAttachments as $att) {
    $filePath = __DIR__ . '/../' . $att['file_path'];
    // 兼容旧路径
    if (!file_exists($filePath)) {
        $filePath = $uploadsDir . '/' . $att['stored_name'];
    }
    if (!file_exists($filePath)) {
        $filePath = $uploadsDir . '/signatures/' . $att['stored_name'];
    }
    if (file_exists($filePath)) {
        $zipName = 'response_' . $att['response_id'] . '/' . $att['original_name'];
        // handle duplicate names
        $counter = 1;
        $baseName = $zipName;
        while ($zip->locateName($zipName) !== false) {
            $info = pathinfo($baseName);
            $zipName = $info['dirname'] . '/' . $info['filename'] . '_' . $counter . '.' . $info['extension'];
            $counter++;
        }
        $zip->addFile($filePath, $zipName);
        $added++;
    }
}

$zip->close();

if ($added > 0) {
    readfile($tmpZip);
} else {
    echo '无附件可导出';
}
unlink($tmpZip);
