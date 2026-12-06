<?php
/**
 * 后台设置接口（仅管理员）
 * GET：返回当前设置（密钥只返回“是否已填”，不回显明文）
 * POST action=save：保存设置（CSRF）
 * POST action=change_password：改管理员密码（CSRF，需当前密码）
 */
require_once __DIR__ . '/../lib/auth.php';
$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/settings.php';
require_once __DIR__ . '/../lib/hotlink.php';

if (!admin_logged_in()) {
    json_fail('请先登录管理员', 1, 401);
}
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $s = settings_get_all();
    $s['oss_access_key_secret'] = '';
    $s['cos_secret_key'] = '';
    $s['oss_secret_set'] = settings_get('oss_access_key_secret') !== '';
    $s['cos_secret_set'] = settings_get('cos_secret_key') !== '';
    $s['hotlink_nginx'] = hotlink_nginx_snippet($config);
    json_ok($s);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('仅支持 GET / POST', 1, 405);
}
if (!csrf_check($_POST['csrf'] ?? '')) {
    json_fail('安全校验失败，请刷新页面重试', 1, 403);
}
$action = $_POST['action'] ?? 'save';
require_once __DIR__ . '/../lib/ops.php';
if ($action === 'change_password') {
    try {
        admin_change_password($_POST['old_password'] ?? '', $_POST['new_password'] ?? '');
        op_log('修改管理员密码', '');
        json_ok([], '密码已修改，下次请用新密码登录');
    } catch (Throwable $e) {
        json_fail($e->getMessage());
    }
}
$input = [];
$fullSave = ($_POST['full'] ?? '') === '1'; // v1.3.3：后台保存页会发 full=1 表示“全量保存”，缺失的开关才按“关”处理；
// 不带 full 标记的局部调用不碰开关，避免只改一项就把其他开关全关掉。
foreach (array_keys(settings_defaults()) as $k) {
    if (array_key_exists($k, $_POST)) {
        $input[$k] = $_POST[$k];
    } elseif ($fullSave && in_array($k, ['convert_webp', 'gallery_enabled', 'views_enabled', 'my_uploads_enabled', 'allow_remote_fetch', 'allow_anonymous_upload', 'hotlink_enabled', 'review_enabled'], true)) {
        $input[$k] = false; // 复选框没勾 = 关（仅全量保存时）
    }
}
settings_save($input);
op_log('保存设置', '');
json_ok([], '设置已保存');
