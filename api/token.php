<?php
/**
 * API Token 管理接口（仅管理员 + CSRF，POST）
 * action=generate：生成新 Token（旧的立即失效），返回一次明文 token；
 * action=revoke：撤销 Token；action=info：返回掩码信息。
 * GET：返回掩码信息（不含明文）。
 */
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/api_token.php';

if (!admin_logged_in()) {
    json_fail('请先登录管理员', 1, 401);
}
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    json_ok(api_token_info());
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('仅支持 GET / POST', 1, 405);
}
if (!csrf_check($_POST['csrf'] ?? '')) {
    json_fail('安全校验失败，请刷新页面重试', 1, 403);
}
$action = trim($_POST['action'] ?? '');
if ($action === 'generate') {
    $token = api_token_generate();
    json_ok(['token' => $token, 'info' => api_token_info()], 'Token 已生成，请立即复制保存，只显示这一次');
}
if ($action === 'revoke') {
    api_token_revoke();
    json_ok(api_token_info(), 'Token 已撤销');
}
if ($action === 'info') {
    json_ok(api_token_info());
}
json_fail('未知操作');
