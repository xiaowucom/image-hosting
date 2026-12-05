<?php
http_response_code(404);
$config = require __DIR__ . '/config/config.php';
require_once __DIR__ . '/lib/helpers.php';
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>页面不存在 - <?php echo h($config['site_name']); ?></title>
<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="assets/css/style.css?v=4">
</head>
<body>
<div class="wrap" style="text-align:center;padding-top:80px">
  <div class="card" style="max-width:480px;margin:0 auto">
    <h1 style="font-size:48px">404</h1>
    <p class="tip" style="margin-top:10px">这个页面不存在，可能是图片链接写错了，或者图片已经被删除了。</p>
    <p style="margin-top:16px"><a class="btn" href="index.php">回首页传图 →</a></p>
  </div>
  <div class="footer">Powered by 轻量图床 v<?php echo h(is_file(__DIR__ . '/VERSION') ? trim(file_get_contents(__DIR__ . '/VERSION')) : '?'); ?> · PHP + SQLite · MIT License</div>
</div>
</body>
</html>
