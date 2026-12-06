<?php
/**
 * 删除图片接口 POST /api/delete.php（仅管理员 + CSRF）
 * 参数：id、csrf、action：
 *   trash（默认）— 移入回收站，30 天内可恢复；
 *   restore — 从回收站恢复；
 *   hard — 彻底删除（删存储文件 + 数据库记录，仅回收站里的图建议用）。
 */
require_once __DIR__ . '/../lib/auth.php';
$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/storage.php';
require_once __DIR__ . '/../lib/ops.php';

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
$action = $_POST['action'] ?? 'trash';
$row = db_get_image($id);
if (!$row) {
    json_fail('图片不存在', 1, 404);
}

if ($action === 'restore') {
    db_restore_image($id);
    op_log('恢复图片', '#' . $id . ' ' . $row['original_name']);
    json_ok([], '已恢复');
}

if ($action === 'trash') {
    if ($row['deleted_at'] !== '') {
        json_fail('图片已在回收站');
    }
    db_trash_image($id);
    op_log('移入回收站', '#' . $id . ' ' . $row['original_name']);
    json_ok([], '已移入回收站，' . ($config['recycle_days'] ?? 30) . ' 天内可恢复');
}

// hard：彻底删除
try {
    $store = storage($config);
    $store->delete($row['path']);
    if (!empty($row['thumb_path'])) {
        try { $store->delete($row['thumb_path']); } catch (Throwable $ignored) {}
    }
} catch (Throwable $e) {
    db_delete_image($id);
    json_fail('数据库记录已删，但存储文件删除失败：' . $e->getMessage());
}
db_delete_image($id);
op_log('彻底删除图片', '#' . $id . ' ' . $row['original_name']);
json_ok([], '已彻底删除');
