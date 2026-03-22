<?php
// Instructor-only session creation
ini_set('session.cookie_httponly', 1);
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
    ini_set('session.cookie_secure', 1);
}
session_start();
require 'db.php';

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'instructor') {
    header('Location: login.php');
    exit;
}

// CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $errors[] = 'Invalid CSRF token';
    } else {
        $title = trim($_POST['title'] ?? '');
        $category_id = intval($_POST['category_id'] ?? 0);
        $description = trim($_POST['description'] ?? '');
        $duration = intval($_POST['duration'] ?? 0);
        $is_free = isset($_POST['is_free']) ? 1 : 0;
        $fee = $is_free ? 0.00 : floatval($_POST['fee'] ?? 0);
        $location_or_link = trim($_POST['location_or_link'] ?? '');
        $sustainability_impact = trim($_POST['sustainability_impact'] ?? '');

        // New fields
        $start_raw = trim($_POST['start_datetime'] ?? '');
        $start_datetime = $start_raw ? date('Y-m-d H:i:s', strtotime($start_raw)) : null;
        $max_attendees = intval($_POST['max_attendees'] ?? 0);
        $status = ($_POST['status'] ?? 'draft') === 'published' ? 'published' : 'draft';
        // published flag is derived from status for consistency
        $published = ($status === 'published') ? 1 : 0;
        $currency = strtoupper(trim($_POST['currency'] ?? 'USD'));
        if ($currency === '') $currency = 'USD';

        // basic validation
        if ($title === '') $errors[] = 'Title is required';
        if ($category_id <= 0) $errors[] = 'Please choose a category';
        if ($description === '') $errors[] = 'Description is required';
        if ($duration <= 0) $errors[] = 'Duration must be a positive number of minutes';
        if (!$is_free && $fee < 0) $errors[] = 'Fee must be zero or positive';
        if ($start_raw && !$start_datetime) $errors[] = 'Invalid start date/time';
        if ($max_attendees < 0) $errors[] = 'Max attendees must be zero or a positive number';

        // handle photo upload (unchanged)
        $photo_path = null;
        if (!empty($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
            $f = $_FILES['photo'];
            if ($f['error'] !== UPLOAD_ERR_OK) {
                $errors[] = 'File upload error';
            } else {
                $allowed = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = finfo_file($finfo, $f['tmp_name']);
                finfo_close($finfo);
                if (!array_key_exists($mime, $allowed)) {
                    $errors[] = 'Photo must be JPG, PNG or WEBP';
                } elseif ($f['size'] > 2 * 1024 * 1024) {
                    $errors[] = 'Photo must be <= 2MB';
                } else {
                    $ext = $allowed[$mime];
                    $destDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'sessions';
                    if (!is_dir($destDir)) mkdir($destDir, 0755, true);
                    $filename = bin2hex(random_bytes(16)) . '.' . $ext;
                    $dest = $destDir . DIRECTORY_SEPARATOR . $filename;
                    if (!move_uploaded_file($f['tmp_name'], $dest)) {
                        $errors[] = 'Failed to save uploaded photo';
                    } else {
                        $photo_path = 'uploads/sessions/' . $filename;
                    }
                }
            }
        }

        if (empty($errors)) {
            // Insert including new fields (start_datetime, max_attendees, published, status, currency)
            $stmt = $conn->prepare(
                "INSERT INTO sessions
                (instructor_id, category_id, title, description, duration_minutes, fee, is_free, location_or_link, photo_path, sustainability_impact, start_datetime, max_attendees, published, status, currency)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $uid = $_SESSION['user_id'];
            // types: i i s s i d i s s s s i i s s  => 'iissidissssiiss'
            $stmt->bind_param(
                'iissidissssiiss',
                $uid,
                $category_id,
                $title,
                $description,
                $duration,
                $fee,
                $is_free,
                $location_or_link,
                $photo_path,
                $sustainability_impact,
                $start_datetime,
                $max_attendees,
                $published,
                $status,
                $currency
            );
            if ($stmt->execute()) {
              // redirect to manage sessions so instructor can see the new session
              $stmt->close();
              unset($_SESSION['csrf_token']);
              header('Location: manage_sessions.php');
              exit;
            } else {
                $errors[] = 'Database error: ' . $conn->error;
            }
            $stmt->close();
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
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Create Session — SkillShareLocal</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
  body { min-height:100vh; background:linear-gradient(135deg,#f8fafc,#e9eef6); display:flex; align-items:center; }
  .card { border-radius:12px; box-shadow:0 8px 30px rgba(20,30,50,.08); width:100%; }
</style>
</head>
<body>
<div class="container py-5">
  <div class="row justify-content-center">
    <div class="col-lg-8">
      <div class="card p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <a href="javascript:history.back()" class="btn btn-outline-secondary btn-sm">← Back</a>
          <h4 class="mb-0">Create Skill Session</h4>
        </div>

        <?php if ($success): ?>
          <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <?php if ($errors): ?>
          <div class="alert alert-danger">
            <ul class="mb-0">
              <?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data" novalidate>
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

          <div class="mb-3">
            <label class="form-label">Title</label>
            <input name="title" class="form-control" required value="<?= isset($_POST['title']) ? htmlspecialchars($_POST['title']) : '' ?>">
          </div>

          <div class="mb-3">
            <label class="form-label">Category</label>
            <select name="category_id" class="form-select" required>
              <option value="">Choose...</option>
              <?php foreach ($cats as $c): ?>
                <option value="<?= $c['id'] ?>" <?= (isset($_POST['category_id']) && intval($_POST['category_id'])== $c['id']) ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label">Description</label>
            <textarea name="description" class="form-control" rows="5" required><?= isset($_POST['description']) ? htmlspecialchars($_POST['description']) : '' ?></textarea>
          </div>

          <div class="row g-3 mb-3">
            <div class="col-md-4">
              <label class="form-label">Duration (minutes)</label>
              <input name="duration" type="number" min="1" class="form-control" required value="<?= isset($_POST['duration']) ? intval($_POST['duration']) : '' ?>">
            </div>
            <div class="col-md-8">
              <label class="form-label">Location or online link</label>
              <input name="location_or_link" class="form-control" placeholder="Address or URL" value="<?= isset($_POST['location_or_link']) ? htmlspecialchars($_POST['location_or_link']) : '' ?>">
            </div>
          </div>

          <div class="mb-3">
            <label class="form-label">Start date & time</label>
            <input name="start_datetime" type="datetime-local" class="form-control" value="<?= isset($_POST['start_datetime']) ? htmlspecialchars($_POST['start_datetime']) : '' ?>">
          </div>

          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label class="form-label">Max attendees</label>
              <input name="max_attendees" type="number" min="0" class="form-control" value="<?= isset($_POST['max_attendees']) ? intval($_POST['max_attendees']) : '' ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label">Currency</label>
              <select name="currency" class="form-select">
                <option value="USD" <?= (isset($_POST['currency']) && $_POST['currency']==='USD') ? 'selected' : '' ?>>USD</option>
                <option value="EUR" <?= (isset($_POST['currency']) && $_POST['currency']==='EUR') ? 'selected' : '' ?>>EUR</option>
                <option value="GBP" <?= (isset($_POST['currency']) && $_POST['currency']==='GBP') ? 'selected' : '' ?>>GBP</option>
              </select>
            </div>
          </div>

          <div class="mb-3">
            <label class="form-label">Photo (optional, JPG/PNG/WEBP, ≤2MB)</label>
            <input name="photo" type="file" class="form-control" accept="image/jpeg,image/png,image/webp">
          </div>

          <div class="mb-3">
            <label class="form-label">Sustainability impact (short)</label>
            <input name="sustainability_impact" class="form-control" maxlength="255" placeholder="e.g., teaches food waste-reduction technique" value="<?= isset($_POST['sustainability_impact']) ? htmlspecialchars($_POST['sustainability_impact']) : '' ?>">
          </div>

          <div class="mb-3 form-check">
            <input id="is_free" name="is_free" type="checkbox" class="form-check-input" <?= isset($_POST['is_free']) ? 'checked' : '' ?> onchange="toggleFee(this.checked)">
            <label class="form-check-label" for="is_free">Free session</label>
          </div>

          <div class="mb-3" id="feeGroup">
            <label class="form-label">Fee (use 0 for free)</label>
            <input name="fee" type="number" step="0.01" min="0" class="form-control" value="<?= isset($_POST['fee']) ? htmlspecialchars($_POST['fee']) : '0.00' ?>">
          </div>

          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label class="form-label">Status</label>
              <select name="status" class="form-select">
                <option value="draft" <?= (isset($_POST['status']) && $_POST['status']==='draft') ? 'selected' : '' ?>>Draft</option>
                <option value="published" <?= (isset($_POST['status']) && $_POST['status']==='published') ? 'selected' : '' ?>>Published</option>
              </select>
            </div>
            <div class="col-md-6 d-flex align-items-end">
              <button class="btn btn-primary w-100">Create session</button>
            </div>
          </div>

        </form>

      </div>
    </div>
  </div>
</div>

<script>
function toggleFee(isFree){
  document.getElementById('feeGroup').style.display = isFree ? 'none' : 'block';
}
window.addEventListener('DOMContentLoaded', function(){
  toggleFee(document.getElementById('is_free').checked);
});
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>