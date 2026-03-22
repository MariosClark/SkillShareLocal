<?php
ini_set('session.cookie_httponly', 1);
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ini_set('session.cookie_secure', 1);
session_start();
require 'db.php';

// ensure admin role
if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') { header('Location: login.php'); exit; }
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$err = '';
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && isset($_POST['user_id'])) {
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $err = 'Invalid CSRF';
    } else {
        $uid = intval($_POST['user_id']);
        if ($_POST['action'] === 'suspend') {
            $stmt = $conn->prepare("UPDATE users SET suspended = 1 WHERE id = ? LIMIT 1");
            $stmt->bind_param('i', $uid);
            $stmt->execute();
            $stmt->close();
            $notice = 'User suspended.';
        } elseif ($_POST['action'] === 'unsuspend') {
            $stmt = $conn->prepare("UPDATE users SET suspended = 0 WHERE id = ? LIMIT 1");
            $stmt->bind_param('i', $uid);
            $stmt->execute();
            $stmt->close();
            $notice = 'User unsuspended.';
        }
    }
}

// stats
$stats = [];
$r = $conn->query("SELECT COUNT(*) AS cnt FROM sessions")->fetch_assoc(); $stats['sessions_total'] = intval($r['cnt']);
$r = $conn->query("SELECT COUNT(*) AS cnt FROM sessions WHERE status='completed'")->fetch_assoc(); $stats['sessions_completed'] = intval($r['cnt']);
$r = $conn->query("SELECT COUNT(DISTINCT user_id) AS cnt FROM bookings WHERE status='confirmed'")->fetch_assoc(); $stats['learners_trained'] = intval($r['cnt']);
$r = $conn->query("SELECT COUNT(*) AS cnt FROM users")->fetch_assoc(); $stats['users'] = intval($r['cnt']);
$r = $conn->query("SELECT COALESCE(SUM(CAST(sustainability_impact AS DECIMAL(10,2))),0) AS total_impact FROM sessions WHERE status='completed'")->fetch_assoc(); $stats['total_impact'] = $r ? $r['total_impact'] : 0;

// users
$users = [];
$res = $conn->query("SELECT id, username, role, suspended, created_at FROM users ORDER BY created_at DESC");
while ($u = $res->fetch_assoc()) $users[] = $u;

// last 12 months labels
$months = [];
for ($i = 11; $i >= 0; $i--) { $months[] = date('Y-m', strtotime("-$i months")); }

// sessions per month
$sessions_data = [];
$stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM sessions WHERE DATE_FORMAT(start_datetime,'%Y-%m') = ?");
foreach ($months as $m) {
    $stmt->bind_param('s', $m);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res->fetch_assoc();
    $sessions_data[] = $row ? intval($row['cnt']) : 0;
}
$stmt->close();

// learners trained per month
$learners_data = [];
$stmt = $conn->prepare("SELECT COUNT(DISTINCT user_id) AS cnt FROM bookings WHERE status='confirmed' AND DATE_FORMAT(created_at,'%Y-%m') = ?");
foreach ($months as $m) {
    $stmt->bind_param('s', $m);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res->fetch_assoc();
    $learners_data[] = $row ? intval($row['cnt']) : 0;
}
$stmt->close();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Admin Dashboard</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand bg-white shadow-sm mb-4">
  <div class="container">
    <a class="navbar-brand" href="index.php">SkillShareLocal</a>
    <div>
      <?php if(!empty($_SESSION['user_id'])): ?>
        <span class="me-2">Hi <?=htmlspecialchars($_SESSION['username'])?> (<?=htmlspecialchars($_SESSION['role'] ?? '')?>)</span>
        <?php if( ($_SESSION['role'] ?? '') === 'instructor' ): ?>
          <a class="btn btn-sm btn-outline-secondary" href="manage_sessions.php">Manage</a>
        <?php endif; ?>
        <a class="btn btn-sm btn-outline-danger" href="logout.php">Logout</a>
      <?php else: ?>
        <a class="btn btn-sm btn-outline-primary" href="login.php">Sign in</a>
      <?php endif; ?>
    </div>
  </div>
</nav>
<div class="container py-4">
  <h4>Admin Dashboard</h4>
  <?php if($notice): ?><div class="alert alert-success"><?=htmlspecialchars($notice)?></div><?php endif; ?>
  <?php if($err): ?><div class="alert alert-danger"><?=htmlspecialchars($err)?></div><?php endif; ?>

  <div class="row g-3 mb-3">
    <div class="col-md-3"><div class="card p-3">Sessions total: <?=intval($stats['sessions_total'])?></div></div>
    <div class="col-md-3"><div class="card p-3">Completed: <?=intval($stats['sessions_completed'])?></div></div>
    <div class="col-md-3"><div class="card p-3">Learners trained: <?=intval($stats['learners_trained'])?></div></div>
    <div class="col-md-3"><div class="card p-3">Users: <?=intval($stats['users'])?></div></div>
  </div>

  <div class="row">
    <div class="col-md-8">
      <div class="card p-3 mb-3">
        <canvas id="sessionsChart" height="120"></canvas>
      </div>
      <div class="card p-3 mb-3">
        <canvas id="learnersChart" height="120"></canvas>
      </div>

      <div class="card p-3 mb-3">
        <h6>Users</h6>
        <table class="table table-sm">
          <thead><tr><th>Username</th><th>Role</th><th>Suspended</th><th>Action</th></tr></thead>
          <tbody>
          <?php foreach($users as $u): ?>
            <tr>
              <td><?=htmlspecialchars($u['username'])?></td>
              <td><?=htmlspecialchars($u['role'])?></td>
              <td><?= $u['suspended'] ? 'Yes' : 'No' ?></td>
              <td>
                <form method="post" class="d-inline">
                  <input type="hidden" name="csrf_token" value="<?=htmlspecialchars($_SESSION['csrf_token'])?>">
                  <input type="hidden" name="user_id" value="<?=intval($u['id'])?>">
                  <?php if(!$u['suspended']): ?>
                    <button name="action" value="suspend" class="btn btn-sm btn-warning">Suspend</button>
                  <?php else: ?>
                    <button name="action" value="unsuspend" class="btn btn-sm btn-success">Unsuspend</button>
                  <?php endif; ?>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <div class="col-md-4">
      <div class="card p-3">
        <h6>Estimated impact</h6>
        <p>Total impact (completed): <?=htmlspecialchars(number_format((float)$stats['total_impact'],2))?></p>
      </div>
    </div>
  </div>

</div>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const months = <?= json_encode($months) ?>;
const sessionsData = <?= json_encode($sessions_data) ?>;
const learnersData = <?= json_encode($learners_data) ?>;

new Chart(document.getElementById('sessionsChart'), {
    type: 'bar',
    data: { labels: months, datasets: [{ label: 'Sessions', backgroundColor: '#4f46e5', data: sessionsData }] },
    options: { responsive: true, maintainAspectRatio: false }
});

new Chart(document.getElementById('learnersChart'), {
    type: 'line',
    data: { labels: months, datasets: [{ label: 'Learners trained', backgroundColor: '#06b6d4', borderColor: '#06b6d4', fill: false, data: learnersData }] },
    options: { responsive: true, maintainAspectRatio: false }
});
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>