<?php
/**
 * 安装检查页 install.php
 * 首次部署打开此页：检查 PHP 环境 → 设置管理员密码 → 自动建库。
 * 安装完成后建议删除或改名本文件（不删除也能用，但会提示已安装）。
 */
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/helpers.php';
$config = require __DIR__ . '/config/config.php';

$checks = [];
function check($name, $ok, $tip = '')
{
    global $checks;
    $checks[] = ['name' => $name, 'ok' => $ok, 'tip' => $tip];
}
check('PHP 版本 >= 7.4', version_compare(PHP_VERSION, '7.4.0', '>='),
    '当前版本：' . PHP_VERSION);
check('PDO SQLite 扩展', extension_loaded('pdo_sqlite'), '没有它就存不了图片记录');
check('GD 扩展（读图片尺寸）', extension_loaded('gd'), '建议开启');
check('Fileinfo 扩展（识别真实文件类型）', extension_loaded('fileinfo'), '必须开启');
check('cURL 扩展（远程 URL 上传）', extension_loaded('curl'), '不开启则远程上传不可用');
check('MBString 扩展', extension_loaded('mbstring'), '建议开启');
check('Zip 扩展（一键更新与备份）', extension_loaded('zip'), '建议开启');
check('uploads 目录可写', is_writable(__DIR__ . '/uploads') || @mkdir(__DIR__ . '/uploads', 0755, true),
    '请把 uploads 目录权限设为 755 或 775');
check('data 目录可写', is_writable(__DIR__ . '/data') || @mkdir(__DIR__ . '/data', 0755, true),
    '请把 data 目录权限设为 755 或 775');

$allOk = true;
foreach ($checks as $c) {
    if (!$c['ok']) $allOk = false;
}
$done = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['password'])) {
    if (!$allOk) {
        $error = '环境检查未全部通过，请先按提示修复后再设置密码。';
    } elseif (admin_is_set()) {
        $error = '已安装过管理员密码。如需重置，请先删除 data/.admin.json 再刷新本页。';
    } else {
        try {
            admin_set_password($_POST['password']);
            // 触发建库
            require_once __DIR__ . '/lib/db.php';
            db();
            $done = '安装完成！管理员密码已设置，数据库已创建。现在可以去首页上传图片了。';
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>安装 - <?php echo h($config['site_name']); ?></title>
<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="assets/css/style.css?v=4">
</head>
<body>
<div class="wrap">
  <div class="topbar"><div class="logo">安装检查<span>.</span></div><a class="badge" href="index.php">← 回首页</a></div>
  <div class="card">
    <h2>环境检查</h2>
    <table class="table">
      <?php foreach ($checks as $c): ?>
      <tr>
        <td><?php echo h($c['name']); ?></td>
        <td><?php echo $c['ok'] ? '✓ 通过' : '✗ 未通过'; ?></td>
        <td style="color:#7a6a5f"><?php echo h($c['tip']); ?></td>
      </tr>
      <?php endforeach; ?>
    </table>
    <?php if (!$allOk): ?>
      <p class="tip" style="margin-top:10px">修复方法见 README.md「常见问题」一节；虚拟主机一般在控制面板里开启对应扩展即可。</p>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2>设置管理员密码</h2>
    <?php if ($done): ?>
      <p style="color:#22a06b;font-weight:700"><?php echo h($done); ?></p>
      <p style="margin-top:12px"><a class="btn" href="index.php">去首页上传 →</a> <a class="btn ghost" href="admin.php">进管理后台 →</a></p>
      <p class="tip" style="margin-top:12px">安全提示：安装完成后建议删除或改名 install.php，避免他人重复打开。</p>
    <?php else: ?>
      <?php if (admin_is_set()): ?><p class="tip" style="margin-bottom:10px">已设置过管理员密码，无需重复安装。忘记密码请删除 data/.admin.json 后刷新本页。</p><?php endif; ?>
      <?php if ($error): ?><p style="color:#e5484d;margin-bottom:10px"><?php echo h($error); ?></p><?php endif; ?>
      <form method="post">
        <input class="input" type="password" name="password" placeholder="设置管理员密码（至少 6 位）" minlength="6" required>
        <p style="margin-top:12px"><button class="btn" type="submit">完成安装</button></p>
      </form>
      <p class="tip" style="margin-top:12px">密码只以哈希形式保存在 data/.admin.json（600 权限），代码里没有任何写死的默认密码。</p>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
