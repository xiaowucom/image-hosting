<?php
/**
 * 远程 URL 上传接口 POST /api/fetch_url.php
 * 参数：url（图片直链）。服务器下载后按本地上传同一套规则校验与保存。
 */
require_once __DIR__ . '/../config/config.php';
$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/storage.php';
require_once __DIR__ . '/../lib/upload.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('仅支持 POST', 1, 405);
}
$url = trim($_POST['url'] ?? '');
if ($url === '') {
    json_fail('请填写图片地址');
}
try {
    $tmp = fetch_remote_image($url, $config);
    $name = basename(parse_url($url, PHP_URL_PATH) ?: 'remote.jpg');
    $result = save_uploaded_image($tmp, $name, $config);
    @unlink($tmp);
    json_ok(['items' => [$result]], '上传成功');
} catch (Throwable $e) {
    if (isset($tmp) && is_file($tmp)) {
        @unlink($tmp);
    }
    json_fail($e->getMessage());
}
