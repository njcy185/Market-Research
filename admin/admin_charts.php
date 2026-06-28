<?php
require_once __DIR__ . '/config.php';
requireAdmin();

$qnrId = isset($_GET['questionnaire_id']) ? (int)$_GET['questionnaire_id'] : 0;
$questionnaires = getQuestionnaires($pdo);

// 自动选中第一个问卷
if ($qnrId === 0 && !empty($questionnaires)) {
    $qnrId = $questionnaires[0]['id'];
}

$qnr = $qnrId > 0 ? getQuestionnaireById($pdo, $qnrId) : null;
$questions = $qnr ? getQuestionnaireQuestions($pdo, $qnrId) : [];

// 总提交数
$totalResponses = 0;
if ($qnr) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM survey_responses WHERE questionnaire_id = ?');
    $stmt->execute([$qnrId]);
    $totalResponses = (int)$stmt->fetchColumn();
}

// ==============================
// 可视化数据准备
// ==============================
$chartDataJsons = [];

if ($qnr && $totalResponses > 0) {
    $extraStmt = $pdo->prepare("SELECT id, extra_data FROM survey_responses WHERE questionnaire_id = ? AND extra_data IS NOT NULL AND extra_data != ''");
    $extraStmt->execute([$qnrId]);
    $allExtras = $extraStmt->fetchAll();

    $chartPalette = ['#1a73e8','#34a853','#ea4335','#f9ab00','#8e24aa','#00acc1','#e53935','#43a047',
                     '#1e88e5','#c0ca33','#6d4c41','#546e7a','#d81b60','#039be5','#7cb342','#ff7043'];

    foreach ($questions as $q) {
        $qType = $q['question_type'];
        $qId = $q['id'];
        $qTitle = $q['question_title'];
        $qOptions = $q['options'] ?? '';

        $chartable = ['radio', 'select', 'checkbox', 'rating', 'matrix', 'sort'];
        if (!in_array($qType, $chartable)) continue;

        $optLabels = [];
        if (in_array($qType, ['radio', 'select', 'checkbox', 'rating', 'sort'])) {
            $parsed = parseFieldOptions($qOptions);
            foreach ($parsed as $opt) {
                $optLabels[$opt['value']] = $opt['label'];
            }
        }

        $matrixRowLabels = [];
        if ($qType === 'matrix') {
            $parsed = parseFieldOptions($qOptions);
            foreach ($parsed as $opt) {
                $matrixRowLabels[] = $opt['label'];
            }
        }

        $key = 'q_' . $qId;
        $counter = [];

        foreach ($allExtras as $row) {
            $ed = json_decode($row['extra_data'], true);
            if (!is_array($ed) || !isset($ed[$key])) continue;

            $item = $ed[$key];
            $val = is_array($item) ? ($item['value'] ?? '') : $item;
            if ($val === '' || $val === null) continue;

            switch ($qType) {
                case 'radio':
                case 'select':
                    $v = trim((string)$val);
                    if ($v !== '') {
                        $counter[$v] = ($counter[$v] ?? 0) + 1;
                    }
                    break;

                case 'checkbox':
                    $parts = array_map('trim', explode(',', (string)$val));
                    foreach ($parts as $p) {
                        if ($p !== '') {
                            $counter[$p] = ($counter[$p] ?? 0) + 1;
                        }
                    }
                    break;

                case 'rating':
                    $v = trim((string)$val);
                    if ($v !== '') {
                        $counter[$v] = ($counter[$v] ?? 0) + 1;
                    }
                    break;

                case 'sort':
                    $arr = null;
                    if (is_string($val) && (strpos($val, '[') === 0)) {
                        $arr = json_decode($val, true);
                    } elseif (is_array($val)) {
                        $arr = $val;
                    }
                    if (is_array($arr)) {
                        $labels = array_values($optLabels);
                        foreach ($arr as $idx => $rank) {
                            $label = $labels[$idx] ?? ('选项' . ($idx + 1));
                            if (!isset($counter[$label])) $counter[$label] = ['sum' => 0, 'cnt' => 0];
                            $counter[$label]['sum'] += (int)$rank;
                            $counter[$label]['cnt'] += 1;
                        }
                    }
                    break;

                case 'matrix':
                    $obj = null;
                    if (is_string($val) && (strpos($val, '{') === 0)) {
                        $obj = json_decode($val, true);
                    } elseif (is_array($val)) {
                        $obj = $val;
                    }
                    if (is_array($obj)) {
                        foreach ($obj as $ri => $score) {
                            $rLabel = $matrixRowLabels[(int)$ri] ?? ('行' . ($ri + 1));
                            if (!isset($counter[$rLabel])) $counter[$rLabel] = ['sum' => 0, 'cnt' => 0];
                            $counter[$rLabel]['sum'] += (int)$score;
                            $counter[$rLabel]['cnt'] += 1;
                        }
                    }
                    break;
            }
        }

        if (empty($counter)) continue;

        $labels = [];
        $counts = [];

        if ($qType === 'sort' || $qType === 'matrix') {
            foreach ($counter as $lbl => $sc) {
                $labels[] = $lbl;
                $counts[] = round($sc['sum'] / max($sc['cnt'], 1), 2);
            }
        } elseif ($qType === 'checkbox') {
            arsort($counter);
            foreach ($counter as $v => $cnt) {
                $labels[] = $optLabels[$v] ?? $v;
                $counts[] = $cnt;
            }
        } else {
            if ($qType === 'rating') {
                ksort($counter, SORT_NATURAL);
            } else {
                $ordered = [];
                foreach ($optLabels as $v => $lbl) {
                    if (isset($counter[$v])) $ordered[$v] = $counter[$v];
                }
                foreach ($counter as $v => $cnt) {
                    if (!isset($ordered[$v])) $ordered[$v] = $cnt;
                }
                $counter = $ordered;
            }
            foreach ($counter as $v => $cnt) {
                $labels[] = $optLabels[$v] ?? $v;
                $counts[] = $cnt;
            }
        }

        $truncLabels = array_map(function($l) { return mb_strlen($l) > 8 ? mb_substr($l, 0, 8).'…' : $l; }, $labels);

        $chartColorSlice = array_slice($chartPalette, 0, count($labels));
        while (count($chartColorSlice) < count($labels)) {
            $chartColorSlice[] = $chartPalette[count($chartColorSlice) % count($chartPalette)];
        }

        $chartDataJsons[] = [
            'id' => 'chart_q_' . $qId,
            'type' => $qType,
            'title' => $qTitle,
            'labels' => $truncLabels,
            'fullLabels' => $labels,
            'counts' => $counts,
            'colors' => $chartColorSlice,
            'total' => (int)$totalResponses,
        ];
    }
}

