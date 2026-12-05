<?php
/**
 * 图床首页：上传前台 v1.2。
 * 演示说明：本页是“前台”——任何人打开都只能上传和看自己刚传的图片，
 * 看不到服务器上的源码、数据库与后台。卖家演示时只给买家看这个页面即可。
 */
$config = require __DIR__ . '/config/config.php';
require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/db.php';
$installed = is_file(__DIR__ . '/data/.admin.json');
$version = is_file(__DIR__ . '/VERSION') ? trim(file_get_contents(__DIR__ . '/VERSION')) : '?';
$gallery = [];
if (!empty($config['gallery_enabled'])) {
    $gallery = db_latest_images(12);
}
?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="<?php echo h($config['dark_default'] ?? 'light'); ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo h($config['site_name']); ?> - 轻量图床</title>
<meta name="description" content="<?php echo h($config['site_desc']); ?>，支持 JPG / PNG / GIF / WebP，单张最大 <?php echo h(format_size($config['max_size'])); ?>。">
<meta property="og:title" content="<?php echo h($config['site_name']); ?> - 轻量图床">
<meta property="og:description" content="<?php echo h($config['site_desc']); ?>">
<meta property="og:type" content="website">
<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="assets/css/style.css?v=4">
</head>
<body>
<div class="wrap">
  <div class="topbar">
    <div class="logo"><?php echo h($config['site_name']); ?><span>.</span></div>
    <div class="row" style="flex:none">
      <button class="btn small ghost" type="button" onclick="toggleTheme()">🌙 深色</button>
      <a class="badge" href="admin.php">管理后台</a>
    </div>
  </div>

  <div class="hero">
    <h1>拖进来，就传好了。</h1>
    <p><?php echo h($config['site_desc']); ?> · 支持 <?php echo h(strtoupper(implode(' / ', $config['allowed_ext']))); ?>，单张最大 <?php echo h(format_size($config['max_size'])); ?>，每小时最多传 <?php echo (int)($config['upload_rate_per_hour'] ?? 50); ?> 张</p>
  </div>

  <?php if (!$installed): ?>
  <div class="card">
    <h2>还没初始化</h2>
    <p class="tip">首次使用请先打开 <b>install.php</b> 完成环境检查并设置管理员密码，之后即可正常上传。</p>
    <p style="margin-top:10px"><a class="btn" href="install.php">去初始化 →</a></p>
  </div>
  <?php endif; ?>

  <?php if (empty($config['allow_anonymous_upload'])): ?>
  <div class="card"><p class="tip">本站已关闭匿名上传，请先登录 <a href="admin.php">管理后台</a> 再上传。</p></div>
  <?php endif; ?>

  <div class="card">
    <h2>上传图片</h2>
    <div class="dropzone" id="dropzone">
      <div class="big">＋</div>
      <div><b>点击选择图片，或拖拽到这里</b></div>
      <p>支持多图批量上传 · 支持 Ctrl+V 粘贴上传 · 一次最多 <?php echo (int)($config['max_batch'] ?? 10); ?> 张</p>
      <input type="file" id="fileInput" accept="image/jpeg,image/png,image/gif,image/webp" multiple hidden>
    </div>
    <div class="preview-row" id="previewRow"></div>
    <div class="progress" id="progress"><i id="progressFill"></i></div>
    <p style="margin-top:10px"><button class="btn small danger" id="cancelBtn" type="button" style="display:none">取消上传</button></p>
    <div id="result" class="result"></div>
  </div>

  <?php if (!empty($config['allow_remote_fetch'])): ?>
  <div class="card">
    <h2>远程图片地址上传</h2>
    <div class="row">
      <textarea class="input" id="remoteUrl" rows="3" placeholder="粘贴图片直链，每行一个，可一次拉取多张，例如 https://example.com/a.jpg"></textarea>
      <button class="btn" id="fetchBtn" type="button">拉取上传</button>
    </div>
    <p class="tip" style="margin-top:10px">远程拉取会由服务器下载后重新校验与保存，不支持内网地址。</p>
  </div>
  <?php endif; ?>

  <?php if (!empty($config['my_uploads_enabled'])): ?>
  <div class="card" id="myUploadsCard">
    <h2>我的上传</h2>
    <p class="tip">你在这台浏览器上传过的图片会记在这里，刷新页面也不会丢（只存在你的浏览器里）。<button class="btn small ghost" type="button" id="clearMyUploads">清空记录</button></p>
    <div id="myUploads" class="result" style="margin-top:12px"></div>
  </div>
  <?php endif; ?>

  <?php if (!empty($config['gallery_enabled']) && $gallery): ?>
  <div class="card">
    <h2>最新图片</h2>
    <div class="gallery">
      <?php foreach ($gallery as $g): ?>
      <a href="view.php?id=<?php echo (int)$g['id']; ?>" target="_blank"><img src="<?php echo h($g['thumb_url'] ?: $g['url']); ?>" alt="<?php echo h($g['original_name']); ?>" loading="lazy"></a>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <div class="card">
    <h2>使用说明</h2>
    <p class="tip">
      1. 上传后点「复制直链 / Markdown / HTML / BBCode」，直接贴到博客、论坛、文档里就能用。<br>
      2. 图片保存在 <b>uploads / 年 / 月 /</b> 目录，文件名是随机生成的，不会暴露原文件名。<br>
      3. 同一张图重复上传只会存一份，直接返回已有图片的链接。<br>
      4. 管理图片（查看、搜索、删除）请进右上角「管理后台」，需要管理员密码。
    </p>
  </div>

  <div class="footer">Powered by 轻量图床 v<?php echo h($version); ?> · PHP + SQLite · MIT License</div>
</div>
<div class="lightbox" id="lightbox" style="display:none"><img id="lightboxImg" src="" alt=""></div>
<div class="toast" id="toast"></div>
<script>
var IMG_MAX_BATCH = <?php echo (int)($config['max_batch'] ?? 10); ?>;
var IMG_MY_UPLOADS = <?php echo !empty($config['my_uploads_enabled']) ? 'true' : 'false'; ?>;
var IMG_VIEWS_ENABLED = <?php echo !empty($config['views_enabled']) ? 'true' : 'false'; ?>;
function toggleTheme() {
  var html = document.documentElement;
  var next = html.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
  html.setAttribute('data-theme', next);
  try { localStorage.setItem('imghost_theme', next); } catch (e) {}
}
(function () { try { var s = localStorage.getItem('imghost_theme'); if (s) document.documentElement.setAttribute('data-theme', s); } catch (e) {} })();
</script>
<script src="assets/js/app.js?v=4"></script>
</body>
</html>
