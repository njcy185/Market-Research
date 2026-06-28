<?php
require_once __DIR__ . '/config.php';
requireAdmin();

$format = $_GET['format'] ?? 'csv';

// 构建查询
list($where, $binds) = buildSurveyFilterQuery($_GET);

// 问卷筛选（与 index.php 保持一致）
$qnrFilter = !empty($_GET['q_questionnaire']) ? (int)$_GET['q_questionnaire'] : 0;
if ($qnrFilter > 0) {
    $where .= ($where ? ' AND ' : 'WHERE ') . 'questionnaire_id = ?';
    $binds[] = $qnrFilter;
}

$sql = 'SELECT * FROM survey_responses ' . $where . ' ORDER BY created_at DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($binds);
$rows = $stmt->fetchAll();

// 问卷 ID->标题 映射
$allQnrs = getQuestionnaires($pdo);
$qnrMap = [];
foreach ($allQnrs as $qn) {
    $qnrMap[$qn['id']] = $qn['title'];
}

// 准备数据
$data = [];
foreach ($rows as $row) {
    $qnrTitle = '';
    if (!empty($row['questionnaire_id']) && isset($qnrMap[$row['questionnaire_id']])) {
        $qnrTitle = $qnrMap[$row['questionnaire_id']];
    }
    $data[] = [
        'id'         => $row['id'],
        'questionnaire' => $qnrTitle,
        'name'       => $row['name'],
        'phone'      => $row['phone'],
        'email'      => $row['email'],
        'company'    => $row['company'],
        'industry'   => $row['industry'],
        'budget'     => $row['budget'],
        'need'       => $row['need'],
        'rating'     => $row['rating'],
        'source'     => $row['source'],
        'extra_data' => $row['extra_data'],
        'created_at' => $row['created_at'],
    ];
}

// 根据格式输出
switch ($format) {
    case 'json':
        exportJson($data);
        break;
    case 'excel':
        exportExcel($data, $pdo);
        break;
    case 'html':
        exportHtml($data);
        break;
    case 'csv':
    default:
        exportCsv($data);
        break;
}

// ========== CSV 导出 ==========
function exportCsv(array $data): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="survey_export_' . date('Ymd_His') . '.csv"');

    // BOM for Excel 兼容
    echo chr(0xEF) . chr(0xBB) . chr(0xBF);

    $output = fopen('php://output', 'w');

    $headers = ['ID', '问卷', '姓名', '手机号', '邮箱', '公司', '行业', '预算', '需求', '关注点', '渠道', '附加数据', '提交时间'];
    fputcsv($output, $headers);

    foreach ($data as $row) {
        fputcsv($output, [
            $row['id'],
            csvEscape($row['questionnaire']),
            csvEscape($row['name']),
            csvEscape($row['phone']),
            csvEscape($row['email']),
            csvEscape($row['company']),
            csvEscape($row['industry']),
            csvEscape($row['budget']),
            csvEscape($row['need']),
            csvEscape($row['rating']),
            csvEscape($row['source']),
            csvEscape($row['extra_data']),
            $row['created_at'],
        ]);
    }

    fclose($output);
    exit;
}