$chartCount = count($chartDataJsons);

$pageTitle = '数据分析';
$pageSubtitle = $qnr ? '问卷「' . htmlspecialchars($qnr['title']) . '」的数据可视化分析' : '请选择一个问卷';
$currentPage = 'charts';
require __DIR__ . '/sidebar.php';
?>

<!-- 问卷选择器 -->
<div class="dashboard-card" style="margin-bottom:20px;">
    <div class="card-header">
        <h3>📋 选择问卷</h3>
    </div>
    <div class="card-body">
        <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;">
            <select onchange="location.href='?questionnaire_id='+this.value;" class="form-select" style="max-width:400px;">
                <option value="">-- 请选择问卷 --</option>
                <?php foreach ($questionnaires as $qn): ?>
                    <option value="<?php echo $qn['id']; ?>" <?php echo $qn['id'] === $qnrId ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($qn['title']); ?> (<?php echo $qn['question_count']; ?>题)
                        <?php echo $qn['is_active'] ? ' ★' : ''; ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <a href="../index.php" target="_blank" class="action-link">预览前台 →</a>
            <a href="admin_analysis.php?questionnaire_id=<?php echo $qnrId; ?>" class="action-link">问卷审核 →</a>
        </div>
    </div>
</div>

<?php if (!$qnr): ?>
    <div class="dashboard-card">
        <div class="card-body">
            <div class="empty-text">📋 请先选择或创建一个问卷</div>
        </div>
    </div>
<?php else: ?>

<?php if ($totalResponses === 0): ?>
    <div class="dashboard-card">
        <div class="card-body">
            <div class="empty-text">📭 该问卷暂无提交数据，无法生成图表</div>
        </div>
    </div>
<?php elseif ($chartCount === 0): ?>
    <div class="dashboard-card">
        <div class="card-body">
            <div class="empty-text">📊 该问卷无可图表化的题目（单选/多选/评分/排序/矩阵）</div>
        </div>
    </div>
<?php else: ?>

