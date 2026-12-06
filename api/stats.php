<?php
/**
 * 后台统计接口 GET /api/stats.php（仅管理员）
 * 返回：{ total, total_size, total_size_text, today, week, disk: {total, free, used, total_text, free_text, used_text, used_pct} }
 */
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/db.php';

if (!admin_logged_in()) {
    json_fail('请先登录管理员', 1, 401);
}
$stats = db_stats();
$stats['total_size_text'] = format_size($stats['total_size']);
// v1.3.3：系统存储容量（uploads 所在磁盘）
$diskDir = realpath(__DIR__ . '/../uploads');
if ($diskDir === false) {
    $diskDir = __DIR__ . '/..';
}
$total = @disk_total_space($diskDir);
$free = @disk_free_space($diskDir);
if ($total && $free !== false) {
    $used = max(0, $total - $free);
    $stats['disk'] = [
        'total' => $total,
        'free' => $free,
        'used' => $used,
        'total_text' => format_size($total),
        'free_text' => format_size($free),
        'used_text' => format_size($used),
        'used_pct' => $total > 0 ? round($used / $total * 100, 1) : 0,
    ];
} else {
    $stats['disk'] = null;
}
json_ok($stats);
