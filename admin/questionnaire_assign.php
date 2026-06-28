<?php
require_once __DIR__ . '/config.php';
requireAdmin();

$qnrId = isset($_GET['questionnaire_id']) ? (int)$_GET['questionnaire_id'] : 0;
$qnr = $qnrId > 0 ? getQuestionnaireById($pdo, $qnrId) : null;
if (!$qnr) {
    header('Location: questionnaires.php');
    exit;
}

// 批量分配
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_users'])) {
    csrfCheck();
    $userIds = $_POST['user_ids'] ?? [];
    if (!empty($userIds)) {
        foreach ($userIds as $uid) {
            assignQuestionnaire($pdo, $qnrId, (int)$uid);
        }
    }
    header('Location: questionnaire_assign.php?questionnaire_id=' . $qnrId . '&assigned=1');
    exit;
}

// 取消分配
if (isset($_GET['unassign'])) {
    unassignQuestionnaire($pdo, $qnrId, (int)$_GET['unassign']);
    header('Location: questionnaire_assign.php?questionnaire_id=' . $qnrId);
    exit;
}

// 批量取消
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['unassign_users'])) {
    csrfCheck();
    $userIds = $_POST['user_ids'] ?? [];
    if (!empty($userIds)) {
        foreach ($userIds as $uid) {
            unassignQuestionnaire($pdo, $qnrId, (int)$uid);
        }
    }
    header('Location: questionnaire_assign.php?questionnaire_id=' . $qnrId);
    exit;
}

$assigned = isset($_GET['assigned']);
$allUsers = getSiteUsers($pdo);
$assignments = getAssignmentsByQuestionnaire($pdo, $qnrId);
$assignedUserIds = array_column($assignments, 'user_id');

// 未分配的用户
$unassignedUsers = array_filter($allUsers, function ($u) use ($assignedUserIds) {
    return !in_array((int)$u['id'], $assignedUserIds);
});

// 统计
$totalAssigned = count($assignments);
$completedCount = count(array_filter($assignments, fn($a) => $a['status'] === 'completed'));

$pageTitle = '问卷分配';
$pageSubtitle = htmlspecialchars($qnr['title']) . ' · 已分配 ' . $totalAssigned . ' 人（完成 ' . $completedCount . ' 人）';
$currentPage = 'questionnaires';
require __DIR__ . '/sidebar.php';
?>

<?php if ($assigned): ?>
    <div class="success-msg">✅ 用户已成功分配</div>
<?php endif; ?>

<div style="margin-bottom:16px;">
    <a href="questionnaires.php" class="action-link" style="display:inline-flex;align-items:center;gap:4px;">← 返回问卷列表</a>
</div>

<div class="dashboard-grid">
    <!-- 左侧：已分配用户 -->
    <div class="dashboard-col-left">
        <div class="dashboard-card">
            <div class="card-header">
                <h3>已分配用户 <span class="badge"><?php echo $totalAssigned; ?> 人</span></h3>
            </div>
            <div class="card-body" style="padding:0;">
                <?php if (empty($assignments)): ?>
                    <div class="empty-text">暂无已分配用户</div>
                <?php else: ?>
                    <form method="post" id="unassignForm" onsubmit="return confirm('确定取消所选用户的分配？');">
                        <?php echo csrfField(); ?>
                        <input type="hidden" name="unassign_users" value="1">
                        <div class="table-wrap" style="border-radius:0;box-shadow:none;">
                            <table>
                                <thead>
                                    <tr>
                                        <th style="width:40px;"><input type="checkbox" onclick="var cbs=document.querySelectorAll('#unassignForm .user-cb');for(var i=0;i<cbs.length;i++)cbs[i].checked=this.checked;"></th>
                                        <th>用户名</th>
                                        <th style="width:80px;">状态</th>
                                        <th style="width:140px;">分配时间</th>
                                        <th style="width:140px;">完成时间</th>
                                        <th style="width:60px;">操作</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($assignments as $a): ?>
                                        <tr>
                                            <td><input type="checkbox" name="user_ids[]" value="<?php echo $a['user_id']; ?>" class="user-cb"></td>
                                            <td><strong><?php echo htmlspecialchars($a['username']); ?></strong></td>
                                            <td>
                                                <?php if ($a['status'] === 'completed'): ?>
                                                    <span class="tag tag-green">已完成</span>
                                                <?php else: ?>
                                                    <span class="tag tag-gray">待完成</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo substr($a['assigned_at'], 0, 16); ?></td>
                                            <td><?php echo $a['completed_at'] ? substr($a['completed_at'], 0, 16) : '-'; ?></td>
                                            <td>
                                                <a href="?questionnaire_id=<?php echo $qnrId; ?>&unassign=<?php echo $a['user_id']; ?>" class="btn-del" style="font-size:12px;padding:3px 8px;" onclick="return confirm('确定取消分配？');">
                                                    取消
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div style="padding:12px 20px;">
                            <button type="submit" class="action-link" style="background:#fce4e4;color:#c62828;border:none;cursor:pointer;">批量取消分配</button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- 右侧：可分配用户 -->
    <div class="dashboard-col-right">
        <div class="dashboard-card">
            <div class="card-header">
                <h3>可分配用户 <span class="badge"><?php echo count($unassignedUsers); ?> 人</span></h3>
            </div>
            <div class="card-body" style="padding:0;">
                <?php if (empty($unassignedUsers)): ?>
                    <div class="empty-text">所有用户已分配</div>
                <?php else: ?>
                    <form method="post" id="assignForm" onsubmit="return confirm('确定分配问卷给所选用户？');">
                        <?php echo csrfField(); ?>
                        <input type="hidden" name="assign_users" value="1">
                        <div class="table-wrap" style="border-radius:0;box-shadow:none;">
                            <table>
                                <thead>
                                    <tr>
                                        <th style="width:40px;"><input type="checkbox" onclick="var cbs=document.querySelectorAll('#assignForm .user-cb');for(var i=0;i<cbs.length;i++)cbs[i].checked=this.checked;"></th>
                                        <th>用户名</th>
                                        <th style="width:120px;">注册时间</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($unassignedUsers as $u): ?>
                                        <tr>
                                            <td><input type="checkbox" name="user_ids[]" value="<?php echo $u['id']; ?>" class="user-cb"></td>
                                            <td><strong><?php echo htmlspecialchars($u['username']); ?></strong></td>
                                            <td><?php echo substr($u['created_at'], 0, 10); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div style="padding:12px 20px;">
                            <button type="submit" class="submit-btn" style="padding:10px 20px;font-size:14px;">分配选中用户</button>
                            <span style="margin-left:12px;font-size:12px;color:#888;">分配后用户登录即可看到该问卷</span>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/sidebar_close.php'; ?>
