<?php
session_start();

$config = require 'config.php';

// Authentication - Only Admin can access
if (!isset($_SERVER['PHP_AUTH_USER']) || $_SERVER['PHP_AUTH_USER'] !== $config['auth']['username'] || $_SERVER['PHP_AUTH_PW'] !== $config['auth']['password']) {
    header('WWW-Authenticate: Basic realm="' . $config['title'] . ' Admin Dashboard"');
    header('HTTP/1.0 401 Unauthorized');
    echo '<div style="font-family: sans-serif; text-align: center; margin-top: 50px;"><h2>Unauthorized</h2><p>Admin login required.</p></div>';
    exit;
}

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
$reqDir = str_replace(["\x00", '..'], '', $reqDir);
$reqDir = trim($reqDir, '/\\');

$targetDir = realpath($baseDir . DIRECTORY_SEPARATOR . $reqDir);

if ($targetDir === false || strpos($targetDir, $baseDir) !== 0 || !is_dir($targetDir)) {
    die("Invalid directory.");
}

// Handle Upload (AJAX from Dropzone)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file'])) {
    $file = $_FILES['file'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    if (!in_array($ext, $config['allowed_extensions'])) {
        header('HTTP/1.1 400 Bad Request');
        echo "Extension not allowed.";
        exit;
    }

    $targetFile = $targetDir . DIRECTORY_SEPARATOR . basename($file['name']);
    if (move_uploaded_file($file['tmp_name'], $targetFile)) {
        echo "Success";
    }
    else {
        header('HTTP/1.1 500 Internal Server Error');
        echo "Upload failed.";
    }
    exit;
}

// Handle Rename
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'rename') {
    $oldFile = str_replace(["\x00", '..'], '', basename($_POST['old_file']));
    $newFile = str_replace(["\x00", '..', '/'], '', $_POST['new_file']);

    $oldPath = realpath($targetDir . DIRECTORY_SEPARATOR . $oldFile);
    if ($newFile !== '' && $oldPath && strpos($oldPath, $targetDir) === 0 && is_file($oldPath)) {
        // Ensure new extension is still valid, if you want to restrict it
        $newExt = strtolower(pathinfo($newFile, PATHINFO_EXTENSION));
        if (in_array($newExt, $config['allowed_extensions'])) {
            $newPath = $targetDir . DIRECTORY_SEPARATOR . $newFile;
            rename($oldPath, $newPath);
        }
    }
    header("Location: ?dir=" . urlencode($reqDir));
    exit;
}

// Handle Create Directory
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_dir') {
    $newDirName = str_replace(["\x00", '..', '/'], '', $_POST['dir_name']);
    if ($newDirName !== '') {
        $newDirPath = $targetDir . DIRECTORY_SEPARATOR . $newDirName;
        if (!file_exists($newDirPath)) {
            mkdir($newDirPath, 0777, true);
        }
    }
    header("Location: ?dir=" . urlencode($reqDir));
    exit;
}

// Handle Create File
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_file') {
    $newFileName = str_replace(["\x00", '..', '/'], '', $_POST['file_name']);
    if ($newFileName !== '') {
        $newExt = strtolower(pathinfo($newFileName, PATHINFO_EXTENSION));
        if (in_array($newExt, $config['allowed_extensions'])) {
            $newFilePath = $targetDir . DIRECTORY_SEPARATOR . $newFileName;
            if (!file_exists($newFilePath)) {
                file_put_contents($newFilePath, '');
            }
        }
    }
    header("Location: ?dir=" . urlencode($reqDir));
    exit;
}

// Handle Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $fileToDelete = $_POST['file'];
    $fileToDelete = str_replace(["\x00", '..'], '', basename($fileToDelete));
    $pathToDelete = realpath($targetDir . DIRECTORY_SEPARATOR . $fileToDelete);

    if ($pathToDelete && strpos($pathToDelete, $targetDir) === 0 && is_file($pathToDelete)) {
        unlink($pathToDelete);
    }
    header("Location: ?dir=" . urlencode($reqDir));
    exit;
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

