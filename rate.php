<?php
ini_set('session.cookie_httponly', 1);
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ini_set('session.cookie_secure', 1);
session_start();
require 'db.php';

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'learner') { header('Location: login.php'); exit; }

$session_id = intval($_GET['session_id'] ?? $_POST['session_id'] ?? 0);
$error = '';
$success = '';

// confirm the user had a confirmed booking and session is completed
$chk = $conn->prepare("SELECT s.instructor_id, s.status FROM sessions s JOIN bookings b ON b.session_id = s.id WHERE s.id = ? AND b.user_id = ? AND b.status = 'confirmed' LIMIT 1");
$uid = intval($_SESSION['user_id']);
$chk->bind_param('ii', $session_id, $uid);
$chk->execute();
$chk->bind_result($instructor_id, $sstatus);
$valid = $chk->fetch();
$chk->close();

if (!$valid || $sstatus !== 'completed') { header('Location: session.php?id=' . $session_id); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        $error = 'Invalid CSRF token';
    } else {
        $rating = intval($_POST['rating'] ?? 0);
        $comment = trim($_POST['comment'] ?? '');
        if ($rating < 1 || $rating > 5) $error = 'Invalid rating';
        else {
            $ins = $conn->prepare("INSERT INTO ratings (session_id, user_id, instructor_id, rating, comment) VALUES (?, ?, ?, ?, ?)");
            $ins->bind_param('iiiis', $session_id, $uid, $instructor_id, $rating, $comment);
            if ($ins->execute()) {
                $success = 'Thanks for your feedback.';
            } else {
                $error = 'Failed to save rating.';
            }
            $ins->close();
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Rate Session</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container py-4">
  <a href="session.php?id=<?=intval($session_id)?>" class="btn btn-link">&larr; Back</a>
  <div class="card p-4">
    <h4>Rate session</h4>
    <?php if($error): ?><div class="alert alert-danger"><?=htmlspecialchars($error)?></div><?php endif; ?>
    <?php if($success): ?><div class="alert alert-success"><?=htmlspecialchars($success)?></div><?php endif; ?>
    <?php if(!$success): ?>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?=htmlspecialchars($_SESSION['csrf_token'] ?? '')?>">
      <input type="hidden" name="session_id" value="<?=intval($session_id)?>">
      <div class="mb-3">
        <label class="form-label">Rating (1-5)</label>
        <input type="number" name="rating" min="1" max="5" class="form-control" required>
      </div>
      <div class="mb-3">
        <label class="form-label">Comment (optional)</label>
        <textarea name="comment" class="form-control" rows="4"></textarea>
      </div>
      <div class="d-grid"><button class="btn btn-primary">Submit</button></div>
    </form>
    <?php endif; ?>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
