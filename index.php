<?php
session_start();

$config = require 'config.php';


$baseDir = realpath($config['base_dir']);
if (!$baseDir) {
    if (@mkdir($config['base_dir'], 0777, true)) {
        $baseDir = realpath($config['base_dir']);
    }
    else {
        die("Base directory could not be found or created.");
    }
}

$reqDir = isset($_GET['dir']) ? $_GET['dir'] : '';
// Clean the path to prevent traversal
$reqDir = str_replace(["\x00", '..'], '', $reqDir);
$reqDir = trim($reqDir, '/\\');

$targetDir = realpath($baseDir . DIRECTORY_SEPARATOR . $reqDir);

if ($targetDir === false || strpos($targetDir, $baseDir) !== 0 || !is_dir($targetDir)) {
    die("Invalid directory.");
}

$items = scandir($targetDir);
$directories = [];
$files = [];

foreach ($items as $item) {
    if ($item === '.')
        continue;
    if ($item === '..' && $reqDir === '')
        continue; // Don't allow going above baseDir

    $path = $targetDir . DIRECTORY_SEPARATOR . $item;

    if (is_dir($path)) {
        $directories[] = $item;
    }
    else {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        // Filter by allowed extensions
        if (!in_array($ext, $config['allowed_extensions']))
            continue;

        $files[] = [
            'name' => $item,
            'size' => filesize($path),
            'mtime' => filemtime($path),
            'ext' => $ext
        ];
    }
}

// Ensure '..' is always at the top of directories if not in root, in case scandir behaves weirdly
if ($reqDir !== '' && !in_array('..', $directories)) {
    array_unshift($directories, '..');
}
else if ($reqDir !== '') {
    // If '..' is present, make sure it's the first element
    $directories = array_diff($directories, ['..']);
    array_unshift($directories, '..');
}


// Function to get Bootstrap icon based on file extension
function getIcon($ext)
{
    $icons = [
        'pdf' => 'bi-file-earmark-pdf-fill text-danger',
        'doc' => 'bi-file-earmark-word-fill text-primary',
        'docx' => 'bi-file-earmark-word-fill text-primary',
        'xls' => 'bi-file-earmark-excel-fill text-success',
        'xlsx' => 'bi-file-earmark-excel-fill text-success',
        'zip' => 'bi-file-earmark-zip-fill text-secondary',
        'rar' => 'bi-file-earmark-zip-fill text-secondary',
        '7z' => 'bi-file-earmark-zip-fill text-secondary',
        'mp4' => 'bi-file-earmark-play-fill text-info',
        'mp3' => 'bi-file-earmark-music-fill text-info',
        'jpg' => 'bi-file-earmark-image-fill text-warning',
        'jpeg' => 'bi-file-earmark-image-fill text-warning',
        'png' => 'bi-file-earmark-image-fill text-warning',
        'gif' => 'bi-file-earmark-image-fill text-warning',
        'css' => 'bi-filetype-css text-info',
        'js' => 'bi-filetype-js text-warning',
        'html' => 'bi-filetype-html text-orange',
        'htm' => 'bi-filetype-html text-orange',
        'txt' => 'bi-file-earmark-text-fill text-secondary',
    ];
    return isset($icons[$ext]) ? $icons[$ext] : 'bi-file-earmark-fill text-secondary';
}