<!-- 概览 -->
<div class="stats-grid" style="grid-template-columns: repeat(3, 1fr);">
    <div class="stat-card">
        <div class="stat-icon" style="background:#e8f0fe;color:#1a73e8;">📝</div>
        <div class="stat-info">
            <div class="stat-value"><?php echo $totalResponses; ?></div>
            <div class="stat-label">总提交数</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:#e6f4ea;color:#1e8e3e;">❓</div>
        <div class="stat-info">
            <div class="stat-value"><?php echo count($questions); ?></div>
            <div class="stat-label">题目数量</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:#fef7e0;color:#e37400;">📊</div>
        <div class="stat-info">
            <div class="stat-value"><?php echo $chartCount; ?></div>
            <div class="stat-label">可统计题目</div>
        </div>
    </div>
</div>

<!-- 数据分析 -->
<div class="dashboard-card" id="charts-section" style="margin-bottom:20px;">
    <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
        <h3>📊 数据分析 <span style="font-size:13px;font-weight:400;color:#888;">共 <?php echo $chartCount; ?> 道可统计题目</span></h3>
        <div style="display:flex;gap:8px;">
            <button class="qnr-btn qnr-btn-default chart-toggle-btn" data-expand="1" style="padding:4px 12px;font-size:12px;">全部展开</button>
            <button class="qnr-btn qnr-btn-default chart-toggle-btn" data-expand="0" style="padding:4px 12px;font-size:12px;">全部收起</button>
        </div>
    </div>
    <div class="card-body">
        <div class="charts-grid">
            <?php foreach ($chartDataJsons as $ci => $chart): ?>
            <div class="chart-card" id="chart_card_<?php echo $chart['id']; ?>">
                <div class="chart-card-header" onclick="toggleChartCard('chart_card_<?php echo $chart['id']; ?>')">
                    <div class="chart-card-title-group">
                        <span class="chart-card-index"><?php echo $ci + 1; ?></span>
                        <span class="chart-card-title" title="<?php echo htmlspecialchars($chart['title']); ?>"><?php echo htmlspecialchars(mb_strlen($chart['title']) > 30 ? mb_substr($chart['title'], 0, 30) . '…' : $chart['title']); ?></span>
                        <span class="chart-card-badge chart-badge-<?php echo $chart['type']; ?>"><?php
                            $typeNames = ['radio' => '单选题', 'select' => '下拉题', 'checkbox' => '多选题', 'rating' => '评分题', 'matrix' => '矩阵题', 'sort' => '排序题'];
                            echo $typeNames[$chart['type']] ?? $chart['type'];
                        ?></span>
                    </div>
                    <div class="chart-card-toggle">
                        <span class="chart-card-count"><?php echo $chart['total']; ?> 份回答</span>
                        <span class="chart-collapse-icon">&#9660;</span>
                    </div>
                </div>
                <div class="chart-card-body">
                    <div class="chart-wrapper">
                        <canvas id="<?php echo $chart['id']; ?>" height="260"></canvas>
                    </div>
                    <?php if (!in_array($chart['type'], ['sort', 'matrix'])): ?>
                    <div class="chart-legend-table">
                        <table>
                            <thead>
                                <tr><th>选项</th><th style="width:60px;text-align:center;">数量</th><th style="width:80px;text-align:center;">占比</th></tr>
                            </thead>
                            <tbody>
                                <?php
                                $maxCount = max(1, max($chart['counts']));
                                foreach ($chart['fullLabels'] as $li => $lbl):
                                    $cnt = $chart['counts'][$li];
                                    $pct = $chart['total'] > 0 ? round($cnt / $chart['total'] * 100, 1) : 0;
                                ?>
                                <tr>
                                    <td>
                                        <span class="legend-dot" style="background:<?php echo $chart['colors'][$li]; ?>"></span>
                                        <?php echo htmlspecialchars($lbl); ?>
                                    </td>
                                    <td style="text-align:center;"><?php echo $cnt; ?></td>
                                    <td style="text-align:center;">
                                        <div class="legend-bar-wrap">
                                            <div class="legend-bar" style="width:<?php echo round($cnt / $maxCount * 100); ?>%;background:<?php echo $chart['colors'][$li]; ?>"></div>
                                        </div>
                                        <span class="legend-pct"><?php echo $pct; ?>%</span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <div class="chart-legend-table">
                        <table>
                            <thead>
                                <tr><th>维度</th><th style="width:80px;text-align:center;">平均分</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($chart['fullLabels'] as $li => $lbl):
                                    $avg = $chart['counts'][$li];
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($lbl); ?></td>
                                    <td style="text-align:center;">
                                        <span class="chart-avg-score" style="background:<?php echo $chart['colors'][$li]; ?>"><?php echo $avg; ?></span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script src="../script.js"></script>
