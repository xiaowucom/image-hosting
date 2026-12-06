<?php
/**
 * 批量删除接口 POST /api/batch_delete.php（仅管理员 + CSRF）
 * 参数：ids（JSON 数组或逗号分隔）、csrf、action：trash（默认）/ restore / hard。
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
    json_fail('一次最多批量操作 100 张');
}
$action = $_POST['action'] ?? 'trash';
$ok = 0;
$fail = 0;
foreach ($ids as $id) {
    $row = db_get_image($id);
    if (!$row) {
        $fail++;
        continue;
    }
    if ($action === 'restore') {
        db_restore_image($id);
        $ok++;
        continue;
    }
    if ($action === 'trash') {
        if ($row['deleted_at'] !== '') {
            $fail++;
            continue;
        }
        db_trash_image($id);
        $ok++;
        continue;
    }
    // hard
    try {
        $store = storage($config);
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
$verb = $action === 'restore' ? '已恢复' : ($action === 'hard' ? '已彻底删除' : '已移入回收站');
op_log('批量' . $verb, $ok . ' 张（失败 ' . $fail . ' 张）');
json_ok(['done' => $ok, 'failed' => $fail], "{$verb} {$ok} 张" . ($fail ? "，失败 {$fail} 张" : ''));
