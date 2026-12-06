<?php
/**
 * 批量编辑接口 POST /api/batch_edit.php（仅管理员 + CSRF，v1.3）
 * 参数：ids（JSON 数组或逗号分隔）、csrf
 * action=assign：album_id，批量移入分组（0=移出到未分组）
 * action=rename：prefix，批量改名：原名改成“前缀-1、前缀-2…”（按 id 顺序）
 */
require_once __DIR__ . '/../lib/auth.php';
$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/albums.php';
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
    json_fail('请先勾选图片');
}
if (count($ids) > 100) {
    json_fail('一次最多批量操作 100 张');
}
$action = $_POST['action'] ?? '';
try {
    if ($action === 'assign') {
        $n = album_assign_images($ids, (int)($_POST['album_id'] ?? 0));
        op_log('批量移入分组', $n . ' 张 → 分组 #' . (int)($_POST['album_id'] ?? 0));
        json_ok(['done' => $n], '已移动 ' . $n . ' 张');
    }
    if ($action === 'rename') {
        $prefix = mb_substr(trim((string)($_POST['prefix'] ?? '')), 0, 60);
        if ($prefix === '') {
            json_fail('请填写改名前缀');
        }
        sort($ids);
        $stmt = db()->prepare('UPDATE images SET original_name = :n WHERE id = :id');
        $i = 0;
        foreach ($ids as $id) {
            $i++;
            $stmt->execute([':n' => $prefix . '-' . $i, ':id' => $id]);
        }
        op_log('批量改名', $i . ' 张，前缀：' . $prefix);
        json_ok(['done' => $i], '已改名 ' . $i . ' 张');
    }
    json_fail('未知操作');
} catch (Throwable $e) {
    json_fail($e->getMessage());
}
