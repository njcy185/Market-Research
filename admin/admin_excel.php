<?php
require_once __DIR__ . '/config.php';
requireAdmin();

// 清除所有之前的输出，避免污染 XLSX 二进制数据
while (ob_get_level()) ob_end_clean();
error_reporting(0);

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="survey_export_' . date('Ymd_His') . '.xlsx"');

list($where, $binds) = buildSurveyFilterQuery($_GET);

// 问卷筛选
$qnrFilter = !empty($_GET['q_questionnaire']) ? (int)$_GET['q_questionnaire'] : 0;
if ($qnrFilter > 0) {
    $where .= ($where ? ' AND ' : 'WHERE ') . 'questionnaire_id = ?';
    $binds[] = $qnrFilter;
}

$sql = 'SELECT * FROM survey_responses ' . $where . ' ORDER BY created_at DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($binds);
$rows = $stmt->fetchAll();

// 简单的 XLSX 生成（基于 ZIP + XML）
$tmpDir = sys_get_temp_dir() . '/xlsx_' . uniqid();
mkdir($tmpDir, 0755, true);

// [Content_Types].xml
$contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
    . '<Default Extension="xml" ContentType="application/xml"/>'
    . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
    . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
    . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
    . '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
    . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
    . '</Types>';
file_put_contents($tmpDir . '/[Content_Types].xml', $contentTypes);

// _rels/.rels
mkdir($tmpDir . '/_rels', 0755, true);
$rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
    . '</Relationships>';
file_put_contents($tmpDir . '/_rels/.rels', $rels);

// xl/workbook.xml
mkdir($tmpDir . '/xl', 0755, true);
$workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
    . '<sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets>'
    . '</workbook>';
file_put_contents($tmpDir . '/xl/workbook.xml', $workbook);

// xl/_rels/workbook.xml.rels
mkdir($tmpDir . '/xl/_rels', 0755, true);
$wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
    . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
    . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
    . '</Relationships>';
file_put_contents($tmpDir . '/xl/_rels/workbook.xml.rels', $wbRels);

// xl/styles.xml
$styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
    . '<fonts count="1"><font><sz val="11"/></font></fonts>'
    . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
    . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
    . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
    . '<cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs>'
    . '</styleSheet>';
file_put_contents($tmpDir . '/xl/styles.xml', $styles);

// 收集字符串和构建 sheet
$allQnrs = getQuestionnaires($pdo);
$qnrMap = [];
foreach ($allQnrs as $qn) { $qnrMap[$qn['id']] = $qn['title']; }

$headers = ['ID','问卷','姓名','手机号','邮箱','公司','行业','预算','需求','关注点','渠道','提交时间'];
$sharedStrings = array_flip($headers);
$nextIndex = count($headers);
$sheetRows = '';

// 标题行
$headerRefs = [];
foreach ($headers as $h) {
    $headerRefs[] = '<c r="' . colName(count($headerRefs)) . '1" t="s"><v>' . $sharedStrings[$h] . '</v></c>';
}
$sheetRows .= '<row r="1">' . implode('', $headerRefs) . '</row>';

// 数据行
$rowNum = 1;
foreach ($rows as $rowData) {
    $rowNum++;
    $cells = '';
    $colIdx = 0;
    $qnrTitle = '';
    if (!empty($rowData['questionnaire_id']) && isset($qnrMap[$rowData['questionnaire_id']])) {
        $qnrTitle = $qnrMap[$rowData['questionnaire_id']];
    }
    $rowValues = [
        $rowData['id'], $qnrTitle, $rowData['name'], $rowData['phone'], $rowData['email'],
        $rowData['company'], $rowData['industry'], $rowData['budget'], $rowData['need'],
        $rowData['rating'], $rowData['source'], $rowData['created_at']
    ];
    foreach ($rowValues as $val) {
        $col = colName($colIdx);
        if (!isset($sharedStrings[strval($val)])) {
            $sharedStrings[strval($val)] = $nextIndex++;
        }
        $si = $sharedStrings[strval($val)];
        $cells .= '<c r="' . $col . $rowNum . '" t="s"><v>' . $si . '</v></c>';
        $colIdx++;
    }
    $sheetRows .= '<row r="' . $rowNum . '">' . $cells . '</row>';
}

// xl/worksheets/sheet1.xml
mkdir($tmpDir . '/xl/worksheets', 0755, true);
$sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
    . '<sheetData>' . $sheetRows . '</sheetData>'
    . '</worksheet>';
file_put_contents($tmpDir . '/xl/worksheets/sheet1.xml', $sheet);

// xl/sharedStrings.xml
$ssItems = '';
foreach (array_keys($sharedStrings) as $str) {
    // 剔除 XML 无效控制字符（保留 tab、CR、LF）
    $str = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $str);
    $ssItems .= '<si><t>' . htmlspecialchars($str, ENT_QUOTES, 'UTF-8') . '</t></si>';
}
$sharedStringsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . count($sharedStrings) . '" uniqueCount="' . count($sharedStrings) . '">'
    . $ssItems . '</sst>';
file_put_contents($tmpDir . '/xl/sharedStrings.xml', $sharedStringsXml);

// 打包 ZIP
$zip = new ZipArchive();
$zipPath = $tmpDir . '/output.zip';
$zip->open($zipPath, ZipArchive::CREATE);
$files = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($tmpDir, RecursiveDirectoryIterator::SKIP_DOTS),
    RecursiveIteratorIterator::LEAVES_ONLY
);
foreach ($files as $file) {
    $filePath = $file->getRealPath();
    $relativePath = str_replace('\\', '/', substr($filePath, strlen($tmpDir) + 1));
    if ($relativePath === 'output.zip') continue;
    if (is_file($filePath)) $zip->addFile($filePath, $relativePath);
}
$zip->close();

header('Content-Length: ' . filesize($zipPath));
readfile($zipPath);

// 清理
array_map('unlink', glob($tmpDir . '/*'));
array_map('unlink', glob($tmpDir . '/_rels/*'));
array_map('unlink', glob($tmpDir . '/xl/*'));
array_map('unlink', glob($tmpDir . '/xl/_rels/*'));
array_map('unlink', glob($tmpDir . '/xl/worksheets/*'));
rmdir($tmpDir . '/xl/worksheets');
rmdir($tmpDir . '/xl/_rels');
rmdir($tmpDir . '/xl');
rmdir($tmpDir . '/_rels');
rmdir($tmpDir);

function colName(int $index): string
{
    $letters = '';
    while ($index >= 0) {
        $letters = chr($index % 26 + 65) . $letters;
        $index = intval($index / 26) - 1;
    }
    return $letters;
}
