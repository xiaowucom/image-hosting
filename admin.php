<?php
/**
 * 管理后台：登录 + 图片列表 / 搜索 / 删除。
 * 演示时不要把后台账号给买家看，演示只看前台首页即可。
 */
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/helpers.php';
$config = require __DIR__ . '/config/config.php';

if (!admin_is_set()) {
    header('Location: install.php');
    exit;
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['password'])) {
    if (admin_check_password($_POST['password'])) {
        $_SESSION['imghost_admin'] = true;
        header('Location: admin.php');
        exit;
    }
    $error = '密码错误，请重试';
}
if (isset($_GET['logout'])) {
    unset($_SESSION['imghost_admin']);
    header('Location: index.php');
    exit;
}
$loggedIn = admin_logged_in();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>管理后台 - <?php echo h($config['site_name']); ?></title>
<link rel="stylesheet" href="assets/css/style.css?v=2">
</head>
<body>
<div class="wrap">
  <div class="topbar">
    <div class="logo">管理后台<span>.</span></div>
    <a class="badge" href="index.php">← 回首页</a>
  </div>

<?php if (!$loggedIn): ?>
  <div class="card" style="max-width:420px;margin:40px auto">
    <h2>管理员登录</h2>
    <?php if ($error): ?><p style="color:#e5484d;margin-bottom:10px"><?php echo h($error); ?></p><?php endif; ?>
    <?php if (isset($_GET['need_login'])): ?><p class="tip" style="margin-bottom:10px">请先登录管理员。</p><?php endif; ?>
    <form method="post">
      <input class="input" type="password" name="password" placeholder="输入管理员密码" autofocus>
      <p style="margin-top:12px"><button class="btn" type="submit">登录</button></p>
    </form>
    <p class="tip" style="margin-top:12px">忘记密码？删除 data/.admin.json 后重新打开 install.php 设置。</p>
  </div>
<?php else: ?>
  <div class="card">
    <h2>图片管理</h2>
    <div class="row">
      <input class="input" id="keyword" type="search" placeholder="按原文件名搜索…">
      <button class="btn" id="searchBtn" type="button">搜索</button>
      <a class="btn ghost" href="admin.php?logout=1">退出登录</a>
    </div>
    <div id="list" style="margin-top:14px"></div>
    <div class="pager" id="pager"></div>
  </div>
<script>
var csrf = '<?php echo h(csrf_token()); ?>';
var page = 1, keyword = '';
function load() {
  fetch('api/list.php?page=' + page + '&per=20&keyword=' + encodeURIComponent(keyword))
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (res.code !== 0) { document.getElementById('list').innerHTML = '<p class="tip">' + res.msg + '</p>'; return; }
      var d = res.data, html = '';
      if (!d.items.length) html = '<p class="tip">还没有图片，先去首页传一张吧。</p>';
      else {
        html = '<div class="admin-list">';
        d.items.forEach(function (it) {
          html += '<div class="admin-item">' +
            '<a href="' + it.url + '" target="_blank"><img src="' + it.url + '" alt=""></a>' +
            '<div class="admin-info"><div class="admin-name">' + esc(it.original_name) + '</div>' +
            '<div class="admin-url">' + esc(it.url) + '</div>' +
            '<div class="admin-meta">' + esc(it.size_text) + ' · ' + esc(it.created_at) + '</div></div>' +
            '<div class="admin-actions"><button class="btn small" onclick="copyUrl(\'' + it.url + '\',this)">复制链接</button> ' +
            '<button class="btn small danger" onclick="delImg(' + it.id + ')">删除</button></div></div>';
        });
        html += '</div>';
      }
      document.getElementById('list').innerHTML = html;
      var pages = Math.max(1, Math.ceil(d.total / d.per));
      document.getElementById('pager').innerHTML =
        '<button class="btn small ghost" ' + (page <= 1 ? 'disabled' : '') + ' onclick="gotoPage(' + (page - 1) + ')">上一页</button>' +
        '<span style="line-height:34px">第 ' + page + ' / ' + pages + ' 页，共 ' + d.total + ' 张</span>' +
        '<button class="btn small ghost" ' + (page >= pages ? 'disabled' : '') + ' onclick="gotoPage(' + (page + 1) + ')">下一页</button>';
    });
}
function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
function gotoPage(p) { page = p; load(); }
function copyUrl(u, btn) {
  if (navigator.clipboard) navigator.clipboard.writeText(u).then(function () { btn.textContent = '已复制 ✓'; setTimeout(function () { btn.textContent = '复制链接'; }, 1200); });
}
function delImg(id) {
  if (!confirm('确定删除这张图片吗？存储文件与数据库记录会一起删除。')) return;
  var fd = new FormData(); fd.append('id', id); fd.append('csrf', csrf);
  fetch('api/delete.php', { method: 'POST', body: fd })
    .then(function (r) { return r.json(); })
    .then(function (res) { alert(res.msg); load(); });
}
document.getElementById('searchBtn').addEventListener('click', function () { keyword = document.getElementById('keyword').value.trim(); page = 1; load(); });
document.getElementById('keyword').addEventListener('keydown', function (e) { if (e.key === 'Enter') { keyword = this.value.trim(); page = 1; load(); } });
load();
</script>
<?php endif; ?>
  <div class="footer">轻量图床 v1.0 · 后台仅管理员可见</div>
</div>
</body>
</html>
