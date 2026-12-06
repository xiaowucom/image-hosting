<?php
/**
 * 手动上传 zip 包更新（仅管理员 + CSRF，v1.3）
 * 场景：服务器连不上 GitHub 时，把 GitHub 仓库下载的 zip（或官方发布的 zip）
 * 在后台直接传上来更新。流程和在线更新一样：先备份 → 校验包 → 替换程序文件
 * （永不碰 config/config.php / data/ / uploads/）→ 跑数据库迁移，失败自动回滚。
 * 包要求：zip，≤ 10MB，顶层或一层子目录里有 index.php + VERSION。
 */
require_once __DIR__ . '/../lib/auth.php';
$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/updater.php';
require_once __DIR__ . '/../lib/ops.php';

if (!admin_logged_in()) {
    json_fail('请先登录管理员', 1, 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('仅支持 POST', 1, 405);
}
if (!csrf_check($_POST['csrf'] ?? '')) {
    json_fail('安全校验失败，请刷新页面重试', 1, 403);
}
if (!extension_loaded('zip')) {
    json_fail('服务器缺少 Zip 扩展，无法解压更新包');
}
if (empty($_FILES['zip']) || $_FILES['zip']['error'] !== UPLOAD_ERR_OK) {
    json_fail('没有收到 zip 文件（上传失败，错误码 ' . ($_FILES['zip']['error'] ?? '无文件') . '）');
}
$file = $_FILES['zip'];
if ($file['size'] > 10 * 1024 * 1024) {
    json_fail('更新包超过 10MB，请确认传的是图床源码 zip');
}
$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
if ($ext !== 'zip') {
    json_fail('只接受 .zip 更新包');
}
$tmpZip = tempnam(sys_get_temp_dir(), 'imghost_manual_') . '.zip';
if (!move_uploaded_file($file['tmp_name'], $tmpZip)) {
    json_fail('更新包保存失败');
}
try {
    $result = update_apply_zip($tmpZip);
    op_log('手动上传更新', '到 v' . $result['version'] . '，备份 ' . $result['backup']);
    json_ok($result, '已更新到 v' . $result['version'] . '（更新前备份：' . $result['backup'] . '）');
} catch (Throwable $e) {
    json_fail('更新失败：' . $e->getMessage() . '（已尝试回滚到更新前状态）');
} finally {
    @unlink($tmpZip);
}
