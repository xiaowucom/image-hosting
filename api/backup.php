<?php
/**
 * 备份 / 恢复接口（仅管理员）
 * GET ?download=文件名：下载 data/backups/ 下的备份 zip（文件名必须匹配 backup-*.zip，防目录遍历）
 * POST action=make：生成新备份（CSRF）
 * POST action=restore：上传备份 zip 恢复（CSRF；恢复前先自动备份当前站）
 */
require_once __DIR__ . '/../lib/auth.php';
$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/maintenance.php';
require_once __DIR__ . '/../lib/updater.php';

if (!admin_logged_in()) {
    json_fail('请先登录管理员', 1, 401);
}
$root = realpath(__DIR__ . '/..');

if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET['download'])) {
    $name = basename($_GET['download']);
    if (!preg_match('/^backup-[0-9A-Za-z._-]+\.zip$/', $name)) {
        json_fail('文件名无效');
    }
    $file = $root . '/data/backups/' . $name;
    if (!is_file($file)) {
        json_fail('备份不存在', 1, 404);
    }
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize($file));
    readfile($file);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('仅支持 GET 下载 / POST 操作', 1, 405);
}
if (!csrf_check($_POST['csrf'] ?? '')) {
    json_fail('安全校验失败，请刷新页面重试', 1, 403);
}
$action = $_POST['action'] ?? 'make';
try {
    if ($action === 'make') {
        $file = make_backup($root);
        json_ok(['name' => basename($file), 'size' => format_size(filesize($file))], '备份已生成');
    }
    if ($action === 'restore') {
        if (empty($_FILES['backup']) || $_FILES['backup']['error'] !== UPLOAD_ERR_OK) {
            json_fail('请先选择备份 zip 文件');
        }
        $tmp = $_FILES['backup']['tmp_name'];
        $zip = new ZipArchive();
        if ($zip->open($tmp) !== true) {
            json_fail('备份文件损坏，无法打开');
        }
        // 校验：必须含 images.db
        if ($zip->locateName('images.db') === false) {
            $zip->close();
            json_fail('这不是本站的备份文件（缺少 images.db）');
        }
        $zip->close();
        // 恢复前先备份当前站
        update_backup($root);
        $tmpDir = sys_get_temp_dir() . '/imghost_restore_' . uniqid();
        mkdir($tmpDir, 0755, true);
        $zip = new ZipArchive();
        $zip->open($tmp);
        $zip->extractTo($tmpDir);
        $zip->close();
        if (true) {
            if (is_file($tmpDir . '/images.db')) {
                copy($tmpDir . '/images.db', $root . '/data/images.db');
            }
            if (is_file($tmpDir . '/settings.json')) {
                copy($tmpDir . '/settings.json', $root . '/data/settings.json');
            }
            if (is_dir($tmpDir . '/uploads')) {
                $it = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($tmpDir . '/uploads', FilesystemIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::LEAVES_ONLY
                );
                foreach ($it as $item) {
                    $rel = substr($item->getPathname(), strlen($tmpDir . '/uploads') + 1);
                    $dest = $root . '/uploads/' . $rel;
                    if (!is_dir(dirname($dest))) {
                        mkdir(dirname($dest), 0755, true);
                    }
                    copy($item->getPathname(), $dest);
                }
            }
            // 清临时目录
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($tmpDir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $item) {
                $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            }
            @rmdir($tmpDir);
        }
        json_ok([], '已恢复（恢复前已自动备份当前站）');
    }
    json_fail('未知操作');
} catch (Throwable $e) {
    json_fail($e->getMessage());
}
