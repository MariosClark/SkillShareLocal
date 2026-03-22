<?php
// Instructor: edit an existing session (prefill)
ini_set('session.cookie_httponly', 1);
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ini_set('session.cookie_secure', 1);
session_start();
require 'db.php';

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'instructor') {
    header('Location: login.php'); exit;
}
if (empty($_GET['id']) && empty($_POST['id'])) { header('Location: manage_sessions.php'); exit; }
$id = intval($_GET['id'] ?? $_POST['id']);
$uid = intval($_SESSION['user_id']);

if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$errors = [];
$success = '';

// load existing
$stmt = $conn->prepare("SELECT * FROM sessions WHERE id = ? AND instructor_id = ? LIMIT 1");
$stmt->bind_param('ii', $id, $uid);
$stmt->execute();
$res = $stmt->get_result();
$session = $res->fetch_assoc();
$stmt->close();

if (!$session) { header('Location: manage_sessions.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $errors[] = 'Invalid CSRF token';
    } else {
        // collect fields (same names as create)
        $title = trim($_POST['title'] ?? '');
        $category_id = intval($_POST['category_id'] ?? 0);
        $description = trim($_POST['description'] ?? '');
        $duration = intval($_POST['duration'] ?? 0);
        $is_free = isset($_POST['is_free']) ? 1 : 0;
        $fee = $is_free ? 0.00 : floatval($_POST['fee'] ?? 0);
        $location_or_link = trim($_POST['location_or_link'] ?? '');
        $sustainability_impact = trim($_POST['sustainability_impact'] ?? '');
        $start_raw = trim($_POST['start_datetime'] ?? '');
        $start_datetime = $start_raw ? date('Y-m-d H:i:s', strtotime($start_raw)) : null;
        $max_attendees = intval($_POST['max_attendees'] ?? 0);
        $status = ($_POST['status'] ?? 'draft') === 'published' ? 'published' : 'draft';
        // if start date is in the past, force completed and avoid publishing
        if ($start_datetime && strtotime($start_datetime) < time()) {
            $status = 'completed';
            $published = 0;
        } else {
            $published = ($status === 'published') ? 1 : 0;
        }
        $currency = strtoupper(trim($_POST['currency'] ?? $session['currency'] ?? 'USD'));
        if ($currency === '') $currency = 'USD';

        if ($title === '') $errors[] = 'Title is required';
        if ($category_id <= 0) $errors[] = 'Please choose a category';
        if ($description === '') $errors[] = 'Description is required';
        if ($duration <= 0) $errors[] = 'Duration must be positive';
        if ($max_attendees < 0) $errors[] = 'Max attendees must be >= 0';

        // photo replace optional
        $photo_path = $session['photo_path'];
        if (!empty($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
            $f = $_FILES['photo'];
            if ($f['error'] !== UPLOAD_ERR_OK) $errors[] = 'File upload error';
            else {
                $allowed = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = finfo_file($finfo, $f['tmp_name']);
                finfo_close($finfo);
                if (!array_key_exists($mime, $allowed)) $errors[] = 'Photo must be JPG, PNG or WEBP';
                elseif ($f['size'] > 2 * 1024 * 1024) $errors[] = 'Photo must be <= 2MB';
                else {
                    $ext = $allowed[$mime];
                    $destDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'sessions';
                    if (!is_dir($destDir)) mkdir($destDir, 0755, true);
                    $filename = bin2hex(random_bytes(16)) . '.' . $ext;
                    $dest = $destDir . DIRECTORY_SEPARATOR . $filename;
                    if (!move_uploaded_file($f['tmp_name'], $dest)) $errors[] = 'Failed to save uploaded photo';
                    else {
                        // remove old
                        if (!empty($photo_path) && file_exists(__DIR__ . DIRECTORY_SEPARATOR . $photo_path)) {
                            @unlink(__DIR__ . DIRECTORY_SEPARATOR . $photo_path);
                        }
                        $photo_path = 'uploads/sessions/' . $filename;
                    }
                }
            }
        }

        if (empty($errors)) {
            $up = $conn->prepare("UPDATE sessions SET category_id=?, title=?, description=?, duration_minutes=?, fee=?, is_free=?, location_or_link=?, photo_path=?, sustainability_impact=?, start_datetime=?, max_attendees=?, published=?, status=?, currency=? WHERE id=? AND instructor_id=? LIMIT 1");
            $up->bind_param('issidissssiissii',
                $category_id, $title, $description, $duration, $fee, $is_free, $location_or_link, $photo_path, $sustainability_impact, $start_datetime, $max_attendees, $published, $status, $currency, $id, $uid
            );
            if ($up->execute()) {
                $success = 'Session updated.';
                // reload session
                $stmt = $conn->prepare("SELECT * FROM sessions WHERE id = ? AND instructor_id = ? LIMIT 1");
                $stmt->bind_param('ii', $id, $uid);
                $stmt->execute();
                $res = $stmt->get_result();
                $session = $res->fetch_assoc();
                $stmt->close();
                unset($_SESSION['csrf_token']);
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            } else {
                $errors[] = 'Update error: ' . $conn->error;
            }
            $up->close();
        }
    }
}

// load categories
$cats = [];
$res = $conn->query("SELECT id, name FROM categories ORDER BY name");
while ($r = $res->fetch_assoc()) $cats[] = $r;
?>
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Edit Session — SkillShareLocal</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-4">
  <a href="manage_sessions.php" class="btn btn-link mb-3">&larr; Back</a>
  <div class="card p-4">
    <h4 class="mb-3">Edit Session</h4>
    <?php if($success): ?><div class="alert alert-success"><?=htmlspecialchars($success)?></div><?php endif; ?>
    <?php if($errors): ?><div class="alert alert-danger"><ul class="mb-0"><?php foreach($errors as $e) echo '<li>'.htmlspecialchars($e).'</li>';?></ul></div><?php endif; ?>

    <form method="post" enctype="multipart/form-data" novalidate>
      <input type="hidden" name="csrf_token" value="<?=htmlspecialchars($_SESSION['csrf_token'])?>">
      <input type="hidden" name="id" value="<?=intval($session['id'])?>">

      <div class="mb-3">
        <label class="form-label">Title</label>
        <input name="title" class="form-control" required value="<?=htmlspecialchars($session['title'])?>">
      </div>

      <div class="mb-3">
        <label class="form-label">Category</label>
        <select name="category_id" class="form-select" required>
          <option value="">Choose...</option>
          <?php foreach($cats as $c): ?>
            <option value="<?=$c['id']?>" <?=($session['category_id']==$c['id'])?'selected':''?>><?=htmlspecialchars($c['name'])?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="mb-3">
        <label class="form-label">Description</label>
        <textarea name="description" class="form-control" rows="5" required><?=htmlspecialchars($session['description'])?></textarea>
      </div>

      <div class="row g-3 mb-3">
        <div class="col-md-4"><label class="form-label">Duration (minutes)</label><input name="duration" type="number" min="1" class="form-control" required value="<?=intval($session['duration_minutes'])?>"></div>
        <div class="col-md-8"><label class="form-label">Location or online link</label><input name="location_or_link" class="form-control" value="<?=htmlspecialchars($session['location_or_link'])?>"></div>
      </div>

      <div class="mb-3"><label class="form-label">Start date & time</label><input name="start_datetime" type="datetime-local" class="form-control" value="<?= $session['start_datetime'] ? date('Y-m-d\TH:i', strtotime($session['start_datetime'])) : '' ?>"></div>

      <div class="row g-3 mb-3">
        <div class="col-md-6"><label class="form-label">Max attendees</label><input name="max_attendees" type="number" min="0" class="form-control" value="<?=intval($session['max_attendees'])?>"></div>
        <div class="col-md-6"><label class="form-label">Currency</label>
          <select name="currency" class="form-select">
            <option value="USD" <?=($session['currency']==='USD')?'selected':''?>>USD</option>
            <option value="EUR" <?=($session['currency']==='EUR')?'selected':''?>>EUR</option>
            <option value="GBP" <?=($session['currency']==='GBP')?'selected':''?>>GBP</option>
          </select>
        </div>
      </div>

      <div class="mb-3">
        <label class="form-label">Current photo</label><div>
          <?php if(!empty($session['photo_path'])): ?>
            <img src="<?=htmlspecialchars($session['photo_path'])?>" style="max-width:180px;display:block;margin-bottom:.5rem">
          <?php else: ?> <div class="small text-muted">No photo</div> <?php endif; ?>
        </div>
        <label class="form-label mt-2">Replace photo (optional)</label>
        <input name="photo" type="file" class="form-control" accept="image/jpeg,image/png,image/webp">
      </div>

      <div class="mb-3">
        <label class="form-label">Sustainability impact (short)</label>
        <input name="sustainability_impact" class="form-control" maxlength="255" value="<?=htmlspecialchars($session['sustainability_impact'])?>">
      </div>

      <div class="mb-3 form-check">
        <input id="is_free" name="is_free" type="checkbox" class="form-check-input" <?= $session['is_free'] ? 'checked' : '' ?> onchange="toggleFee(this.checked)">
        <label class="form-check-label" for="is_free">Free session</label>
      </div>

      <div class="mb-3" id="feeGroup">
        <label class="form-label">Fee (use 0 for free)</label>
        <input name="fee" type="number" step="0.01" min="0" class="form-control" value="<?=htmlspecialchars($session['fee'])?>">
      </div>

      <div class="row g-3 mb-3">
        <div class="col-md-6">
          <label class="form-label">Status</label>
          <select name="status" class="form-select">
            <option value="draft" <?=($session['status']==='draft')?'selected':''?>>Draft</option>
            <option value="published" <?=($session['status']==='published')?'selected':''?>>Published</option>
          </select>
        </div>
        <div class="col-md-6 d-flex align-items-end">
          <button class="btn btn-primary w-100">Update session</button>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
function toggleFee(isFree){ document.getElementById('feeGroup').style.display = isFree ? 'none' : 'block'; }
window.addEventListener('DOMContentLoaded', function(){ toggleFee(<?= $session['is_free'] ? 'true' : 'false' ?>); });
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>