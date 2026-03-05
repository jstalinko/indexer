<?php
$config = require 'config.php';

$baseDir = realpath($config['base_dir']);
if (!$baseDir) {
    die("Base directory could not be found.");
}

$reqFile = isset($_GET['file']) ? $_GET['file'] : '';
// Clean the path to prevent traversal
$reqFile = str_replace(["\x00", '..'], '', $reqFile);
$reqFile = trim($reqFile, '/\\');

if ($reqFile === '') {
    die("No file specified.");
}

$targetFile = realpath($baseDir . DIRECTORY_SEPARATOR . $reqFile);

if ($targetFile === false || strpos($targetFile, $baseDir) !== 0 || !is_file($targetFile)) {
    die("Invalid file or file does not exist.");
}

$ext = strtolower(pathinfo($targetFile, PATHINFO_EXTENSION));

// Filter by allowed extensions
if (!in_array($ext, $config['allowed_extensions'])) {
    die("Extension not allowed.");
}

// Download stream
if (isset($_GET['download']) && $_GET['download'] === '1') {
    header('Content-Description: File Transfer');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . basename($targetFile) . '"');
    header('Expires: 0');
    header('Cache-Control: must-revalidate');
    header('Pragma: public');
    header('Content-Length: ' . filesize($targetFile));
    readfile($targetFile);
    exit;
}

// Map extensions to mimes for proper viewing
$mimes = [
    'pdf' => 'application/pdf',
    'txt' => 'text/plain',
    'html' => 'text/html',
    'htm' => 'text/html',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
    'css' => 'text/css',
    'js' => 'application/javascript',
    'mp3' => 'audio/mpeg',
    'mp4' => 'video/mp4'
];

$mime = isset($mimes[$ext]) ? $mimes[$ext] : 'application/octet-stream';

// If it's a known mime type, stream it to browser directly, otherwise force download
if ($mime === 'application/octet-stream' && !isset($_GET['download'])) {
    header('Content-Description: File Transfer');
    header('Content-Disposition: attachment; filename="' . basename($targetFile) . '"');
}
else {
    header('Content-Disposition: inline; filename="' . basename($targetFile) . '"');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($targetFile));
readfile($targetFile);
exit;