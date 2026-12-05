<?php
/**
 * 删除图片接口 POST /api/delete.php
 * 参数：id、csrf（表单 token）。仅管理员可访问。
 * 删除时同时删存储文件与数据库记录。
 */
require_once __DIR__ . '/../lib/auth.php';
$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/storage.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('仅支持 POST', 1, 405);
}
if (!admin_logged_in()) {
    json_fail('请先登录管理员', 1, 401);
}
if (!csrf_check($_POST['csrf'] ?? '')) {
    json_fail('安全校验失败，请刷新页面重试', 1, 403);
}
$id = (int)($_POST['id'] ?? 0);
$row = db_get_image($id);
if (!$row) {
    json_fail('图片不存在', 1, 404);
}
try {
    $store = storage($config);
    $store->delete($row['path']);
    if (!empty($row['thumb_path'])) {
        try { $store->delete($row['thumb_path']); } catch (Throwable $ignored) {}
    }
} catch (Throwable $e) {
    // 存储删除失败也不阻塞数据库清理，但要告诉管理员
    db_delete_image($id);
    json_fail('数据库记录已删，但存储文件删除失败：' . $e->getMessage());
}
db_delete_image($id);
json_ok([], '已删除');
