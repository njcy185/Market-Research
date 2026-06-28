<?php
require_once __DIR__ . '/config.php';
requireAdmin();

// 关注点统计
$ratingStmt = $pdo->query('SELECT rating, COUNT(*) AS count FROM survey_responses GROUP BY rating ORDER BY count DESC');
$ratingData = $ratingStmt->fetchAll();

// 预算统计
$budgetStmt = $pdo->query('SELECT budget, COUNT(*) AS count FROM survey_responses GROUP BY budget ORDER BY count DESC');
$budgetData = $budgetStmt->fetchAll();

// 每日提交量（近30天）
$dailyStmt = $pdo->query("SELECT DATE(created_at) AS d, COUNT(*) AS cnt FROM survey_responses WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY DATE(created_at) ORDER BY d ASC");
$dailyData = $dailyStmt->fetchAll();

$ratingLabels = json_encode(array_map(fn($r) => $r['rating'] ?: '未选择', $ratingData));
$ratingCounts = json_encode(array_map(fn($r) => (int)$r['count'], $ratingData));

$budgetLabels = json_encode(array_map(fn($r) => $r['budget'] ?: '未选择', $budgetData));
$budgetCounts = json_encode(array_map(fn($r) => (int)$r['count'], $budgetData));

$dailyLabels = json_encode(array_map(fn($r) => $r['d'], $dailyData));
$dailyCounts = json_encode(array_map(fn($r) => (int)$r['cnt'], $dailyData));

$pageTitle = '图表统计';
$pageSubtitle = '数据可视化分析';
$currentPage = 'charts';
require __DIR__ . '/sidebar.php';
?>

<div class="dashboard-grid">
    <div class="dashboard-col-left">
        <div class="dashboard-card">
            <div class="card-header"><h3>📊 关注点分布</h3></div>
            <div class="card-body">
                <canvas id="ratingChart" height="300"></canvas>
            </div>
        </div>
    </div>
    <div class="dashboard-col-right">
        <div class="dashboard-card">
            <div class="card-header"><h3>💰 预算分布</h3></div>
            <div class="card-body">
                <canvas id="budgetChart" height="300"></canvas>
            </div>
        </div>
    </div>
</div>

<div class="dashboard-card" style="margin-top:20px;">
    <div class="card-header"><h3>📈 近30天提交趋势</h3></div>
    <div class="card-body">
        <canvas id="dailyChart" height="300"></canvas>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
const colors = ['#1a73e8','#34a853','#ea4335','#fbbc04','#ab47bc','#00acc1','#ff7043','#8d6e63'];

new Chart(document.getElementById('ratingChart'), {
    type: 'doughnut',
    data: {
        labels: <?php echo $ratingLabels; ?>,
        datasets: [{
            data: <?php echo $ratingCounts; ?>,
            backgroundColor: colors,
            borderWidth: 2,
            borderColor: '#fff',
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { position: 'bottom', labels: { padding: 16, font: { size: 12 } } } }
    }
});

new Chart(document.getElementById('budgetChart'), {
    type: 'doughnut',
    data: {
        labels: <?php echo $budgetLabels; ?>,
        datasets: [{
            data: <?php echo $budgetCounts; ?>,
            backgroundColor: colors,
            borderWidth: 2,
            borderColor: '#fff',
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { position: 'bottom', labels: { padding: 16, font: { size: 12 } } } }
    }
});

new Chart(document.getElementById('dailyChart'), {
    type: 'line',
    data: {
        labels: <?php echo $dailyLabels; ?>,
        datasets: [{
            label: '提交数量',
            data: <?php echo $dailyCounts; ?>,
            borderColor: '#1a73e8',
            backgroundColor: 'rgba(26,115,232,0.08)',
            fill: true,
            tension: 0.3,
            pointRadius: 3,
            pointHoverRadius: 6,
            borderWidth: 2,
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            x: { grid: { display: false }, ticks: { maxTicksLimit: 10, font: { size: 11 } } },
            y: { beginAtZero: true, ticks: { stepSize: 1, font: { size: 11 } }, grid: { color: '#f0f0f0' } }
        }
    }
});
</script>

<?php require __DIR__ . '/sidebar_close.php'; ?>
