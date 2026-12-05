<?php
/**
 * 图床首页：上传前台。
 * 演示说明：本页是“前台”——任何人打开都只能上传和看自己刚传的图片，
 * 看不到服务器上的源码、数据库与后台。卖家演示时只给买家看这个页面即可。
 */
$config = require __DIR__ . '/config/config.php';
require_once __DIR__ . '/lib/helpers.php';
$installed = is_file(__DIR__ . '/data/.admin.json');
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo h($config['site_name']); ?> - 轻量图床</title>
<link rel="stylesheet" href="assets/css/style.css?v=2">
</head>
<body>
<div class="wrap">
  <div class="topbar">
    <div class="logo"><?php echo h($config['site_name']); ?><span>.</span></div>
    <a class="badge" href="admin.php">管理后台</a>
  </div>

  <div class="hero">
    <h1>拖进来，就传好了。</h1>
    <p><?php echo h($config['site_desc']); ?> · 支持 JPG / PNG / GIF / WebP，单张最大 <?php echo h(format_size($config['max_size'])); ?></p>
  </div>

  <?php if (!$installed): ?>
  <div class="card">
    <h2>还没初始化</h2>
    <p class="tip">首次使用请先打开 <b>install.php</b> 完成环境检查并设置管理员密码，之后即可正常上传。</p>
    <p style="margin-top:10px"><a class="btn" href="install.php">去初始化 →</a></p>
  </div>
  <?php endif; ?>

  <div class="card">
    <h2>上传图片</h2>
    <div class="dropzone" id="dropzone">
      <div class="big">＋</div>
      <div><b>点击选择图片，或拖拽到这里</b></div>
      <p>支持多图批量上传 · 支持 Ctrl+V 粘贴上传 · 一次最多 10 张</p>
      <input type="file" id="fileInput" accept="image/jpeg,image/png,image/gif,image/webp" multiple hidden>
    </div>
    <div class="progress" id="progress"><i id="progressFill"></i></div>
    <div id="result" class="result"></div>
  </div>

  <div class="card">
    <h2>远程图片地址上传</h2>
    <div class="row">
      <input class="input" id="remoteUrl" type="url" placeholder="粘贴图片直链，例如 https://example.com/a.jpg">
      <button class="btn" id="fetchBtn" type="button">拉取上传</button>
    </div>
    <p class="tip" style="margin-top:10px">远程拉取会由服务器下载后重新校验与保存，不支持内网地址。</p>
  </div>

  <div class="card">
    <h2>使用说明</h2>
    <p class="tip">
      1. 上传后点「复制直链 / Markdown / HTML / BBCode」，直接贴到博客、论坛、文档里就能用。<br>
      2. 图片保存在 <b>uploads / 年 / 月 /</b> 目录，文件名是随机生成的，不会暴露原文件名。<br>
      3. 管理图片（查看、搜索、删除）请进右上角「管理后台」，需要管理员密码。
    </p>
  </div>

  <div class="footer">Powered by 轻量图床 v1.0 · PHP + SQLite · MIT License</div>
</div>
<script src="assets/js/app.js"></script>
</body>
</html>
