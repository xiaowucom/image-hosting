<?php
/**
 * 上传接口 POST /api/upload.php
 * 表单字段：file（单个或多个，input name="file[]"）。
 * 粘贴上传：前端把剪贴板图片转成 File 后同样走这个接口。
 * 返回：{ code:0, data:[ {id,url,name,size,width,height} ] }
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
if (empty($_FILES['file'])) {
    json_fail('没有收到文件，请选择图片后上传');
}

$files = $_FILES['file'];
// 兼容单文件与多文件两种提交形式
$list = is_array($files['name']) ? $files : [
    'name' => [$files['name']], 'type' => [$files['type']],
    'tmp_name' => [$files['tmp_name']], 'error' => [$files['error']], 'size' => [$files['size']],
];
if (count($list['name']) > 10) {
    json_fail('一次最多上传 10 张图片');
}

$results = [];
$errors = [];
foreach ($list['name'] as $i => $name) {
    try {
        if (($list['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('文件上传失败（错误码 ' . ($list['error'][$i] ?? '?') . '）');
        }
        $results[] = save_uploaded_image($list['tmp_name'][$i], $name, $config);
    } catch (Throwable $e) {
        $errors[] = $name . '：' . $e->getMessage();
    }
}
if (empty($results)) {
    json_fail(implode('；', $errors) ?: '上传失败');
}
json_ok(['items' => $results, 'errors' => $errors],
    count($errors) ? '部分上传成功：' . implode('；', $errors) : '上传成功');
