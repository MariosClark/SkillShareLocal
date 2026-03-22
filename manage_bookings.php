<?php
// my_bookings.php - list user's bookings
ini_set('session.cookie_httponly', 1);
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ini_set('session.cookie_secure', 1);
session_start();
require 'db.php';

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'instructor') { header('Location: login.php'); exit; }
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$uid = intval($_SESSION['user_id']);
$errors = [];
$notice = '';

// optional session filter (only sessions belonging to this instructor)
$session_id = intval($_GET['session_id'] ?? 0);
$sessionTitle = '';
if ($session_id > 0) {
  $chk = $conn->prepare("SELECT title FROM sessions WHERE id = ? AND instructor_id = ? LIMIT 1");
  $chk->bind_param('ii', $session_id, $uid);
  $chk->execute();
  $chk->bind_result($sessionTitle);
  $chk->fetch();
  $chk->close();
  if ($sessionTitle === '') {
    $session_id = 0; // invalid filter
  }
}

// Handle actions: accept / decline
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $errors[] = 'Invalid CSRF token';
    } else {
        $action = $_POST['action'];
        $bid = intval($_POST['booking_id'] ?? 0);

        // load booking and ensure it belongs to one of this instructor's sessions
        $stmt = $conn->prepare("SELECT b.session_id, b.num_seats, b.status, s.max_attendees FROM bookings b JOIN sessions s ON s.id = b.session_id WHERE b.id = ? AND s.instructor_id = ? LIMIT 1");
        $stmt->bind_param('ii', $bid, $uid);
        $stmt->execute();
        $res = $stmt->get_result();
        $b = $res->fetch_assoc();
        $stmt->close();

        if (!$b) { $errors[] = 'Booking not found.'; }
        else {
            if ($action === 'accept') {
                // compute currently confirmed seats
                $stmt = $conn->prepare("SELECT COALESCE(SUM(num_seats),0) FROM bookings WHERE session_id = ? AND status = 'confirmed'");
                $stmt->bind_param('i', $b['session_id']);
                $stmt->execute();
                $stmt->bind_result($confirmed);
                $stmt->fetch();
                $stmt->close();
                $confirmed = intval($confirmed);
                $max = intval($b['max_attendees']);
                $available = ($max === 0) ? PHP_INT_MAX : ($max - $confirmed);

                if ($available < intval($b['num_seats'])) {
                    $errors[] = 'Not enough seats available to confirm this booking.';
                } else {
                    $up = $conn->prepare("UPDATE bookings SET status='confirmed' WHERE id = ? LIMIT 1");
                    $up->bind_param('i', $bid);
                    $up->execute();
                    $up->close();
                    $notice = 'Booking confirmed.';
                }
            } elseif ($action === 'decline') {
                $up = $conn->prepare("UPDATE bookings SET status='declined' WHERE id = ? LIMIT 1");
                $up->bind_param('i', $bid);
                $up->execute();
                $up->close();
                $notice = 'Booking declined.';
            }
        }
    }
}

$sql = "SELECT b.id, b.session_id, b.user_id, b.num_seats, b.status, b.created_at, s.title, u.username FROM bookings b JOIN sessions s ON s.id = b.session_id JOIN users u ON u.id = b.user_id WHERE s.instructor_id = ? AND b.status = 'pending'";
if ($session_id > 0) {
  $sql .= " AND b.session_id = ?";
  $stmt = $conn->prepare($sql . " ORDER BY b.created_at ASC");
  $stmt->bind_param('ii', $uid, $session_id);
} else {
  $stmt = $conn->prepare($sql . " ORDER BY b.created_at ASC");
  $stmt->bind_param('i', $uid);
}
$stmt->execute();
$res = $stmt->get_result();
$bookings = $res->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Manage Bookings</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet"></head><body>
<div class="container py-4">
  <a href="manage_sessions.php" class="btn btn-link mb-3">&larr; Back</a>
  <h4>Booking Requests<?php if($sessionTitle) echo ' — '.htmlspecialchars($sessionTitle); ?></h4>
  <?php if($notice): ?><div class="alert alert-success"><?=htmlspecialchars($notice)?></div><?php endif; ?>
  <?php if($errors): ?><div class="alert alert-danger"><ul><?php foreach($errors as $e) echo '<li>'.htmlspecialchars($e).'</li>';?></ul></div><?php endif; ?>

  <?php if(empty($bookings)): ?>
    <div class="card p-4">No pending bookings.</div>
  <?php else: foreach($bookings as $b): ?>
    <div class="card mb-3 p-3">
      <div class="d-flex justify-content-between">
        <div>
          <strong><?=htmlspecialchars($b['title'])?></strong> — <?=htmlspecialchars($b['username'])?> • Seats: <?=intval($b['num_seats'])?><br>
          <small class="text-muted"><?=htmlspecialchars($b['created_at'])?></small>
        </div>
        <div class="text-end">
          <form method="post" class="d-inline">
            <input type="hidden" name="csrf_token" value="<?=htmlspecialchars($_SESSION['csrf_token'])?>">
            <input type="hidden" name="booking_id" value="<?=intval($b['id'])?>">
            <input type="hidden" name="action" value="accept">
            <button class="btn btn-sm btn-success" type="submit">Accept</button>
          </form>
          <form method="post" class="d-inline">
            <input type="hidden" name="csrf_token" value="<?=htmlspecialchars($_SESSION['csrf_token'])?>">
            <input type="hidden" name="booking_id" value="<?=intval($b['id'])?>">
            <input type="hidden" name="action" value="decline">
            <button class="btn btn-sm btn-danger" type="submit">Decline</button>
          </form>
        </div>
      </div>
    </div>
  <?php endforeach; endif; ?>
</div>
</body></html>