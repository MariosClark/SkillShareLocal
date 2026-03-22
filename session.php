<?php
ini_set('session.cookie_httponly', 1);
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ini_set('session.cookie_secure', 1);
session_start();
require 'db.php';

// ensure CSRF token for booking form
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$id = intval($_GET['id'] ?? 0);
if ($id <= 0) { header('Location: index.php'); exit; }

// if this session date passed, mark completed
$now = date('Y-m-d H:i:s');
$upd = $conn->prepare("UPDATE sessions SET status='completed' WHERE id = ? AND status != 'completed' AND start_datetime IS NOT NULL AND start_datetime < ?");
$upd->bind_param('is', $id, $now);
$upd->execute();
$upd->close();

// load session with instructor and booked seats
$sql = "SELECT s.*, u.username AS instructor, c.name AS category,
        COALESCE(SUM(b.num_seats),0) AS booked
    FROM sessions s
    JOIN users u ON u.id = s.instructor_id
    JOIN categories c ON c.id = s.category_id
    LEFT JOIN bookings b ON b.session_id = s.id
    WHERE s.id = ?
    GROUP BY s.id, u.username, c.name";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header('Location: index.php');
    exit;
}

$session = $result->fetch_assoc();
$stmt->close();

// fetch average rating
$rt = $conn->prepare("SELECT AVG(rating) AS avg_rating, COUNT(*) AS cnt FROM ratings WHERE session_id = ?");
$rt->bind_param('i', $id);
$rt->execute();
$rres = $rt->get_result();
$ratingInfo = $rres->fetch_assoc();
$rt->close();

// determine if current learner can rate (must be learner, session completed, and have confirmed booking)
$canRate = false;
if (!empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'learner' && $session['status'] === 'completed') {
  $chk = $conn->prepare("SELECT COUNT(*) FROM bookings WHERE session_id = ? AND user_id = ? AND status = 'confirmed'");
  $chk->bind_param('ii', $id, $_SESSION['user_id']);
  $chk->execute();
  $chk->bind_result($c);
  $chk->fetch();
  $chk->close();
  $canRate = intval($c) > 0;
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=htmlspecialchars($session['title'])?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container py-4">
  <a class="btn btn-link mb-3" href="index.php">&larr; Back to listings</a>

  <div class="row">
    <div class="col-md-8">
      <div class="card mb-3">
        <div class="card-body">
          <h1 class="h4 mb-2"><?=htmlspecialchars($session['title'])?></h1>
          <div class="small text-muted mb-3"><?=htmlspecialchars($session['category'])?> • Instructor: <?=htmlspecialchars($session['instructor'])?></div>
          <?php if(!empty($session['photo_path'])): ?>
            <img src="<?=htmlspecialchars($session['photo_path'])?>" class="img-fluid mb-3" alt="<?=htmlspecialchars($session['title'])?>">
          <?php endif; ?>
          <p><?=nl2br(htmlspecialchars($session['description']))?></p>
          <?php if(!empty($session['sustainability_impact'])): ?>
            <p><strong>Sustainability impact:</strong> <?=htmlspecialchars($session['sustainability_impact'])?></p>
          <?php endif; ?>
          <p><strong>When:</strong> <?= $session['start_datetime'] ? htmlspecialchars(date('F j, Y, g:i a', strtotime($session['start_datetime']))) : 'TBD' ?></p>
          <p><strong>Location:</strong> <?=htmlspecialchars($session['location_or_link'] ?? 'TBD')?></p>
        </div>
      </div>
    </div>

    <div class="col-md-4">
      <div class="card p-3 mb-3">
        <p class="mb-1"><strong><?= $session['is_free'] ? 'Free' : htmlspecialchars($session['currency'] ?? 'USD').' '.number_format($session['fee'],2) ?></strong></p>

        <?php
          $seats_left = (is_null($session['max_attendees']) || intval($session['max_attendees'])===0) ? null : (intval($session['max_attendees']) - intval($session['booked']));
        ?>
        <?php if (is_null($seats_left)): ?>
          <p class="mb-1">Capacity: Unlimited</p>
        <?php else: ?>
          <p class="mb-1">Seats left: <?= max(0,$seats_left) ?> / <?= intval($session['max_attendees']) ?></p>
        <?php endif; ?>

        <p class="mb-1">Duration: <?= intval($session['duration_minutes']) ?> minutes</p>

        <?php
          $statusLabel = ($session['status'] === 'completed') ? 'Completed' : (($session['published'] || $session['status']==='published') ? 'Active' : ucfirst($session['status']));
        ?>
        <p class="mb-2">Status: <span class="badge bg-secondary"><?=htmlspecialchars($statusLabel)?></span></p>

        <?php if(!empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'learner'): ?>
          <?php if ($statusLabel === 'Active' && (is_null($seats_left) || $seats_left > 0)): ?>
            <form method="post" action="booking.php" class="mt-2">
              <input type="hidden" name="csrf_token" value="<?=htmlspecialchars($_SESSION['csrf_token'] ?? '')?>">
              <input type="hidden" name="session_id" value="<?=intval($session['id'])?>">
              <div class="mb-2">
                <label class="form-label small">Seats</label>
                <input name="num_seats" type="number" min="1" value="1" class="form-control" <?= is_null($seats_left) ? '' : 'max="'.max(1,$seats_left).'"' ?> required>
              </div>
              <button class="btn btn-primary w-100">Reserve spot</button>
            </form>
          <?php elseif ($statusLabel !== 'Active'): ?>
            <div class="alert alert-secondary small mb-0">Bookings closed for this session.</div>
          <?php else: ?>
            <div class="alert alert-danger small mb-0">No seats available.</div>
          <?php endif; ?>
        <?php elseif(!empty($_SESSION['user_id'])): ?>
          <div class="alert alert-info small">Only learners can book sessions.</div>
        <?php else: ?>
          <a href="login.php" class="btn btn-primary w-100">Sign in to book</a>
        <?php endif; ?>

      </div>

      <div class="card p-3">
        <h6 class="mb-2">Instructor</h6>
        <p class="mb-1"><?=htmlspecialchars($session['instructor'])?></p>
        <?php if(!empty($ratingInfo) && intval($ratingInfo['cnt'])>0): ?>
          <p class="mb-1"><strong>Rating:</strong> <?=number_format(floatval($ratingInfo['avg_rating']),1)?> / 5 (<?=intval($ratingInfo['cnt'])?>)</p>
        <?php else: ?>
          <p class="mb-1 small text-muted">No ratings yet</p>
        <?php endif; ?>
        <?php if($canRate): ?>
          <a href="rate.php?session_id=<?=intval($id)?>" class="btn btn-outline-primary btn-sm mt-2">Rate this session</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>