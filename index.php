<?php
ini_set('session.cookie_httponly', 1);
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ini_set('session.cookie_secure', 1);
session_start();
require 'db.php';

// mark global past sessions as completed (keeps listing accurate)
$now = date('Y-m-d H:i:s');
$stmt = $conn->prepare("UPDATE sessions SET status='completed' WHERE status != 'completed' AND start_datetime IS NOT NULL AND start_datetime < ?");
$stmt->bind_param('s', $now);
$stmt->execute();
$stmt->close();

// require authentication before showing listings
if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
  
// filters
$q = trim($_GET['q'] ?? '');
$category = intval($_GET['category'] ?? 0);
$filter = $_GET['filter'] ?? ''; // 'free' or 'paid'
$location = trim($_GET['location'] ?? '');
$min_fee = trim($_GET['min_fee'] ?? '');
$max_fee = trim($_GET['max_fee'] ?? '');
$status_filter = $_GET['status_filter'] ?? ''; // 'active' or 'finished'

// pagination
$perPage = 9;
$page = max(1, intval($_GET['p'] ?? 1));
$offset = ($page - 1) * $perPage;

// build query
$sql = "SELECT s.id, s.title, s.start_datetime, s.fee, s.is_free, s.currency, s.photo_path, s.location_or_link, c.name AS category, s.max_attendees,
     COALESCE(SUM(b.num_seats),0) AS booked, u.username AS instructor
  FROM sessions s
  LEFT JOIN categories c ON c.id = s.category_id
  LEFT JOIN users u ON u.id = s.instructor_id
  LEFT JOIN bookings b ON b.session_id = s.id AND b.status = 'confirmed'
  WHERE s.published = 1";

$types = '';
$params = [];

// search
if ($q !== '') {
    $sql .= " AND (s.title LIKE ? OR s.description LIKE ?)";
    $types .= 'ss';
    $params[] = "%$q%";
    $params[] = "%$q%";
}
// category
if ($category > 0) {
    $sql .= " AND s.category_id = ?";
    $types .= 'i';
    $params[] = $category;
}
// location
if ($location !== '') {
    $sql .= " AND s.location_or_link LIKE ?";
    $types .= 's';
    $params[] = "%$location%";
}
// fee range
if ($min_fee !== '' && is_numeric($min_fee)) {
    $sql .= " AND s.fee >= ?";
    $types .= 'd';
    $params[] = floatval($min_fee);
}
if ($max_fee !== '' && is_numeric($max_fee)) {
    $sql .= " AND s.fee <= ?";
    $types .= 'd';
    $params[] = floatval($max_fee);
}
// free/paid
if ($filter === 'free') {
    $sql .= " AND s.is_free = 1";
} elseif ($filter === 'paid') {
    $sql .= " AND s.is_free = 0";
}
// status filter
// apply status filter: 'active' => published only, 'finished' => completed only, '' => show all published statuses
if ($status_filter === 'active') {
  $sql .= " AND s.status = 'published'";
} elseif ($status_filter === 'finished') {
  $sql .= " AND s.status = 'completed'";
}

$sql .= " GROUP BY s.id ORDER BY s.start_datetime IS NULL, s.start_datetime ASC LIMIT ? OFFSET ?";
$types .= 'ii';
$params[] = $perPage;
$params[] = $offset;

$stmt = $conn->prepare($sql);
if ($types !== '') {
    // bind dynamically
    $bind_names = [];
    $bind_names[] = $types;
    for ($i=0;$i<count($params);$i++) $bind_names[] = &$params[$i];
    call_user_func_array([$stmt, 'bind_param'], $bind_names);
}
$stmt->execute();
$res = $stmt->get_result();
$sessions = $res->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// count total for pagination (simpler approximate count)
// count total for pagination (shows published by default; apply same status filter rules)
$countSql = "SELECT COUNT(DISTINCT s.id) AS cnt FROM sessions s WHERE s.published = 1";
if ($q !== '') {
    $escQ = $conn->real_escape_string("%$q%");
    $countSql .= " AND (s.title LIKE '{$escQ}' OR s.description LIKE '{$escQ}')";
}
if ($category > 0) $countSql .= " AND s.category_id = " . intval($category);
if ($location !== '') $countSql .= " AND s.location_or_link LIKE '" . $conn->real_escape_string("%$location%") . "'";
if ($min_fee !== '' && is_numeric($min_fee)) $countSql .= " AND s.fee >= " . floatval($min_fee);
if ($max_fee !== '' && is_numeric($max_fee)) $countSql .= " AND s.fee <= " . floatval($max_fee);
if ($filter === 'free') $countSql .= " AND s.is_free = 1";
if ($filter === 'paid') $countSql .= " AND s.is_free = 0";
if ($status_filter === 'active') $countSql .= " AND s.status = 'published'";
if ($status_filter === 'finished') $countSql .= " AND s.status = 'completed'";
$cres = $conn->query($countSql);
$total = $cres ? intval($cres->fetch_assoc()['cnt']) : 0;
$totalPages = max(1, ceil($total / $perPage));

