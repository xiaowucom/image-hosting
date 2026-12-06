<?php
/**
 * 相册分组接口（仅管理员，v1.3）
 * GET：返回分组列表（含每组图片数）
 * POST action=create|rename|delete|assign（assign：ids + album_id）
 */
require_once __DIR__ . '/../lib/auth.php';
$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/albums.php';
require_once __DIR__ . '/../lib/ops.php';

if (!admin_logged_in()) {
    json_fail('请先登录管理员', 1, 401);
}
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    json_ok(['albums' => album_list()]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('仅支持 GET / POST', 1, 405);
}
if (!csrf_check($_POST['csrf'] ?? '')) {
    json_fail('安全校验失败，请刷新页面重试', 1, 403);
}
$action = $_POST['action'] ?? '';
try {
    if ($action === 'create') {
        $id = album_create($_POST['name'] ?? '');
        op_log('新建分组', $_POST['name'] ?? '');
        json_ok(['id' => $id], '分组已创建');
    }
    if ($action === 'rename') {
        album_rename((int)($_POST['id'] ?? 0), $_POST['name'] ?? '');
        op_log('分组改名', '#' . (int)($_POST['id'] ?? 0) . ' → ' . ($_POST['name'] ?? ''));
        json_ok([], '分组已改名');
    }
    if ($action === 'delete') {
        album_delete((int)($_POST['id'] ?? 0));
        op_log('删除分组', '#' . (int)($_POST['id'] ?? 0));
        json_ok([], '分组已删除，里面的图片已回到未分组');
    }
    if ($action === 'assign') {
        $raw = $_POST['ids'] ?? '';
        $ids = is_string($raw) && strpos(trim($raw), '[') === 0 ? (json_decode($raw, true) ?: []) : (is_array($raw) ? $raw : explode(',', (string)$raw));
        $n = album_assign_images($ids, (int)($_POST['album_id'] ?? 0));
        op_log('移入分组', $n . ' 张 → 分组 #' . (int)($_POST['album_id'] ?? 0));
        json_ok(['done' => $n], '已移动 ' . $n . ' 张');
    }
    json_fail('未知操作');
} catch (Throwable $e) {
    json_fail($e->getMessage());
}
