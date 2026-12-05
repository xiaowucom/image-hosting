<?php
/**
 * 管理后台：登录 + 统计 + 图片列表 / 搜索 / 排序 / 批量删除 / API Token。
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
<link rel="stylesheet" href="assets/css/style.css?v=3">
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
  <div class="stats" id="stats">
    <div class="stat"><div class="stat-num" id="statTotal">–</div><div class="stat-label">图片总数</div></div>
    <div class="stat"><div class="stat-num" id="statSize">–</div><div class="stat-label">总占用空间</div></div>
    <div class="stat"><div class="stat-num" id="statToday">–</div><div class="stat-label">今日上传</div></div>
    <div class="stat"><div class="stat-num" id="statWeek">–</div><div class="stat-label">近 7 天上传</div></div>
  </div>

  <div class="card">
    <h2>图片管理</h2>
    <div class="row">
      <input class="input" id="keyword" type="search" placeholder="按原文件名搜索…">
      <select class="input" id="sort" style="max-width:160px;flex:none">
        <option value="date_desc">最新在前</option>
        <option value="date_asc">最早在前</option>
        <option value="size_desc">文件最大在前</option>
        <option value="size_asc">文件最小在前</option>
      </select>
      <button class="btn" id="searchBtn" type="button">搜索</button>
      <a class="btn ghost" href="admin.php?logout=1">退出登录</a>
    </div>
    <div class="batch-bar" id="batchBar" style="display:none">
      <label><input type="checkbox" id="selectAll"> 全选本页</label>
      <span id="selCount">已选 0 张</span>
      <button class="btn small" id="batchCopyBtn" type="button">批量复制直链</button>
      <button class="btn small" id="batchCopyMdBtn" type="button">批量复制 Markdown</button>
      <button class="btn small danger" id="batchDelBtn" type="button">批量删除</button>
    </div>
    <div id="list" style="margin-top:14px"></div>
    <div class="pager" id="pager"></div>
  </div>

  <div class="card">
    <h2>API Token（PicGo / Typora）</h2>
    <p class="tip">给 PicGo、Typora 等外部工具用的上传凭证。生成后只显示一次明文，请立即复制保存；重新生成会让旧 Token 立即失效。网页前台上传不受 Token 影响；外部工具带 <b>api=1</b> 调用时，已生成 Token 就必须带上它。</p>
    <p class="tip" id="tokenInfo" style="margin-top:8px">正在读取…</p>
    <p id="tokenPlain" style="display:none;margin-top:10px"><input class="input" id="tokenValue" readonly onclick="this.select()"></p>
    <p style="margin-top:12px">
      <button class="btn small" id="genTokenBtn" type="button">生成 / 重新生成 Token</button>
      <button class="btn small ghost" id="revokeTokenBtn" type="button">撤销 Token</button>
      <button class="btn small ghost" id="copyTokenBtn" type="button" style="display:none">复制 Token</button>
    </p>
    <div class="tip" style="margin-top:12px">
      <b>PicGo 配置（web-uploader 插件 / 自定义图床）：</b><br>
      API 地址：<code id="picgoUrl"></code><br>
      POST 参数名：<code>file</code>，JSON 路径：<code>$.result.0</code>，自定义请求头：<code>Authorization: Bearer 你的 Token</code><br>
      也可直接用兼容格式：地址后加 <code>?format=picgo&amp;api=1</code>，PicGo 收到 <code>{success:true, result:[url]}</code>。<br>
      <b>Typora：</b>偏好设置 → 图像 → 上传服务选 Custom Image Uploader，命令填 <code>curl -F "file=@{filepath}" "你的域名/api/upload.php?format=typora&amp;api=1" -H "Authorization: Bearer 你的 Token"</code>（需装 curl）。
    </div>
  </div>
<script>
var csrf = '<?php echo h(csrf_token()); ?>';
var page = 1, keyword = '', sort = 'date_desc';
var itemsById = {};
document.getElementById('picgoUrl').textContent = location.origin + location.pathname.replace(/admin\.php$/, '') + 'api/upload.php';
function loadStats() {
  fetch('api/stats.php').then(function (r) { return r.json(); }).then(function (res) {
    if (res.code !== 0) return;
    document.getElementById('statTotal').textContent = res.data.total;
    document.getElementById('statSize').textContent = res.data.total_size_text;
    document.getElementById('statToday').textContent = res.data.today;
    document.getElementById('statWeek').textContent = res.data.week;
  });
}
function loadTokenInfo() {
  fetch('api/token.php').then(function (r) { return r.json(); }).then(function (res) {
    var el = document.getElementById('tokenInfo');
    if (res.code !== 0 || !res.data) { el.textContent = '读取失败'; return; }
    el.textContent = res.data.exists
      ? '已生成 Token（' + res.data.prefix + '…，生成于 ' + res.data.created_at + '），明文只在生成时显示一次。'
      : '尚未生成 Token（外部工具目前无需 Token 也能上传，生成后带 api=1 的调用必须带 Token）。';
  });
}
function updateBatchBar() {
  var checked = document.querySelectorAll('.sel:checked');
  var bar = document.getElementById('batchBar');
  bar.style.display = checked.length ? 'flex' : 'none';
  document.getElementById('selCount').textContent = '已选 ' + checked.length + ' 张';
}
function selectedIds() {
  return Array.prototype.map.call(document.querySelectorAll('.sel:checked'), function (c) { return parseInt(c.value, 10); });
}
function copyText(text, btn) {
  var done = function () { if (btn) { var t = btn.textContent; btn.textContent = '已复制 ✓'; setTimeout(function () { btn.textContent = t; }, 1200); } };
  if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(text).then(done, function () { alert(text); });
  else alert(text);
}
function load() {
  fetch('api/list.php?page=' + page + '&per=20&keyword=' + encodeURIComponent(keyword) + '&sort=' + encodeURIComponent(sort))
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (res.code !== 0) { document.getElementById('list').innerHTML = '<p class="tip">' + res.msg + '</p>'; return; }
      var d = res.data, html = '';
      itemsById = {};
      d.items.forEach(function (it) { itemsById[it.id] = it; });
      if (!d.items.length) html = '<p class="tip">还没有图片，先去首页传一张吧。</p>';
      else {
        html = '<div class="admin-list">';
        d.items.forEach(function (it) {
          var thumb = it.thumb_url || it.url;
          html += '<div class="admin-item">' +
            '<input type="checkbox" class="sel" value="' + it.id + '" onchange="updateBatchBar()">' +
            '<a href="' + it.url + '" target="_blank"><img src="' + thumb + '" alt="" loading="lazy"></a>' +
            '<div class="admin-info"><div class="admin-name">' + esc(it.original_name) + '</div>' +
            '<div class="admin-url">' + esc(it.url) + '</div>' +
            '<div class="admin-meta">' + esc(it.size_text) + ' · ' + esc(it.created_at) + (it.width ? ' · ' + it.width + '×' + it.height : '') + '</div></div>' +
            '<div class="admin-actions"><button class="btn small" onclick="copyUrl(\'' + it.url + '\',this)">复制链接</button> ' +
            '<button class="btn small danger" onclick="delImg(' + it.id + ')">删除</button></div></div>';
        });
        html += '</div>';
      }
      document.getElementById('list').innerHTML = html;
      updateBatchBar();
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
  copyText(u, btn);
}
function delImg(id) {
  if (!confirm('确定删除这张图片吗？存储文件与数据库记录会一起删除。')) return;
  var fd = new FormData(); fd.append('id', id); fd.append('csrf', csrf);
  fetch('api/delete.php', { method: 'POST', body: fd })
    .then(function (r) { return r.json(); })
    .then(function (res) { alert(res.msg); load(); loadStats(); });
}
document.getElementById('searchBtn').addEventListener('click', function () { keyword = document.getElementById('keyword').value.trim(); sort = document.getElementById('sort').value; page = 1; load(); });
document.getElementById('keyword').addEventListener('keydown', function (e) { if (e.key === 'Enter') { keyword = this.value.trim(); sort = document.getElementById('sort').value; page = 1; load(); } });
document.getElementById('sort').addEventListener('change', function () { sort = this.value; page = 1; load(); });
document.getElementById('selectAll').addEventListener('change', function () {
  var boxes = document.querySelectorAll('.sel');
  for (var i = 0; i < boxes.length; i++) boxes[i].checked = this.checked;
  updateBatchBar();
});
document.getElementById('batchCopyBtn').addEventListener('click', function () {
  var ids = selectedIds(); if (!ids.length) return;
  copyText(ids.map(function (id) { return itemsById[id].url; }).join('\n'), this);
});
document.getElementById('batchCopyMdBtn').addEventListener('click', function () {
  var ids = selectedIds(); if (!ids.length) return;
  copyText(ids.map(function (id) { return '![](' + itemsById[id].url + ')'; }).join('\n'), this);
});
document.getElementById('batchDelBtn').addEventListener('click', function () {
  var ids = selectedIds(); if (!ids.length) return;
  if (!confirm('确定删除选中的 ' + ids.length + ' 张图片吗？存储文件与数据库记录会一起删除。')) return;
  var fd = new FormData(); fd.append('ids', JSON.stringify(ids)); fd.append('csrf', csrf);
  fetch('api/batch_delete.php', { method: 'POST', body: fd })
    .then(function (r) { return r.json(); })
    .then(function (res) { alert(res.msg); load(); loadStats(); });
});
document.getElementById('genTokenBtn').addEventListener('click', function () {
  if (!confirm('生成新 Token 会让旧 Token 立即失效，确定继续吗？')) return;
  var fd = new FormData(); fd.append('action', 'generate'); fd.append('csrf', csrf);
  fetch('api/token.php', { method: 'POST', body: fd })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (res.code !== 0) { alert(res.msg); return; }
      document.getElementById('tokenValue').value = res.data.token;
      document.getElementById('tokenPlain').style.display = 'block';
      document.getElementById('copyTokenBtn').style.display = 'inline-block';
      alert(res.msg);
      loadTokenInfo();
    });
});
document.getElementById('revokeTokenBtn').addEventListener('click', function () {
  if (!confirm('撤销后所有用该 Token 的外部工具都会上传失败，确定撤销吗？')) return;
  var fd = new FormData(); fd.append('action', 'revoke'); fd.append('csrf', csrf);
  fetch('api/token.php', { method: 'POST', body: fd })
    .then(function (r) { return r.json(); })
    .then(function (res) { alert(res.msg); document.getElementById('tokenPlain').style.display = 'none'; document.getElementById('copyTokenBtn').style.display = 'none'; loadTokenInfo(); });
});
document.getElementById('copyTokenBtn').addEventListener('click', function () {
  copyText(document.getElementById('tokenValue').value, this);
});
loadStats();
loadTokenInfo();
load();
</script>
<?php endif; ?>
  <div class="footer">轻量图床 v1.1 · 后台仅管理员可见</div>
</div>
</body>
</html>
