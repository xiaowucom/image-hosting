<?php
/**
 * 统计链接 /view.php?id=123
 * 站内浏览计数用：画廊、灯箱、前台“我的上传”点开时走这里，计数 +1 后 302 跳到原图。
 * 外链直访原图地址不经过这里，不计数——这是站内统计的已知限制，见 docs/CHANGELOG。
 * ?beacon=1 时只计数不跳转（供 JS 灯箱调用），返回 204。
 */
require_once __DIR__ . '/lib/db.php';
$id = (int)($_GET['id'] ?? 0);
$row = $id > 0 ? db_get_image($id) : null;
if (!$row || $row['deleted_at'] !== '') {
    http_response_code(404);
    echo '图片不存在';
    exit;
}
$config = require __DIR__ . '/config/config.php';
if (!empty($config['views_enabled'])) {
    db_hit_view($id);
}
if (!empty($_GET['beacon'])) {
    http_response_code(204);
    exit;
}
header('Location: ' . $row['url']);
exit;
