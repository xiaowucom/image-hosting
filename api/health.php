<?php
/**
 * 健康检查接口 GET /api/health.php（仅管理员）
 * 返回健康检查项 + 登录日志（最近 30 条）+ 备份列表。
 */
require_once __DIR__ . '/../lib/auth.php';
$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/maintenance.php';
require_once __DIR__ . '/../lib/security.php';

if (!admin_logged_in()) {
    json_fail('请先登录管理员', 1, 401);
}
$items = health_check($config);
$loginLog = array_slice(security_read_json('login_log.json', []), 0, 30);
$backs = [];
$dir = __DIR__ . '/../data/backups';
if (is_dir($dir)) {
    foreach (glob($dir . '/backup-*.zip') as $f) {
        $backs[] = ['name' => basename($f), 'size' => format_size(filesize($f)), 'time' => date('Y-m-d H:i:s', filemtime($f))];
    }
    usort($backs, function ($a, $b) {
        return strcmp($b['time'], $a['time']);
    });
}
json_ok(['items' => $items, 'login_log' => $loginLog, 'backups' => array_slice($backs, 0, 10), 'version' => app_version_safe()]);
function app_version_safe()
{
    $f = __DIR__ . '/../VERSION';
    return is_file($f) ? trim(file_get_contents($f)) : '?';
}