// ========== JSON 导出 ==========
function exportJson(array $data): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="survey_export_' . date('Ymd_His') . '.json"');

    echo json_encode([
        'exported_at' => date('Y-m-d H:i:s'),
        'total'       => count($data),
        'records'     => $data,
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

    exit;
}

// ========== Excel (XLSX) 导出 ==========
function exportExcel(array $data, PDO $pdo): void
{
    // 清除所有之前的输出，避免污染 XLSX 二进制数据
    while (ob_get_level()) ob_end_clean();
    error_reporting(0);

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="survey_export_' . date('Ymd_His') . '.xlsx"');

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
        . '<fonts count="2">'
        . '<font><b/><sz val="11"/><color rgb="FF1A73E8"/></font>'
        . '<font><sz val="11"/></font>'
        . '</fonts>'
        . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="2">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '</cellXfs>'
        . '</styleSheet>';
    file_put_contents($tmpDir . '/xl/styles.xml', $styles);

    $headers = ['ID', '问卷', '姓名', '手机号', '邮箱', '公司', '行业', '预算', '需求', '关注点', '渠道', '提交时间'];
    $sharedStrings = [];
    $nextIndex = 0;

    $registerString = function(string $val) use (&$sharedStrings, &$nextIndex): int
    {
        if (!isset($sharedStrings[$val])) {
            $sharedStrings[$val] = $nextIndex++;
        }
        return $sharedStrings[$val];
    };

    // 注册标题
    $headerIndices = [];
    foreach ($headers as $h) {
        $headerIndices[] = $registerString($h);
    }

    // 收集数据行的字符串
    $dataRowsInfo = [];
    foreach ($data as $rowData) {
        $rowVals = [
            (string)$rowData['id'],
            $rowData['questionnaire'],
            $rowData['name'],
            $rowData['phone'],
            $rowData['email'],
            $rowData['company'],
            $rowData['industry'],
            $rowData['budget'],
            $rowData['need'],
            $rowData['rating'],
            $rowData['source'],
            $rowData['created_at'],
        ];
        $indices = [];
        foreach ($rowVals as $val) {
            $indices[] = $registerString((string)$val);
        }
        $dataRowsInfo[] = $indices;
    }

    // 构建 sheet XML
    $sheetRows = '';
    // 标题行 (style 0 = bold blue)
    $hCells = '';
    $colIdx = 0;
    foreach ($headerIndices as $si) {
        $hCells .= '<c r="' . colName($colIdx) . '1" t="s" s="0"><v>' . $si . '</v></c>';
        $colIdx++;
    }
    $sheetRows .= '<row r="1">' . $hCells . '</row>';

    // 数据行 (style 1 = normal)
    $rowNum = 1;
    foreach ($dataRowsInfo as $indices) {
        $rowNum++;
        $cells = '';
        $colIdx = 0;
        foreach ($indices as $si) {
            $cells .= '<c r="' . colName($colIdx) . $rowNum . '" t="s" s="1"><v>' . $si . '</v></c>';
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
    // 按索引顺序排列
    $ssOrdered = array_fill(0, count($sharedStrings), '');
    foreach ($sharedStrings as $str => $idx) {
        $ssOrdered[$idx] = $str;
    }
    $ssItems = '';
    foreach ($ssOrdered as $str) {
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
    array_map('unlink', glob($tmpDir . '/*') ?: []);
    array_map('unlink', glob($tmpDir . '/_rels/*') ?: []);
    array_map('unlink', glob($tmpDir . '/xl/*') ?: []);
    array_map('unlink', glob($tmpDir . '/xl/_rels/*') ?: []);
    array_map('unlink', glob($tmpDir . '/xl/worksheets/*') ?: []);
    @rmdir($tmpDir . '/xl/worksheets');
    @rmdir($tmpDir . '/xl/_rels');
    @rmdir($tmpDir . '/xl');
    @rmdir($tmpDir . '/_rels');
    @rmdir($tmpDir);

    exit;
}

// ========== HTML 在线预览导出 ==========
function exportHtml(array $data): void
{
    header('Content-Type: text/html; charset=utf-8');
    // 如果传了 download=1 则作为文件下载
    $download = !empty($_GET['download']);
    if ($download) {
        header('Content-Disposition: attachment; filename="survey_export_' . date('Ymd_His') . '.html"');
    }
    $total = count($data);

    echo '<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>调研数据导出 - ' . date('Y-m-d H:i:s') . '</title>
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;background:#f5f7fa;color:#333;padding:20px}
h1{font-size:20px;margin-bottom:4px;color:#1a73e8}
.subtitle{font-size:13px;color:#999;margin-bottom:16px}
.toolbar{display:flex;gap:10px;margin-bottom:16px;flex-wrap:wrap}
.toolbar button,.toolbar a{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:6px;font-size:13px;font-weight:500;cursor:pointer;border:1px solid #ddd;background:#fff;color:#333;text-decoration:none;transition:all .15s}
.toolbar button:hover,.toolbar a:hover{background:#f0f0f0;border-color:#ccc}
.toolbar button.primary{background:linear-gradient(135deg,#1a73e8,#1557b0);color:#fff;border:none}
.toolbar button.primary:hover{box-shadow:0 2px 8px rgba(26,115,232,.3)}
.search-box{flex:1;min-width:200px;padding:8px 12px;border:1px solid #ddd;border-radius:6px;font-size:13px;outline:none}
.search-box:focus{border-color:#1a73e8;box-shadow:0 0 0 2px rgba(26,115,232,.1)}
.table-wrap{overflow-x:auto;background:#fff;border-radius:10px;box-shadow:0 1px 4px rgba(0,0,0,.04);border:1px solid #f0f0f0}
table{width:100%;border-collapse:collapse;font-size:13px;min-width:1100px}
th{position:sticky;top:0;background:#fafbfc;padding:10px 12px;text-align:left;font-weight:600;color:#666;border-bottom:2px solid #e8e8e8;white-space:nowrap;cursor:pointer;user-select:none}
th:hover{color:#1a73e8}
th .sort-icon{font-size:10px;margin-left:4px;opacity:.4}
th.sorted .sort-icon{opacity:1}
td{padding:9px 12px;border-bottom:1px solid #f5f5f5;color:#444;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
tr:hover td{background:#fafbfc}
.empty{text-align:center;padding:48px;color:#bbb}
.footer{padding:10px 12px;font-size:12px;color:#999;border-top:1px solid #f5f5f5;text-align:right}
@media(max-width:768px){body{padding:10px}th,td{padding:8px 10px;font-size:12px}}
</style>
</head>
<body>
<h1>📊 调研数据导出</h1>
<p class="subtitle">导出时间：' . date('Y-m-d H:i:s') . ' | 共 ' . $total . ' 条记录</p>
<div class="toolbar">
    <input type="text" class="search-box" id="searchInput" placeholder="🔍 搜索姓名/公司/手机号..." oninput="filterTable()">
    <a href="?format=html&download=1' . buildFilterQueryParams($_GET) . '" class="primary">📥 下载 HTML</a>
    <a href="?format=csv' . buildFilterQueryParams($_GET) . '">📄 下载 CSV</a>
    <a href="?format=json' . buildFilterQueryParams($_GET) . '">📋 下载 JSON</a>
    <a href="?format=excel' . buildFilterQueryParams($_GET) . '">📊 下载 .xlsx</a>
</div>
<div class="table-wrap">
<table id="dataTable">
<thead>
<tr>
    <th onclick="sortTable(0)">ID <span class="sort-icon">⇅</span></th>
    <th onclick="sortTable(1)">问卷 <span class="sort-icon">⇅</span></th>
    <th onclick="sortTable(2)">姓名 <span class="sort-icon">⇅</span></th>
    <th onclick="sortTable(3)">手机号 <span class="sort-icon">⇅</span></th>
    <th onclick="sortTable(4)">邮箱 <span class="sort-icon">⇅</span></th>
    <th onclick="sortTable(5)">公司 <span class="sort-icon">⇅</span></th>
    <th onclick="sortTable(6)">行业 <span class="sort-icon">⇅</span></th>
    <th onclick="sortTable(7)">预算 <span class="sort-icon">⇅</span></th>
    <th onclick="sortTable(8)">需求 <span class="sort-icon">⇅</span></th>
    <th onclick="sortTable(9)">关注点 <span class="sort-icon">⇅</span></th>
    <th onclick="sortTable(10)">渠道 <span class="sort-icon">⇅</span></th>
    <th onclick="sortTable(11)">提交时间 <span class="sort-icon">⇅</span></th>
</tr>
</thead>
<tbody>';

    if (empty($data)) {
        echo '<tr><td colspan="12" class="empty">暂无数据</td></tr>';
    } else {
        foreach ($data as $row) {
            echo '<tr>';
            echo '<td>' . htmlspecialchars((string)$row['id']) . '</td>';
            echo '<td>' . htmlspecialchars($row['questionnaire']) . '</td>';
            echo '<td>' . htmlspecialchars($row['name']) . '</td>';
            echo '<td>' . htmlspecialchars($row['phone']) . '</td>';
            echo '<td>' . htmlspecialchars($row['email']) . '</td>';
            echo '<td>' . htmlspecialchars($row['company']) . '</td>';
            echo '<td>' . htmlspecialchars($row['industry']) . '</td>';
            echo '<td>' . htmlspecialchars($row['budget']) . '</td>';
            echo '<td title="' . htmlspecialchars($row['need']) . '">' . htmlspecialchars(mb_strlen($row['need']) > 30 ? mb_substr($row['need'], 0, 30) . '...' : $row['need']) . '</td>';
            echo '<td>' . htmlspecialchars($row['rating']) . '</td>';
            echo '<td>' . htmlspecialchars($row['source']) . '</td>';
            echo '<td>' . htmlspecialchars($row['created_at']) . '</td>';
            echo '</tr>';
        }
    }

    echo '</tbody></table>
<div class="footer">共 ' . $total . ' 条记录</div>
</div>
<script>
let sortDir = {};
function sortTable(colIdx) {
    const table = document.getElementById("dataTable");
    const tbody = table.querySelector("tbody");
    const rows = Array.from(tbody.querySelectorAll("tr"));
    if (rows.length === 0 || rows[0].querySelector(".empty")) return;
    const key = colIdx;
    sortDir[key] = !(sortDir[key] || false);
    const asc = sortDir[key];
    rows.sort((a, b) => {
        let va = a.cells[colIdx].textContent.trim();
        let vb = b.cells[colIdx].textContent.trim();
        let na = parseFloat(va), nb = parseFloat(vb);
        if (!isNaN(na) && !isNaN(nb)) { va = na; vb = nb; }
        if (va < vb) return asc ? -1 : 1;
        if (va > vb) return asc ? 1 : -1;
        return 0;
    });
    rows.forEach(r => tbody.appendChild(r));
    // 更新排序图标
    table.querySelectorAll("th .sort-icon").forEach(el => el.textContent = "⇅");
    const icon = table.querySelectorAll("th")[colIdx].querySelector(".sort-icon");
    if (icon) icon.textContent = asc ? "▲" : "▼";
}
function filterTable() {
    const q = document.getElementById("searchInput").value.toLowerCase();
    const rows = document.querySelectorAll("#dataTable tbody tr");
    rows.forEach(r => {
        if (r.querySelector(".empty")) return;
        r.style.display = r.textContent.toLowerCase().includes(q) ? "" : "none";
    });
}
</script>
</body>
</html>';
    exit;
}

// ========== 辅助函数 ==========
function colName(int $index): string
{
    $letters = '';
    while ($index >= 0) {
        $letters = chr($index % 26 + 65) . $letters;
        $index = intval($index / 26) - 1;
    }
    return $letters;
}

function buildFilterQueryParams(array $get): string
{
    $params = [];
    $filterKeys = ['q_name', 'q_phone', 'q_email', 'q_company', 'q_industry', 'q_source',
                   'q_budget', 'q_rating', 'q_questionnaire', 'q_start_date', 'q_end_date'];
    foreach ($filterKeys as $key) {
        if (!empty($get[$key])) {
            $params[$key] = $get[$key];
        }
    }
    return $params ? '&' . http_build_query($params) : '';
}
