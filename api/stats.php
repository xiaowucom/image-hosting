<?php
/**
 * 后台统计接口 GET /api/stats.php（仅管理员）
 * 返回：{ total, total_size, total_size_text, today, week }
 */
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/db.php';

if (!admin_logged_in()) {
    json_fail('请先登录管理员', 1, 401);
}
$stats = db_stats();
$stats['total_size_text'] = format_size($stats['total_size']);
json_ok($stats);
