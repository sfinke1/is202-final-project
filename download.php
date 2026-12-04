<?php
/**
 * download.php?id=N: sends a teaching material file to a logged-in user.
 *
 * uploads/.htaccess blocks direct web access to the folder, so files can
 * only be fetched through this script, which checks the login first.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

requireRole('staff', 'instructor');

$stmt = db()->prepare('SELECT title, file_path FROM teaching_material WHERE id = ?');
$stmt->execute([(int) param($_GET, 'id')]);
$material = $stmt->fetch();

// Make sure the stored path really points inside uploads/ and the file exists.
$uploadsDir = realpath(__DIR__ . '/uploads');
$fullPath   = $material ? realpath(__DIR__ . '/' . $material['file_path']) : false;
if (!$fullPath || !$uploadsDir || !str_starts_with($fullPath, $uploadsDir . DIRECTORY_SEPARATOR) || !is_file($fullPath)) {
    http_response_code(404);
    exit('File not found.');
}

$ext   = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
$types = [
    'pdf'  => 'application/pdf',
    'jpg'  => 'image/jpeg',
    'png'  => 'image/png',
    'mp3'  => 'audio/mpeg',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
];
// Friendly download name built from the title, e.g. "Open_Chord_Chart.png".
$niceName = trim(preg_replace('/[^A-Za-z0-9_-]+/', '_', $material['title']), '_') ?: 'material';

header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
header('Content-Disposition: attachment; filename="' . $niceName . '.' . $ext . '"');
header('Content-Length: ' . filesize($fullPath));
header('X-Content-Type-Options: nosniff');
readfile($fullPath);
