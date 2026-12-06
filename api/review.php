<?php
/**
 * 上传审核接口（仅管理员 + CSRF，v1.3）
 * POST action=approve：通过一张待审核图片（公开）
 * POST action=reject：拒绝一张待审核图片（移入回收站，可恢复）
 * POST action=approve_all：通过全部待审核图片
 */
require_once __DIR__ . '/../lib/auth.php';
$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/ops.php';

if (!admin_logged_in()) {
    json_fail('请先登录管理员', 1, 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('仅支持 POST', 1, 405);
}
if (!csrf_check($_POST['csrf'] ?? '')) {
    json_fail('安全校验失败，请刷新页面重试', 1, 403);
}
$action = $_POST['action'] ?? '';
$pdo = db();
if ($action === 'approve') {
    $id = (int)($_POST['id'] ?? 0);
    $stmt = $pdo->prepare("UPDATE images SET pending = 0 WHERE id = :id AND pending = 1 AND deleted_at = ''");
    $stmt->execute([':id' => $id]);
    if ($stmt->rowCount()) op_log('审核通过', '#' . $id);
    json_ok([], $stmt->rowCount() ? '已通过审核，图片已公开' : '图片不存在或已处理');
}
if ($action === 'reject') {
    $id = (int)($_POST['id'] ?? 0);
    $stmt = $pdo->prepare("UPDATE images SET deleted_at = :t WHERE id = :id AND pending = 1 AND deleted_at = ''");
    $stmt->execute([':t' => date('Y-m-d H:i:s'), ':id' => $id]);
    if ($stmt->rowCount()) op_log('审核拒绝', '#' . $id . '（已移入回收站）');
    json_ok([], $stmt->rowCount() ? '已拒绝，图片已移入回收站' : '图片不存在或已处理');
}
if ($action === 'approve_all') {
    $n = $pdo->exec("UPDATE images SET pending = 0 WHERE pending = 1 AND deleted_at = ''");
    op_log('审核全部通过', (int)$n . ' 张');
    json_ok(['done' => (int)$n], '已全部通过（' . (int)$n . ' 张）');
}
json_fail('未知操作');
