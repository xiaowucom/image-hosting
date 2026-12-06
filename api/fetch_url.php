<?php
/**
 * 远程 URL 上传接口 POST /api/fetch_url.php
 * 参数：url（单个）或 urls（多行文本 / JSON 数组，v1.2 批量拉取）。
 * 服务器下载后按本地上传同一套规则校验与保存。
 */
require_once __DIR__ . '/../lib/auth.php';
$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/storage.php';
require_once __DIR__ . '/../lib/upload.php';
require_once __DIR__ . '/../lib/security.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('仅支持 POST', 1, 405);
}
if (empty($config['allow_remote_fetch'])) {
    json_fail('本站已关闭远程图片拉取');
}
if (empty($config['allow_anonymous_upload']) && !admin_logged_in()) {
    json_fail('本站已关闭匿名上传，请先登录管理员');
}
list($rateOk, $rateMsg) = upload_rate_check(client_ip(), $config['upload_rate_per_hour'] ?? 50);
if (!$rateOk) {
    json_fail($rateMsg);
}
// v1.3 上传 IP 黑名单（管理员不受限）
if (!admin_logged_in() && ip_is_blocked(client_ip(), $config['ip_blacklist'] ?? '')) {
    json_fail('你的 IP 已被禁止上传');
}
// v1.3 上传审核：开了审核时，非管理员的拉取先进入待审核状态
$needsReview = !empty($config['review_enabled']) && !admin_logged_in();

$urls = [];
if (!empty($_POST['urls'])) {
    $raw = $_POST['urls'];
    if (is_string($raw) && strpos(trim($raw), '[') === 0) {
        $urls = json_decode($raw, true) ?: [];
    } elseif (is_array($raw)) {
        $urls = $raw;
    } else {
        $urls = preg_split('/[\r\n,]+/', (string)$raw);
    }
} elseif (!empty($_POST['url'])) {
    $urls = [$_POST['url']];
}
$urls = array_values(array_unique(array_filter(array_map('trim', $urls))));
if (empty($urls)) {
    json_fail('请填写图片地址');
}
if (count($urls) > ($config['max_batch'] ?? 10)) {
    json_fail('一次最多拉取 ' . ($config['max_batch'] ?? 10) . ' 个地址');
}

$results = [];
$errors = [];
foreach ($urls as $url) {
    try {
        $tmp = fetch_remote_image($url, $config);
        $name = basename(parse_url($url, PHP_URL_PATH) ?: 'remote.jpg');
        $item = save_uploaded_image($tmp, $name, $config, $needsReview);
        @unlink($tmp);
        $results[] = $item;
        if (empty($item['duplicate'])) {
            upload_rate_hit(client_ip());
        }
    } catch (Throwable $e) {
        if (isset($tmp) && is_file($tmp)) {
            @unlink($tmp);
        }
        $errors[] = $url . '：' . $e->getMessage();
    }
}
if (empty($results)) {
    json_fail(implode('；', $errors) ?: '拉取失败');
}
json_ok(['items' => $results, 'errors' => $errors],
    count($errors) ? '部分拉取成功：' . implode('；', $errors) : '上传成功');
