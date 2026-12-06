<?php
/**
 * 存储迁移接口（仅管理员 + CSRF，v1.3）
 * GET：返回当前迁移状态（无状态时 total=0）
 * POST action=start：开始迁移（from, to, delete_source, auto_switch）
 * POST action=step：搬下一批（5 张）
 * POST action=cancel：取消正在进行的迁移
 */
require_once __DIR__ . '/../lib/auth.php';
$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/migration.php';
require_once __DIR__ . '/../lib/ops.php';

if (!admin_logged_in()) {
    json_fail('请先登录管理员', 1, 401);
}
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $state = migrate_load_state();
    json_ok($state ?: ['status' => 'none', 'total' => 0, 'done' => 0, 'ok' => 0, 'fail' => 0]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('仅支持 GET / POST', 1, 405);
}
if (!csrf_check($_POST['csrf'] ?? '')) {
    json_fail('安全校验失败，请刷新页面重试', 1, 403);
}
$action = $_POST['action'] ?? '';
try {
    if ($action === 'start') {
        $from = $_POST['from'] ?? $config['storage'];
        $to = $_POST['to'] ?? '';
        $state = migrate_start($from, $to, !empty($_POST['delete_source']), !empty($_POST['auto_switch']), $config);
        op_log('存储迁移开始', $from . ' → ' . $to . '，共 ' . $state['total'] . ' 张');
        json_ok($state, '迁移已开始，共 ' . $state['total'] . ' 张图');
    }
    if ($action === 'step') {
        $state = migrate_step(5, $config);
        if (!$state) {
            json_fail('没有进行中的迁移');
        }
        json_ok($state);
    }
    if ($action === 'cancel') {
        $state = migrate_cancel();
        json_ok($state ?: [], '迁移已取消，已搬完的图不会搬回去');
    }
    json_fail('未知操作');
} catch (Throwable $e) {
    json_fail($e->getMessage());
}