function formatBytes($bytes, $precision = 2)
{
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= pow(1024, $pow);
    return round($bytes, $precision) . ' ' . $units[$pow];
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        <?= htmlspecialchars($config['title'])?>
    </title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        body {
            background-color: #f4f6f9;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .header-brand {
            background: linear-gradient(135deg, #0d6efd 0%, #0dcaf0 100%);
            color: white;
            padding: 2rem 0;
            margin-bottom: 2rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .table-hover tbody tr:hover {
            background-color: #f1f3f5;
            transition: background-color 0.2s;
        }

        .icon {
            font-size: 1.5rem;
            margin-right: 12px;
            vertical-align: middle;
        }

        .icon.folder {
            color: #ffd43b;
        }

        a.item-link {
            text-decoration: none;
            color: #495057;
            display: flex;
            align-items: center;
            font-weight: 500;
        }

        a.item-link:hover {
            color: #0d6efd;
        }

        .text-orange {
            color: #fd7e14;
        }

        .table-container {
            border-radius: 0.5rem;
            overflow: hidden;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            background-color: white;
        }

        .table> :not(caption)>*>* {
            padding: 1rem 1.25rem;
            vertical-align: middle;
        }

        .breadcrumb {
            background-color: white;
            padding: 0.75rem 1.25rem;
            border-radius: 0.5rem;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            margin-bottom: 1.5rem;
        }

        .breadcrumb-item a {
            text-decoration: none;
            color: #0d6efd;
        }

        .breadcrumb-item a:hover {
            text-decoration: underline;
        }

        .action-btns .btn {
            padding: 0.25rem 0.5rem;
            font-size: 0.875rem;
        }
    </style>
</head>

<body>

    <div class="header-brand">
        <div class="container">
            <h2 class="mb-0 fw-bold"><i class="bi bi-cloud-haze2"></i>
                <?= htmlspecialchars($config['title'])?>
            </h2>
            <p class="mb-0 opacity-75 mt-1">Secure Auto Index Directory</p>
        </div>
    </div>

    <div class="container pb-5">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="?dir="><i class="bi bi-house-door-fill"></i> Home</a></li>
                <?php
if ($reqDir !== '') {
    $parts = explode('/', $reqDir);
    $accum = '';
    foreach ($parts as $i => $part) {
        if ($part === '')
            continue;
        $accum .= ($accum === '' ? '' : '/') . $part;
        if ($i === count($parts) - 1) {
            echo '<li class="breadcrumb-item active fw-bold" aria-current="page">' . htmlspecialchars($part) . '</li>';
        }
        else {
            echo '<li class="breadcrumb-item"><a href="?dir=' . urlencode($accum) . '">' . htmlspecialchars($part) . '</a></li>';
        }
    }
}
?>
            </ol>
        </nav>

        <div class="table-container">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light border-bottom">
                        <tr>
                            <th scope="col" style="width: 55%;"><i class="bi bi-file-earmark-text"></i> Name</th>
                            <th scope="col" style="width: 15%;"><i class="bi bi-hdd"></i> Size</th>
                            <th scope="col" style="width: 20%;"><i class="bi bi-clock-history"></i> Last Modified</th>
                            <th scope="col" style="width: 10%;" class="text-end"><i class="bi bi-gear"></i> Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($directories) && empty($files)): ?>
                        <tr>
                            <td colspan="4" class="text-center text-muted py-5">
                                <i class="bi bi-folder-x display-4 d-block mb-3 text-secondary opacity-50"></i>
                                <h5>This directory is empty</h5>
                                <p class="mb-0">No files or folders found matching allowed extensions.</p>
                            </td>
                        </tr>
                        <?php
endif; ?>

                        <?php foreach ($directories as $dir): ?>
                        <?php
    if ($dir === '..') {
        $parentDir = dirname($reqDir);
        if ($parentDir === '.')
            $parentDir = '';
        $link = '?dir=' . urlencode($parentDir);
        $displayDir = '.. (Parent Directory)';
        $icon = 'bi-arrow-90deg-up text-secondary';
    }
    else {
        $link = '?dir=' . urlencode($reqDir !== '' ? $reqDir . '/' . $dir : $dir);
        $displayDir = $dir;
        $icon = 'bi-folder-fill folder';
    }
?>
                        <tr>
                            <td>
                                <a href="<?= $link?>" class="item-link">
                                    <i class="bi <?= $icon?> icon"></i>
                                    <?= htmlspecialchars($displayDir)?>
                                </a>
                            </td>
                            <td class="text-muted">-</td>
                            <td class="text-muted">-</td>
                            <td class="text-end">
                                <a href="<?= $link?>" class="btn btn-sm btn-outline-primary action-btns"
                                    title="Open Directory">
                                    <i class="bi bi-folder2-open"></i> Open
                                </a>
                            </td>
                        </tr>
                        <?php
endforeach; ?>

                        <?php foreach ($files as $file): ?>
                        <?php
    // Construct link
    $filePath = $reqDir !== '' ? $reqDir . '/' . $file['name'] : $file['name'];
    $dlLink = 'dl.php?file=' . urlencode($filePath) . '&download=1';
    $viewLink = 'dl.php?file=' . urlencode($filePath);
?>
                        <tr>
                            <td>
                                <a href="<?= htmlspecialchars($viewLink)?>" target="_blank" class="item-link">
                                    <i class="bi <?= getIcon($file['ext'])?> icon"></i>
                                    <?= htmlspecialchars($file['name'])?>
                                </a>
                            </td>
                            <td class="text-muted fw-medium">
                                <?= formatBytes($file['size'])?>
                            </td>
                            <td class="text-muted">
                                <?= date('M j, Y h:i A', $file['mtime'])?>
                            </td>
                            <td class="text-end action-btns d-flex justify-content-end gap-1">
                                <a href="<?= htmlspecialchars($viewLink)?>" target="_blank"
                                    class="btn btn-sm btn-outline-info" title="View">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <a href="<?= htmlspecialchars($dlLink)?>" class="btn btn-sm btn-outline-success"
                                    title="Download">
                                    <i class="bi bi-download"></i>
                                </a>
                            </td>
                        </tr>
                        <?php
endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>