<script>
// 可视化数据
<?php
$chartJsonOutput = json_encode($chartDataJsons, JSON_UNESCAPED_UNICODE);
echo "var chartDataList = $chartJsonOutput;\n";
?>

// 展开/收起图表卡片
window.toggleChartCard = function(cardId) {
    var card = document.getElementById(cardId);
    if (!card) return;
    card.classList.toggle('chart-collapsed');
    var canvas = card.querySelector('canvas');
    if (canvas && !card.classList.contains('chart-collapsed')) {
        var chartInst = Chart.getChart(canvas);
        if (chartInst) chartInst.resize();
    }
};

// 全局展开/收起
document.querySelectorAll('.chart-toggle-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
        var expand = this.getAttribute('data-expand') === '1';
        document.querySelectorAll('.chart-card').forEach(function(card) {
            if (expand) {
                card.classList.remove('chart-collapsed');
            } else {
                card.classList.add('chart-collapsed');
            }
        });
        if (expand) {
            setTimeout(function() {
                document.querySelectorAll('.chart-card:not(.chart-collapsed) canvas').forEach(function(c) {
                    var inst = Chart.getChart(c);
                    if (inst) inst.resize();
                });
            }, 100);
        }
    });
});

// 渲染图表
chartDataList.forEach(function(item) {
    var ctx = document.getElementById(item.id);
    if (!ctx) return;

    var isMulti = item.type === 'checkbox';
    var isAvg = item.type === 'sort' || item.type === 'matrix';
    var chartType = isAvg ? 'bar' : (isMulti ? 'bar' : 'doughnut');

    var config = {
        type: chartType,
        data: {
            labels: item.labels,
            datasets: [{
                data: item.counts,
                backgroundColor: item.colors,
                borderColor: item.colors,
                borderWidth: 1,
                borderRadius: isMulti ? 4 : 0,
                barThickness: isMulti ? 18 : undefined,
                maxBarThickness: isMulti ? 28 : undefined,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            indexAxis: isMulti ? 'y' : 'x',
            plugins: {
                legend: {
                    display: chartType === 'doughnut',
                    position: 'bottom',
                    labels: {
                        boxWidth: 10,
                        padding: 12,
                        font: { size: 11 },
                        generateLabels: function(chart) {
                            var data = chart.data;
                            return data.labels.map(function(l, i) {
                                var pct = data.datasets[0].data[i];
                                return {
                                    text: l + ' (' + pct + ')',
                                    fillStyle: item.colors[i],
                                    strokeStyle: item.colors[i],
                                    index: i
                                };
                            });
                        }
                    }
                },
                tooltip: {
                    callbacks: {
                        label: function(ctx) {
                            var val = ctx.raw;
                            if (isAvg) return '平均分: ' + val;
                            var sum = ctx.dataset.data.reduce(function(a,b) { return a + (typeof b === 'number' ? b : 0); }, 0);
                            var pct = sum > 0 ? Math.round(val / sum * 1000) / 10 : 0;
                            return ctx.label + ': ' + val + ' (' + pct + '%)';
                        }
                    }
                }
            },
            scales: chartType === 'doughnut' ? {} : {
                x: {
                    beginAtZero: true,
                    ticks: {
                        font: { size: 11 },
                        callback: isAvg ? function(v) { return v; } : function(v) { return v === Math.floor(v) ? v : ''; }
                    },
                    grid: { color: '#f5f5f5' }
                },
                y: {
                    ticks: { font: { size: 11 } },
                    grid: { display: false }
                }
            }
        },
        plugins: chartType === 'doughnut' ? [{ id: 'centerText', afterDraw: function(chart) {
            var total = item.total;
            if (!total) return;
            var ctx = chart.ctx;
            var centerX = (chart.chartArea.left + chart.chartArea.right) / 2;
            var centerY = (chart.chartArea.top + chart.chartArea.bottom) / 2;
            ctx.save();
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.font = 'bold 22px -apple-system,BlinkMacSystemFont,sans-serif';
            ctx.fillStyle = '#333';
            ctx.fillText(total, centerX, centerY - 6);
            ctx.font = '11px -apple-system,BlinkMacSystemFont,sans-serif';
            ctx.fillStyle = '#999';
            ctx.fillText('总回答', centerX, centerY + 14);
            ctx.restore();
        }}] : []
    };

    new Chart(ctx, config);
});
</script>

<?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/sidebar_close.php'; ?>
