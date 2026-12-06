<?php
/**
 * 上传接口 POST /api/upload.php
 * 表单字段：file（单个或多个，input name="file[]"；PicGo 也可用 image 字段）。
 * 粘贴上传：前端把剪贴板图片转成 File 后同样走这个接口。
 * 返回（默认）：{ code:0, data:[ {id,url,thumb_url,name,size,width,height} ] }
 * PicGo 兼容：加 ?format=picgo 或 format=picgo，返回 { success:true, result:[url, ...] }
 * Typora 兼容：加 ?format=typora，返回 { success:1, message:"ok", url:"第一张" }
 * 外部调用：加 api=1 参数时，若后台已生成 API Token，必须带 Token
 *   （Authorization: Bearer <token> / X-API-Token 头 / token 字段）。
 */
require_once __DIR__ . '/../lib/auth.php';
$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/storage.php';
require_once __DIR__ . '/../lib/upload.php';
require_once __DIR__ . '/../lib/api_token.php';
require_once __DIR__ . '/../lib/security.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('仅支持 POST', 1, 405);
}
api_token_require_for_external();
// v1.2：后台关了匿名上传时，网页上传只允许已登录管理员（外部 Token 工具不受影响）
$isExternal = !empty($_GET['api']) || !empty($_POST['api']);
if (!$isExternal && empty($config['allow_anonymous_upload']) && !admin_logged_in()) {
    json_fail('本站已关闭匿名上传，请先登录管理员');
}
// v1.2 上传限流：每小时每 IP 最多 N 张
list($rateOk, $rateMsg) = upload_rate_check(client_ip(), $config['upload_rate_per_hour'] ?? 50);
if (!$rateOk) {
    json_fail($rateMsg);
}
// v1.3 上传 IP 黑名单（管理员不受限）
if (!admin_logged_in() && ip_is_blocked(client_ip(), $config['ip_blacklist'] ?? '')) {
    json_fail('你的 IP 已被禁止上传');
}
// v1.3 上传审核：开了审核时，非管理员的上传先进入待审核状态
$needsReview = !empty($config['review_enabled']) && !admin_logged_in() && !$isExternal;

// 兼容 PicGo / 其他工具的文件字段名：file 优先，其次 image，再取第一个文件字段
$fileKey = null;
foreach (['file', 'image', 'img', 'upload'] as $k) {
    if (!empty($_FILES[$k])) {
        $fileKey = $k;
        break;
    }
}
if ($fileKey === null && !empty($_FILES)) {
    $keys = array_keys($_FILES);
    $fileKey = $keys[0];
}
if ($fileKey === null) {
    json_fail('没有收到文件，请选择图片后上传');
}

$files = $_FILES[$fileKey];
// 兼容单文件与多文件两种提交形式
$list = is_array($files['name']) ? $files : [
    'name' => [$files['name']], 'type' => [$files['type']],
    'tmp_name' => [$files['tmp_name']], 'error' => [$files['error']], 'size' => [$files['size']],
];
if (count($list['name']) > ($config['max_batch'] ?? 10)) {
    json_fail('一次最多上传 ' . ($config['max_batch'] ?? 10) . ' 张图片');
}

$results = [];
$errors = [];
foreach ($list['name'] as $i => $name) {
    try {
        if (($list['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('文件上传失败（错误码 ' . ($list['error'][$i] ?? '?') . '）');
        }
        // v1.2 存储配额：本次文件大小 + 已用空间超过配额时拒绝
        list($qOk, $qMsg) = storage_quota_check(db(), $config['storage_quota_mb'] ?? 0, (int)($list['size'][$i] ?? 0));
        if (!$qOk) {
            throw new RuntimeException($qMsg);
        }
        $item = save_uploaded_image($list['tmp_name'][$i], $name, $config, $needsReview);
        $results[] = $item;
        if (empty($item['duplicate'])) {
            upload_rate_hit(client_ip());
        }
    } catch (Throwable $e) {
        $errors[] = $name . '：' . $e->getMessage();
    }
}
if (empty($results)) {
    json_fail(implode('；', $errors) ?: '上传失败');
}

// PicGo / Typora 兼容格式
$format = strtolower(trim($_GET['format'] ?? $_POST['format'] ?? ''));
$urls = array_column($results, 'url');
if ($format === 'picgo') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => true, 'result' => $urls],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
if ($format === 'typora') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => 1, 'message' => 'ok', 'url' => $urls[0]],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

json_ok(['items' => $results, 'errors' => $errors],
    count($errors) ? '部分上传成功：' . implode('；', $errors) : '上传成功');
