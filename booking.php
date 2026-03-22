<?php
// booking.php - learner books seats for a session (prevents overbooking)
ini_set('session.cookie_httponly', 1);
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ini_set('session.cookie_secure', 1);
session_start();
require 'db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: index.php'); exit; }
if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'learner') { header('Location: login.php'); exit; }
if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) { $_SESSION['msg_err']='Invalid CSRF'; header('Location: index.php'); exit; }

$sid = intval($_POST['session_id'] ?? 0);
$num_seats = max(1, intval($_POST['num_seats'] ?? 1));
$uid = intval($_SESSION['user_id']);

if ($sid <= 0) { $_SESSION['msg_err']='Invalid session'; header('Location: index.php'); exit; }

// insert booking request (pending). Instructor will confirm/decline.
$ins = $conn->prepare("INSERT INTO bookings (session_id, user_id, num_seats, status) VALUES (?, ?, ?, 'pending')");
$ins->bind_param('iii', $sid, $uid, $num_seats);
if ($ins->execute()) {
    $_SESSION['msg_ok'] = 'Booking request submitted. Instructor will review it.';
} else {
    $_SESSION['msg_err'] = 'Failed to submit booking request.';
}
$ins->close();

header('Location: session.php?id=' . $sid);
exit;
?>