<?php
// Delete session (instructor only) — POST only
ini_set('session.cookie_httponly', 1);
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ini_set('session.cookie_secure', 1);
session_start();
require 'db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: manage_sessions.php'); exit; }
if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'instructor') { header('Location: login.php'); exit; }
if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) { $_SESSION['msg_err']='Invalid CSRF'; header('Location: manage_sessions.php'); exit; }

$id = intval($_POST['id'] ?? 0);
$uid = intval($_SESSION['user_id']);

// fetch photo path to delete file
$stmt = $conn->prepare("SELECT photo_path FROM sessions WHERE id = ? AND instructor_id = ? LIMIT 1");
$stmt->bind_param('ii', $id, $uid);
$stmt->execute();
$stmt->bind_result($photo);
if ($stmt->fetch()) {
    $stmt->close();
    // delete DB row (bookings will cascade)
    $del = $conn->prepare("DELETE FROM sessions WHERE id = ? AND instructor_id = ? LIMIT 1");
    $del->bind_param('ii', $id, $uid);
    if ($del->execute()) {
        if (!empty($photo) && file_exists(__DIR__ . DIRECTORY_SEPARATOR . $photo)) {
            @unlink(__DIR__ . DIRECTORY_SEPARATOR . $photo);
        }
    }
    $del->close();
} else {
    $stmt->close();
}

header('Location: manage_sessions.php');
exit;
?>