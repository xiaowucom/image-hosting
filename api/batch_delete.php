<?php
/**
 * 批量删除接口 POST /api/batch_delete.php（仅管理员 + CSRF）
 * 参数：ids（JSON 数组或逗号分隔，如 [1,2,3] 或 "1,2,3"）、csrf。
 * 逐张删存储文件（含缩略图）与数据库记录，返回成功 / 失败数。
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
$raw = $_POST['ids'] ?? '';
if (is_string($raw) && strpos(trim($raw), '[') === 0) {
    $ids = json_decode($raw, true) ?: [];
} else {
    $ids = is_array($raw) ? $raw : explode(',', (string)$raw);
}
$ids = array_values(array_unique(array_filter(array_map('intval', $ids), function ($id) {
    return $id > 0;
})));
if (empty($ids)) {
    json_fail('请先勾选要删除的图片');
}
if (count($ids) > 100) {
    json_fail('一次最多批量删除 100 张');
}
$store = storage($config);
$ok = 0;
$fail = 0;
foreach ($ids as $id) {
    $row = db_get_image($id);
    if (!$row) {
        $fail++;
        continue;
    }
    try {
        $store->delete($row['path']);
        if (!empty($row['thumb_path'])) {
            try { $store->delete($row['thumb_path']); } catch (Throwable $ignored) {}
        }
    } catch (Throwable $e) {
        $fail++;
        continue;
    }
    db_delete_image($id);
    $ok++;
}
json_ok(['deleted' => $ok, 'failed' => $fail], "已删除 {$ok} 张" . ($fail ? "，失败 {$fail} 张" : ''));
