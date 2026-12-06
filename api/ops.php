<?php
/**
 * 后台操作记录接口（仅管理员，v1.3）
 * GET：最近 50 条记录
 * POST action=clear：清空记录
 */
require_once __DIR__ . '/../lib/auth.php';
$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/ops.php';

if (!admin_logged_in()) {
    json_fail('请先登录管理员', 1, 401);
}
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    json_ok(['items' => op_list(50)]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('仅支持 GET / POST', 1, 405);
}
if (!csrf_check($_POST['csrf'] ?? '')) {
    json_fail('安全校验失败，请刷新页面重试', 1, 403);
}
if (($_POST['action'] ?? '') === 'clear') {
    op_clear();
    json_ok([], '操作记录已清空');
}
json_fail('未知操作');