if ($reqDir !== '' && !in_array('..', $directories)) {
    array_unshift($directories, '..');
}
else if ($reqDir !== '') {
    $directories = array_diff($directories, ['..']);
    array_unshift($directories, '..');
}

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

$extList = [];
foreach ($config['allowed_extensions'] as $ext) {
    $extList[] = '.' . $ext;
}
$acceptedFiles = implode(',', $extList);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        <?= htmlspecialchars($config['title'])?> - Admin Dashboard
    </title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <!-- Dropzone CSS -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/dropzone/5.9.3/dropzone.min.css" />
    <style>
        body {
            background-color: #f4f6f9;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .header-brand {
            background: linear-gradient(135deg, #212529 0%, #343a40 100%);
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

        .breadcrumb-container {
            background-color: white;
            padding: 0.75rem 1.25rem;
            border-radius: 0.5rem;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            margin-bottom: 1.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .breadcrumb {
            margin-bottom: 0;
        }

        .breadcrumb-item a {
            text-decoration: none;
            color: #6c757d;
        }

        .breadcrumb-item a:hover {
            text-decoration: underline;
            color: #212529;
        }

        .dropzone {
            border: 2px dashed #6c757d;
            border-radius: 0.5rem;
            background: #f8f9fa;
            padding: 20px;
            margin-bottom: 1.5rem;
            min-height: 150px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .dropzone .dz-message {
            margin: 0;
            font-size: 1.1rem;
            color: #6c757d;
        }

        .dz-message-icon {
            font-size: 2.5rem;
            margin-bottom: 10px;
            color: #adb5bd;
        }
    </style>
</head>

<body>

    <div class="header-brand">
        <div class="container d-flex justify-content-between align-items-center">
            <div>
                <h2 class="mb-0 fw-bold"><i class="bi bi-shield-lock"></i>
                    <?= htmlspecialchars($config['title'])?> - Admin
                </h2>
                <p class="mb-0 opacity-75 mt-1">Upload & Manage Files</p>
            </div>
            <div>
                <a href="index.php" class="btn btn-outline-light"><i class="bi bi-box-arrow-up-right"></i> View
                    Public</a>
            </div>
        </div>
    </div>

    <div class="container pb-5">

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-4">
                <h5 class="card-title fw-bold mb-3"><i class="bi bi-cloud-arrow-up"></i> Upload Files</h5>
                <form action="admin.php?dir=<?= urlencode($reqDir)?>" class="dropzone" id="fileUploadDropzone">
                    <div class="dz-message text-center" data-dz-message>
                        <div class="dz-message-icon"><i class="bi bi-file-earmark-arrow-up"></i></div>
                        <span>Drag and drop files here or click to upload</span>
                        <div class="small mt-2 text-muted">Allowed:
                            <?= htmlspecialchars(implode(', ', $config['allowed_extensions']))?>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="breadcrumb-container">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="admin.php?dir="><i class="bi bi-house-door-fill"></i> Home</a>
                    </li>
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
            echo '<li class="breadcrumb-item"><a href="admin.php?dir=' . urlencode($accum) . '">' . htmlspecialchars($part) . '</a></li>';
        }
    }
}
?>
                </ol>
            </nav>
            <div class="d-flex gap-2">
                <button class="btn btn-sm btn-primary" onclick="createDir()"><i class="bi bi-folder-plus"></i> New Folder</button>
                <button class="btn btn-sm btn-secondary" onclick="createFile()"><i class="bi bi-file-earmark-plus"></i> New File</button>
            </div>
        </div>

        <div class="table-container">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light border-bottom">
                        <tr>
                            <th scope="col" style="width: 50%;"><i class="bi bi-file-earmark-text"></i> Name</th>
                            <th scope="col" style="width: 15%;"><i class="bi bi-hdd"></i> Size</th>
                            <th scope="col" style="width: 20%;"><i class="bi bi-clock-history"></i> Last Modified</th>
                            <th scope="col" style="width: 15%;" class="text-end"><i class="bi bi-gear"></i> Actions</th>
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
        $link = 'admin.php?dir=' . urlencode($parentDir);
        $displayDir = '.. (Parent Directory)';
        $icon = 'bi-arrow-90deg-up text-secondary';
    }
    else {
        $link = 'admin.php?dir=' . urlencode($reqDir !== '' ? $reqDir . '/' . $dir : $dir);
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
    $urlParts = explode('/', $filePath);
    $encodedUrlParts = array_map('rawurlencode', $urlParts);
    $dlLink = rtrim($config['url'], '/') . '/storage/' . implode('/', $encodedUrlParts);
?>
                        <tr>
                            <td>
                                <a href="<?= htmlspecialchars($dlLink)?>" target="_blank" class="item-link">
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
                                <a href="<?= htmlspecialchars($dlLink)?>" target="_blank"
                                    class="btn btn-sm btn-outline-success" title="View / Download">
                                    <i class="bi bi-box-arrow-up-right"></i>
                                </a>
                                <button type="button" class="btn btn-sm btn-outline-warning" title="Rename File"
                                    onclick="renameFile('<?= htmlspecialchars(addslashes($file['name']))?>')">
                                    <i class="bi bi-pencil-square"></i>
                                </button>
                                <form method="POST" action="admin.php?dir=<?= urlencode($reqDir)?>"
                                    onsubmit="return confirm('Are you sure you want to delete this file?');"
                                    style="margin: 0;">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="file" value="<?= htmlspecialchars($file['name'])?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete File">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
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
    <!-- Dropzone JS -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/dropzone/5.9.3/dropzone.min.js"></script>
    <script>
        function createDir() {
            let dirName = prompt("Enter new folder name:");
            if (dirName) {
                let form = document.createElement('form');
                form.method = 'POST';
                form.action = 'admin.php?dir=<?= urlencode($reqDir)?>';

                let actionField = document.createElement('input');
                actionField.type = 'hidden';
                actionField.name = 'action';
                actionField.value = 'create_dir';
                form.appendChild(actionField);

                let nameField = document.createElement('input');
                nameField.type = 'hidden';
                nameField.name = 'dir_name';
                nameField.value = dirName;
                form.appendChild(nameField);

                document.body.appendChild(form);
                form.submit();
            }
        }

        function createFile() {
            let fileName = prompt("Enter new file name (with extension):");
            if (fileName) {
                let form = document.createElement('form');
                form.method = 'POST';
                form.action = 'admin.php?dir=<?= urlencode($reqDir)?>';

                let actionField = document.createElement('input');
                actionField.type = 'hidden';
                actionField.name = 'action';
                actionField.value = 'create_file';
                form.appendChild(actionField);

                let nameField = document.createElement('input');
                nameField.type = 'hidden';
                nameField.name = 'file_name';
                nameField.value = fileName;
                form.appendChild(nameField);

                document.body.appendChild(form);
                form.submit();
            }
        }

        function renameFile(oldName) {
            let newName = prompt("Enter new name for " + oldName + " (including extension):", oldName);
            if (newName && newName !== oldName) {
                let form = document.createElement('form');
                form.method = 'POST';
                form.action = 'admin.php?dir=<?= urlencode($reqDir)?>';

                let actionField = document.createElement('input');
                actionField.type = 'hidden';
                actionField.name = 'action';
                actionField.value = 'rename';
                form.appendChild(actionField);

                let oldField = document.createElement('input');
                oldField.type = 'hidden';
                oldField.name = 'old_file';
                oldField.value = oldName;
                form.appendChild(oldField);

                let newField = document.createElement('input');
                newField.type = 'hidden';
                newField.name = 'new_file';
                newField.value = newName;
                form.appendChild(newField);

                document.body.appendChild(form);
                form.submit();
            }
        }

        Dropzone.options.fileUploadDropzone = {
            paramName: "file", // The name that will be used to transfer the file
            maxFilesize: 200, // MB
            acceptedFiles: "<?= $acceptedFiles?>",
            init: function () {
                this.on("queuecomplete", function (file) {
                    setTimeout(function () {
                        location.reload();
                    }, 500);
                });
                this.on("error", function (file, errorMessage) {
                    // If the error message isn't a string, it might be an object
                    var msg = typeof errorMessage === "string" ? errorMessage : "An error occurred";
                    alert("Upload error: " + msg);
                });
            }
        };
    </script>
</body>

</html>