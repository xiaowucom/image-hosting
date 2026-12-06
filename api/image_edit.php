<?php
/**
 * 单张图片编辑接口（仅管理员 + CSRF，v1.3）
 * 改名称（original_name）、备注（note）、分组（album_id），三项可只改其中一项。
 */
require_once __DIR__ . '/../lib/auth.php';
$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/albums.php';

if (!admin_logged_in()) {
    json_fail('请先登录管理员', 1, 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('仅支持 POST', 1, 405);
}
if (!csrf_check($_POST['csrf'] ?? '')) {
    json_fail('安全校验失败，请刷新页面重试', 1, 403);
}
$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    json_fail('图片不存在');
}
$row = db_get_image($id);
if (!$row) {
    json_fail('图片不存在');
}
$sets = [];
$params = [':id' => $id];
if (array_key_exists('original_name', $_POST)) {
    $name = mb_substr(trim((string)$_POST['original_name']), 0, 120);
    if ($name === '') {
        json_fail('名称不能为空');
    }
    $sets[] = 'original_name = :n';
    $params[':n'] = $name;
}
if (array_key_exists('note', $_POST)) {
    $sets[] = 'note = :note';
    $params[':note'] = mb_substr(trim((string)$_POST['note']), 0, 500);
}
if (array_key_exists('album_id', $_POST)) {
    $albumId = (int)$_POST['album_id'];
    if ($albumId !== 0) {
        $exists = db()->prepare('SELECT COUNT(*) FROM albums WHERE id = :id');
        $exists->execute([':id' => $albumId]);
        if ((int)$exists->fetchColumn() === 0) {
            json_fail('分组不存在');
        }
    }
    $sets[] = 'album_id = :a';
    $params[':a'] = $albumId;
}
if (empty($sets)) {
    json_fail('没有要改的内容');
}
$stmt = db()->prepare('UPDATE images SET ' . implode(', ', $sets) . ' WHERE id = :id');
$stmt->execute($params);
json_ok([], '已保存');