// load categories for filter
$cats = [];
$cres = $conn->query("SELECT id, name FROM categories ORDER BY name");
while ($r = $cres->fetch_assoc()) $cats[] = $r;
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>SkillShareLocal — Browse Sessions</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<style>.card-thumb{width:120px;height:80px;object-fit:cover;border-radius:6px}</style>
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

<div class="container">
  <div class="row mb-3">
    <div class="col-md-12">
      <form class="row g-2" method="get">
        <div class="col-md-3"><input name="q" class="form-control" placeholder="Search title or description" value="<?=htmlspecialchars($q)?>"></div>
        <div class="col-md-2">
          <select name="category" class="form-select">
            <option value="0">All categories</option>
            <?php foreach($cats as $c): ?>
              <option value="<?=$c['id']?>" <?= $category== $c['id'] ? 'selected' : '' ?>><?=htmlspecialchars($c['name'])?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2"><input name="location" class="form-control" placeholder="Location or online" value="<?=htmlspecialchars($location)?>"></div>
        <div class="col-md-1"><input name="min_fee" type="number" step="0.01" class="form-control" placeholder="Min fee" value="<?=htmlspecialchars($min_fee)?>"></div>
        <div class="col-md-1"><input name="max_fee" type="number" step="0.01" class="form-control" placeholder="Max fee" value="<?=htmlspecialchars($max_fee)?>"></div>
        <div class="col-md-1">
          <select name="filter" class="form-select">
            <option value="">All</option>
            <option value="free" <?= $filter==='free' ? 'selected' : '' ?>>Free</option>
            <option value="paid" <?= $filter==='paid' ? 'selected' : '' ?>>Paid</option>
          </select>
        </div>
        <div class="col-md-2">
          <select name="status_filter" class="form-select">
            <option value="">All statuses</option>
            <option value="active" <?= $status_filter==='active' ? 'selected' : '' ?>>Active</option>
            <option value="finished" <?= $status_filter==='finished' ? 'selected' : '' ?>>Finished</option>
          </select>
        </div>
        <div class="col-md-1 d-grid"><button class="btn btn-primary">Filter</button></div>
      </form>
    </div>
  </div>

  <div class="row">
    <?php if(empty($sessions)): ?>
      <div class="col-12"><div class="alert alert-info">No sessions found.</div></div>
    <?php else: ?>
      <?php foreach($sessions as $s): 
        $seats_left = is_null($s['max_attendees']) || intval($s['max_attendees']) === 0 ? null : (intval($s['max_attendees']) - intval($s['booked']));
      ?>
        <div class="col-md-4 mb-4">
          <div class="card h-100">
            <div class="row g-0">
              <div class="col-auto p-3">
                <?php if(!empty($s['photo_path'])): ?>
                  <img src="<?=htmlspecialchars($s['photo_path'])?>" class="card-thumb" alt="">
                <?php else: ?>
                  <div class="card-thumb bg-secondary text-white d-flex align-items-center justify-content-center">No image</div>
                <?php endif; ?>
              </div>
              <div class="col">
                <div class="card-body">
                  <h5 class="card-title mb-1"><?=htmlspecialchars($s['title'])?></h5>
                  <div class="small text-muted">By <?=htmlspecialchars($s['instructor'] ?? 'Unknown')?> • <?=htmlspecialchars($s['category'])?></div>
                  <div class="small text-muted"><?= $s['start_datetime'] ? htmlspecialchars(date('Y-m-d H:i', strtotime($s['start_datetime']))) : 'No date' ?></div>
                  <p class="card-text mt-2 mb-1"><strong><?= $s['is_free'] ? 'Free' : htmlspecialchars($s['currency'] ?? 'USD').' '.number_format($s['fee'],2) ?></strong></p>
                  <?php if(!is_null($seats_left)): ?>
                    <div class="small text-muted">Seats left: <?=max(0,$seats_left)?> / <?=intval($s['max_attendees'])?></div>
                  <?php endif; ?>
                  <a href="session.php?id=<?=intval($s['id'])?>" class="btn btn-primary btn-sm mt-2">Book Now</a>
                </div>
              </div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <nav>
    <ul class="pagination">
      <?php for($i=1;$i<=$totalPages;$i++): ?>
        <li class="page-item <?= $i==$page ? 'active' : '' ?>"><a class="page-link" href="?<?=http_build_query(array_merge($_GET,['p'=>$i]))?>"><?=$i?></a></li>
      <?php endfor; ?>
    </ul>
  </nav>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>