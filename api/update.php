<?php
/**
 * 一键更新接口（仅管理员 + CSRF）
 * GET ?action=check：查 GitHub 最新版
 * POST action=do：执行更新（下载 → 备份 → 替换 → 迁移，失败自动回滚）
 */
require_once __DIR__ . '/../lib/auth.php';
$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/updater.php';

if (!admin_logged_in()) {
    json_fail('请先登录管理员', 1, 401);
}
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $info = update_check();
    $info['local'] = app_version();
    json_ok($info);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('仅支持 GET / POST', 1, 405);
}
if (!csrf_check($_POST['csrf'] ?? '')) {
    json_fail('安全校验失败，请刷新页面重试', 1, 403);
}
if (!extension_loaded('zip') || !extension_loaded('curl')) {
    json_fail('服务器缺少 Zip 或 cURL 扩展，无法一键更新');
}
try {
    $result = update_run();
    json_ok($result, '已更新到 v' . $result['version'] . '（更新前备份：' . $result['backup'] . '）');
} catch (Throwable $e) {
    json_fail('更新失败：' . $e->getMessage() . '（已尝试回滚到更新前状态）');
}
