<?php
/**
 * 网站 Logo 上传接口 v1.3.3（仅管理员 + CSRF）
 * POST file=logo：校验图片（JPG/PNG/GIF/WebP，≤2MB），存到 uploads/logo.<ext>（更新时不丢，uploads/ 不会被替换），返回站内相对地址。
 * POST action=clear：删除已上传的 logo 文件。
 */
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/helpers.php';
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
$logoGlob = __DIR__ . '/../uploads/logo.*';
if (($_POST['action'] ?? '') === 'clear') {
    foreach (glob($logoGlob) as $f) {
        @unlink($f);
    }
    op_log('清除网站 Logo', '');
    json_ok([], 'Logo 已清除（记得点保存全部设置）');
}
if (empty($_FILES['logo']) || $_FILES['logo']['error'] !== UPLOAD_ERR_OK) {
    json_fail('请选择一张图片上传');
}
$file = $_FILES['logo'];
if ($file['size'] > 2 * 1024 * 1024) {
    json_fail('Logo 图片不能超过 2MB');
}
$info = @getimagesize($file['tmp_name']);
$mimeMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
if (!$info || !isset($mimeMap[$info['mime']])) {
    json_fail('只支持 JPG / PNG / GIF / WebP 图片');
}
$ext = $mimeMap[$info['mime']];
$dir = __DIR__ . '/../uploads';
if (!is_dir($dir)) {
    mkdir($dir, 0755, true);
}
foreach (glob($logoGlob) as $f) {
    @unlink($f);
}
$dest = $dir . '/logo.' . $ext;
if (!move_uploaded_file($file['tmp_name'], $dest)) {
    json_fail('保存失败，请检查 uploads 目录权限');
}
@chmod($dest, 0644);
op_log('上传网站 Logo', 'logo.' . $ext);
json_ok(['url' => 'uploads/logo.' . $ext], 'Logo 已上传（记得点保存全部设置）');
