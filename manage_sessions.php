<?php
// Instructor: list, paginate, toggle publish
ini_set('session.cookie_httponly', 1);
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ini_set('session.cookie_secure', 1);
session_start();
require 'db.php';

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'instructor') {
    header('Location: login.php'); exit;
}

// CSRF token
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$uid = intval($_SESSION['user_id']);
$errors = [];
$notice = '';

// mark this instructor's past sessions as completed
$now = date('Y-m-d H:i:s');
$upd = $conn->prepare("UPDATE sessions SET status='completed' WHERE instructor_id = ? AND status != 'completed' AND start_datetime IS NOT NULL AND start_datetime < ?");
$upd->bind_param('is', $uid, $now);
$upd->execute();
$upd->close();

// handle publish toggle
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle') {
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $errors[] = 'Invalid CSRF token';
    } else {
        $sid = intval($_POST['id'] ?? 0);
        // ensure ownership
        $stmt = $conn->prepare("SELECT published FROM sessions WHERE id = ? AND instructor_id = ? LIMIT 1");
        $stmt->bind_param('ii', $sid, $uid);
        $stmt->execute();
        $stmt->bind_result($cur);
        if ($stmt->fetch()) {
            $stmt->close();
            $new = $cur ? 0 : 1;
            $up = $conn->prepare("UPDATE sessions SET published = ?, status = ? WHERE id = ? AND instructor_id = ? LIMIT 1");
            $status = $new ? 'published' : 'draft';
            $up->bind_param('issi', $new, $status, $sid, $uid);
            $up->execute();
            $up->close();
            $notice = 'Publish status updated.';
        } else {
            $stmt->close();
            $errors[] = 'Session not found or not yours.';
        }
    }
}

// pagination
$perPage = 8;
$page = max(1, intval($_GET['p'] ?? 1));
$offset = ($page - 1) * $perPage;

// count
$stmt = $conn->prepare("SELECT COUNT(*) FROM sessions WHERE instructor_id = ?");
$stmt->bind_param('i', $uid);
$stmt->execute();
$stmt->bind_result($total);
$stmt->fetch();
$stmt->close();

$totalPages = max(1, ceil($total / $perPage));

// load sessions with seats left
$sql = "SELECT s.id, s.title, s.start_datetime, s.status, s.published, s.max_attendees, s.photo_path,
        (s.max_attendees - COALESCE(SUM(b.num_seats),0)) AS seats_left
        FROM sessions s
        LEFT JOIN bookings b ON b.session_id = s.id AND b.status = 'confirmed'
        WHERE s.instructor_id = ?
        GROUP BY s.id
        ORDER BY s.start_datetime IS NULL, s.start_datetime DESC
        LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param('iii', $uid, $perPage, $offset);
$stmt->execute();
$res = $stmt->get_result();
$sessions = $res->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Manage Sessions — SkillShareLocal</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<style> .card{border-radius:12px;box-shadow:0 8px 30px rgba(20,30,50,.06);} .thumb{width:84px;height:56px;object-fit:cover;border-radius:6px;} </style>
</head>
<body class="bg-light">
<div class="container py-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h4>My Sessions</h4>
    <div>
      <a class="btn btn-outline-secondary me-2" href="index.php">← Back</a>
      <a class="btn btn-primary" href="create_session.php">Create new</a>
    </div>
  </div>

  <?php if($notice): ?><div class="alert alert-success"><?=htmlspecialchars($notice)?></div><?php endif; ?>
  <?php if($errors): ?><div class="alert alert-danger"><ul class="mb-0"><?php foreach($errors as $e) echo '<li>'.htmlspecialchars($e).'</li>';?></ul></div><?php endif; ?>

  <?php if(empty($sessions)): ?>
    <div class="card p-4 text-center">No sessions yet.</div>
  <?php else: ?>
    <?php foreach($sessions as $s): ?>
      <div class="card mb-3 p-3">
        <div class="row align-items-center g-3">
          <div class="col-auto">
            <?php if(!empty($s['photo_path'])): ?>
              <img src="<?=htmlspecialchars($s['photo_path'])?>" class="thumb" alt="">
            <?php else: ?>
              <div class="thumb bg-secondary text-white d-flex align-items-center justify-content-center">No image</div>
            <?php endif; ?>
          </div>
          <div class="col">
            <h5 class="mb-1"><?=htmlspecialchars($s['title'])?></h5>
            <div class="small text-muted">
              <?= $s['start_datetime'] ? htmlspecialchars($s['start_datetime']) : 'No start date' ?> • Status: <?=htmlspecialchars($s['status'])?>
              <?php if($s['max_attendees']>0): ?> • Seats left: <?=intval($s['seats_left'])?>/<?=(int)$s['max_attendees']?><?php endif; ?>
            </div>
          </div>
          <div class="col-auto text-end">
            <a class="btn btn-sm btn-outline-primary" href="edit_session.php?id=<?=intval($s['id'])?>">Edit</a>
            <a class="btn btn-sm btn-outline-secondary" href="manage_bookings.php?session_id=<?=intval($s['id'])?>">Bookings</a>

            <form method="post" class="d-inline" onsubmit="return confirm('Toggle publish status?');">
              <input type="hidden" name="csrf_token" value="<?=htmlspecialchars($_SESSION['csrf_token'])?>">
              <input type="hidden" name="action" value="toggle">
              <input type="hidden" name="id" value="<?=intval($s['id'])?>">
              <button class="btn btn-sm <?= $s['published'] ? 'btn-warning' : 'btn-success' ?>" type="submit">
                <?= $s['published'] ? 'Unpublish' : 'Publish' ?>
              </button>
            </form>

            <form method="post" action="delete_session.php" class="d-inline" onsubmit="return confirm('Delete this session? This cannot be undone.');">
              <input type="hidden" name="csrf_token" value="<?=htmlspecialchars($_SESSION['csrf_token'])?>">
              <input type="hidden" name="id" value="<?=intval($s['id'])?>">
              <button class="btn btn-sm btn-danger" type="submit">Delete</button>
            </form>
          </div>
        </div>
      </div>
    <?php endforeach; ?>

    <nav>
      <ul class="pagination">
        <?php for($i=1;$i<=$totalPages;$i++): ?>
          <li class="page-item <?= $i== $page ? 'active' : '' ?>">
            <a class="page-link" href="?p=<?=$i?>"><?=$i?></a>
          </li>
        <?php endfor; ?>
      </ul>
    </nav>
  <?php endif; ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>