<?php
/**
 * 管理后台 v1.2：登录限流 + 标签页（总览 / 图片 / 回收站 / 设置 / 系统）
 * + 后台设置页 + 一键更新 + 备份恢复 + 健康检查 + 登录日志 + 改密码。
 */
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/security.php';
$config = require __DIR__ . '/config/config.php';

if (!admin_is_set()) {
    header('Location: install.php');
    exit;
}
$error = '';
$ip = client_ip();
$lockRemain = login_lock_remaining($ip, $config['login_max_attempts'] ?? 5, $config['login_lock_minutes'] ?? 15);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['password'])) {
    if ($lockRemain > 0) {
        $error = '密码试错太多次，已锁定，请 ' . ceil($lockRemain / 60) . ' 分钟后再试';
    } elseif (admin_check_password($_POST['password'])) {
        $_SESSION['imghost_admin'] = true;
        login_record_success($ip);
        login_log($ip, true);
        header('Location: admin.php');
        exit;
    } else {
        $rec = login_record_fail($ip, $config['login_max_attempts'] ?? 5, $config['login_lock_minutes'] ?? 15);
        login_log($ip, false, '密码错误');
        $error = ($rec['locked_until'] ?? 0) > time()
            ? '密码错误次数过多，已锁定 ' . ($config['login_lock_minutes'] ?? 15) . ' 分钟'
            : '密码错误，请重试（连续错 ' . ($config['login_max_attempts'] ?? 5) . ' 次将锁定）';
    }
}
if (isset($_GET['logout'])) {
    unset($_SESSION['imghost_admin']);
    header('Location: index.php');
    exit;
}
$loggedIn = admin_logged_in();
$version = is_file(__DIR__ . '/VERSION') ? trim(file_get_contents(__DIR__ . '/VERSION')) : '?';
?>
<!DOCTYPE html>
<?php $layoutAdmin = !empty($config['theme_admin']) ? $config['theme_admin'] : ($config['theme_default'] ?? 'minimal'); ?>
<html lang="zh-CN" data-theme="<?php echo h($config['dark_default'] ?? 'light'); ?>" data-layout="<?php echo h($layoutAdmin); ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>管理后台 - <?php echo h($config['site_name']); ?></title>
<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="assets/css/style.css?v=6">
<link rel="stylesheet" href="assets/css/themes.css?v=3">
</head>
<body>
<div class="wrap">
  <div class="topbar">
    <div class="logo">管理后台<span>.</span></div>
    <div class="row" style="flex:none">
      <button class="btn small ghost theme-btn" type="button" id="themeBtn" onclick="toggleTheme()"><span class="theme-ico" id="themeIco"></span><span id="themeTxt">深色</span></button>
      <a class="badge" href="index.php">← 回首页</a>
    </div>
  </div>

<?php if (!$loggedIn): ?>
  <div class="card" style="max-width:420px;margin:40px auto">
    <h2>管理员登录</h2>
    <?php if ($error): ?><p style="color:#e5484d;margin-bottom:10px"><?php echo h($error); ?></p><?php endif; ?>
    <?php if (isset($_GET['need_login'])): ?><p class="tip" style="margin-bottom:10px">请先登录管理员。</p><?php endif; ?>
    <form method="post">
      <input class="input" type="password" name="password" placeholder="输入管理员密码" autofocus <?php echo $lockRemain > 0 ? 'disabled' : ''; ?>>
      <p style="margin-top:12px"><button class="btn" type="submit" <?php echo $lockRemain > 0 ? 'disabled' : ''; ?>>登录</button></p>
    </form>
    <p class="tip" style="margin-top:12px">忘记密码？删除 data/.admin.json 后重新打开 install.php 设置。</p>
  </div>
<?php else: ?>
  <div class="tabs" id="tabs">
    <button class="tab active" data-tab="overview" type="button">总览</button>
    <button class="tab" data-tab="images" type="button">图片</button>
    <button class="tab" data-tab="trash" type="button">回收站 <span id="trashCount"></span></button>
    <button class="tab" data-tab="settings" type="button">设置</button>
    <button class="tab" data-tab="system" type="button">系统</button>
  </div>

  <!-- 总览 -->
  <div class="tabpage" id="tab-overview">
    <div id="updateBanner" class="update-banner" style="display:none">
      <div><b>有新版本 <span id="updateBannerVer"></span> 可更新</b><span class="tip" id="updateBannerNotes" style="margin-left:8px"></span></div>
      <button class="btn small" type="button" onclick="switchTab('system')">去更新</button>
    </div>
    <div class="stats" id="stats">
      <div class="stat"><div class="stat-num" id="statTotal">–</div><div class="stat-label">图片总数</div></div>
      <div class="stat"><div class="stat-num" id="statSize">–</div><div class="stat-label">总占用空间</div></div>
      <div class="stat"><div class="stat-num" id="statToday">–</div><div class="stat-label">今日上传</div></div>
      <div class="stat"><div class="stat-num" id="statWeek">–</div><div class="stat-label">近 7 天上传</div></div>
      <div class="stat"><div class="stat-num" id="statViews">–</div><div class="stat-label">总浏览量</div></div>
      <div class="stat"><div class="stat-num" id="statTrash">–</div><div class="stat-label">回收站</div></div>
    </div>
    <div class="card" id="diskCard">
      <h2>系统存储容量</h2>
      <div class="disk-bar"><div class="disk-fill" id="diskFill" style="width:0%"></div></div>
      <p class="tip" id="diskText">加载中…</p>
    </div>
    <div class="card">
      <h2>近 7 天上传趋势</h2>
      <div class="chart" id="chart"><p class="tip">加载中…</p></div>
    </div>
    <div class="card">
      <h2>版本</h2>
      <p class="tip">当前版本 <b>v<?php echo h($version); ?></b> · <span id="updateHint">正在检查更新…</span></p>
      <p style="margin-top:10px"><button class="btn small" type="button" onclick="switchTab('system')">去系统页更新 →</button>
      <a class="btn small ghost" href="admin.php?logout=1">退出登录</a></p>
    </div>
  </div>

  <!-- 图片 -->
  <div class="tabpage" id="tab-images" style="display:none">
    <div class="card">
      <h2>图片管理</h2>
      <div class="row">
        <input class="input" id="keyword" type="search" placeholder="按原文件名 / 备注搜索…">
        <select class="input" id="albumFilter" style="max-width:150px;flex:none">
          <option value="-1">全部分组</option>
          <option value="0">未分组</option>
        </select>
        <select class="input" id="dateFilter" style="max-width:130px;flex:none">
          <option value="">全部日期</option>
          <option value="today">今天</option>
          <option value="week">近 7 天</option>
          <option value="month">近 30 天</option>
        </select>
        <select class="input" id="sizeFilter" style="max-width:130px;flex:none">
          <option value="">全部大小</option>
          <option value="small">&lt; 100KB</option>
          <option value="medium">100KB - 1MB</option>
          <option value="large">1 - 5MB</option>
          <option value="huge">&gt; 5MB</option>
        </select>
        <select class="input" id="sort" style="max-width:170px;flex:none">
          <option value="date_desc">最新在前</option>
          <option value="date_asc">最早在前</option>
          <option value="size_desc">文件最大在前</option>
          <option value="size_asc">文件最小在前</option>
          <option value="views_desc">浏览最多在前</option>
        </select>
        <select class="input" id="perSel" style="max-width:110px;flex:none">
          <option value="20">每页 20</option>
          <option value="50">每页 50</option>
          <option value="100">每页 100</option>
        </select>
        <button class="btn" id="searchBtn" type="button">搜索</button>
      </div>
      <div class="batch-bar" id="batchBar" style="display:none">
        <label><input type="checkbox" id="selectAll"> 全选本页</label>
        <span id="selCount">已选 0 张</span>
        <button class="btn small" id="batchCopyBtn" type="button">批量复制直链</button>
        <button class="btn small" id="batchCopyMdBtn" type="button">批量复制 Markdown</button>
        <select class="input" id="batchAlbumSel" style="max-width:150px;flex:none;padding:4px 8px">
          <option value="">移入分组…</option>
          <option value="0">未分组</option>
        </select>
        <button class="btn small" id="batchMoveBtn" type="button">移动</button>
        <button class="btn small" id="batchRenameBtn" type="button">批量改名</button>
        <button class="btn small danger" id="batchDelBtn" type="button">批量移入回收站</button>
      </div>
      <div id="list" style="margin-top:14px"></div>
      <div class="pager" id="pager"></div>
    </div>
    <div class="card" id="reviewCard">
      <h2>待审核 <span class="tip" id="reviewCount"></span></h2>
      <p class="tip">开了“访客上传先审核”后，访客传的图先到这里，管理员通过后才公开。</p>
      <div id="reviewList" style="margin-top:10px"><p class="tip">加载中…</p></div>
      <p style="margin-top:10px"><button class="btn small" id="approveAllBtn" type="button">全部通过</button></p>
    </div>
    <div class="card">
      <h2>相册分组</h2>
      <div id="albumList"><p class="tip">加载中…</p></div>
      <div class="row" style="margin-top:12px">
        <input class="input" id="newAlbumName" placeholder="新分组名，最多 30 字" maxlength="30">
        <button class="btn small" id="createAlbumBtn" type="button">新建分组</button>
      </div>
    </div>
  </div>

  <!-- 回收站 -->
  <div class="tabpage" id="tab-trash" style="display:none">
    <div class="card">
      <h2>回收站</h2>
      <p class="tip">删除的图片先放这里，<?php echo (int)($config['recycle_days'] ?? 30); ?> 天后自动彻底删除（可在设置里改天数）。恢复后图片回到图片列表。</p>
      <p style="margin-top:10px"><button class="btn small danger" id="purgeTrashBtn" type="button">清理已过期的回收站图片</button></p>
      <div class="batch-bar" id="trashBar" style="display:none">
        <label><input type="checkbox" id="selectAllTrash"> 全选本页</label>
        <span id="trashSelCount">已选 0 张</span>
        <button class="btn small" id="batchRestoreBtn" type="button">批量恢复</button>
        <button class="btn small danger" id="batchHardDelBtn" type="button">批量彻底删除</button>
      </div>
      <div id="trashList" style="margin-top:14px"></div>
      <div class="pager" id="trashPager"></div>
    </div>
  </div>

  <!-- 设置 -->
  <div class="tabpage" id="tab-settings" style="display:none">
    <div class="card">
      <h2>站点设置</h2>
      <div class="form-grid">
        <label>站点名称<input class="input" id="set_site_name"></label>
        <label>站点副标题<input class="input" id="set_site_desc"></label>
      </div>
      <div style="margin-top:12px">
        <label>网站 Logo（留空显示站点名称）
          <input class="input" id="set_site_logo" placeholder="粘贴图片链接，或点下面上传">
        </label>
        <div class="logo-row" style="margin-top:8px">
          <input class="input" type="file" id="logoFile" accept="image/jpeg,image/png,image/gif,image/webp" style="flex:1;min-width:180px">
          <button class="btn small" id="uploadLogoBtn" type="button">上传 Logo</button>
          <button class="btn small ghost" id="clearLogoBtn" type="button">清除 Logo</button>
        </div>
        <p class="tip" style="margin-top:8px">上传或填链接后，记得点底部“保存全部设置”才生效；Logo 图片存在 uploads/ 里，更新版本不会丢。</p>
        <p style="margin-top:8px"><img id="logoPreview" style="display:none;max-height:56px;max-width:220px;border:2px solid var(--ink);border-radius:8px;background:#fff" alt="Logo 预览"></p>
      </div>
    </div>
    <div class="card">
      <h2>外观</h2>
      <div class="form-grid">
        <label>默认深浅
          <select class="input" id="set_dark_default">
            <option value="light">浅色</option>
            <option value="dark">深色</option>
          </select>
        </label>
        <label>默认布局主题
          <select class="input" id="set_theme_default">
            <option value="minimal">谷歌风（简约版，默认）</option>
            <option value="apple">苹果风</option>
            <option value="sakura">樱花风</option>
            <option value="midnight">暗夜风</option>
          </select>
        </label>
        <label>前台布局主题
          <select class="input" id="set_theme_front">
            <option value="">跟随默认</option>
            <option value="minimal">谷歌风</option>
            <option value="apple">苹果风</option>
            <option value="sakura">樱花风</option>
            <option value="midnight">暗夜风</option>
          </select>
        </label>
        <label>后台布局主题
          <select class="input" id="set_theme_admin">
            <option value="">跟随默认</option>
            <option value="minimal">谷歌风</option>
            <option value="apple">苹果风</option>
            <option value="sakura">樱花风</option>
            <option value="midnight">暗夜风</option>
          </select>
        </label>
      </div>
      <p class="tip" style="margin-top:10px">默认主题改了，前台和后台一起变；前台/后台两项可以各自单独改（留空=跟随默认）。</p>
      <p class="hint">主题只在后台设置，前台没有切换入口；深色模式是独立开关，不受布局主题影响。</p>
    </div>
    <div class="card">
      <h2>上传设置</h2>
      <div class="form-grid">
        <label>单张最大（MB）<input class="input" type="number" id="set_max_size_mb" min="1" max="100"></label>
        <label>一次最多传几张<input class="input" type="number" id="set_max_batch" min="1" max="20"></label>
        <label>允许上传类型（逗号分隔）<input class="input" id="set_allowed_ext"></label>
        <label>每小时每 IP 最多传几张（0=不限）<input class="input" type="number" id="set_upload_rate_per_hour" min="0" max="10000"></label>
        <label>存储配额（MB，0=不限）<input class="input" type="number" id="set_storage_quota_mb" min="0"></label>
        <label>回收站保留天数<input class="input" type="number" id="set_recycle_days" min="1" max="365"></label>
      </div>
      <div class="check-row">
        <label><input type="checkbox" id="set_allow_anonymous_upload"> 允许匿名上传（关了之后只有管理员能传）</label>
        <label><input type="checkbox" id="set_allow_remote_fetch"> 允许远程图片拉取</label>
      </div>
      <div class="form-grid" style="margin-top:10px">
        <label>上传页规则提示（留空不显示）
          <textarea class="input" id="set_upload_rules" rows="2"></textarea>
        </label>
      </div>
    </div>
    <div class="card">
      <h2>图片处理</h2>
      <div class="form-grid">
        <label>缩略图最长边（px）<input class="input" type="number" id="set_thumb_width" min="120" max="800"></label>
        <label>中图最长边（px，200-2000）<input class="input" type="number" id="set_medium_width" min="200" max="2000"></label>
        <label>缩略图质量（0-100）<input class="input" type="number" id="set_thumb_quality" min="10" max="100"></label>
        <label>原图压缩质量（0-100）<input class="input" type="number" id="set_compress_quality" min="10" max="100"></label>
      </div>
      <div class="check-row"><label><input type="checkbox" id="set_convert_webp"> JPG / PNG 自动转 WebP 压缩（GIF 不转）</label></div>
    </div>
    <div class="card">
      <h2>存储设置</h2>
      <div class="form-grid">
        <label>存储方式
          <select class="input" id="set_storage">
            <option value="local">本地存储</option>
            <option value="oss">阿里云 OSS</option>
            <option value="cos">腾讯云 COS</option>
          </select>
        </label>
      </div>
      <div id="ossFields" class="form-grid" style="margin-top:10px">
        <label>OSS Endpoint<input class="input" id="set_oss_endpoint" placeholder="oss-cn-hangzhou.aliyuncs.com"></label>
        <label>OSS Bucket<input class="input" id="set_oss_bucket"></label>
        <label>OSS AccessKeyId<input class="input" id="set_oss_access_key_id"></label>
        <label>OSS AccessKeySecret（留空不改）<input class="input" type="password" id="set_oss_access_key_secret" autocomplete="off"></label>
        <label>OSS 自定义域名（可选）<input class="input" id="set_oss_custom_domain"></label>
      </div>
      <div id="cosFields" class="form-grid" style="margin-top:10px">
        <label> COS Region<input class="input" id="set_cos_region" placeholder="ap-guangzhou"></label>
        <label>COS Bucket（bucketname-1234567890）<input class="input" id="set_cos_bucket"></label>
        <label>COS SecretId<input class="input" id="set_cos_secret_id"></label>
        <label>COS SecretKey（留空不改）<input class="input" type="password" id="set_cos_secret_key" autocomplete="off"></label>
        <label>COS 自定义域名（可选）<input class="input" id="set_cos_custom_domain"></label>
      </div>
      <p style="margin-top:12px"><button class="btn small ghost" id="testStorageBtn" type="button">测试存储连接</button> <span class="tip" id="storageTestResult"></span></p>
      <h2 style="margin-top:18px">存储迁移</h2>
      <p class="tip">把老图搬到另一个存储（含缩略图和回收站里的图）。</p>
      <p class="hint">先点“保存全部设置”再迁移，迁移用的是已保存的存储配置。</p>
      <div class="form-grid" style="margin-top:10px">
        <label>从
          <select class="input" id="migFrom">
            <option value="local">本地存储</option>
            <option value="oss">阿里云 OSS</option>
            <option value="cos">腾讯云 COS</option>
          </select>
        </label>
        <label>搬到
          <select class="input" id="migTo">
            <option value="local">本地存储</option>
            <option value="oss">阿里云 OSS</option>
            <option value="cos">腾讯云 COS</option>
          </select>
        </label>
      </div>
      <div class="check-row"><label><input type="checkbox" id="migDelete" checked> 搬完删除原文件</label></div>
      <div class="check-row"><label><input type="checkbox" id="migSwitch" checked> 搬完自动切换存储方式</label></div>
      <p style="margin-top:10px"><button class="btn small" id="migStartBtn" type="button">开始迁移</button>
      <button class="btn small ghost" id="migCancelBtn" type="button" style="display:none">取消迁移</button></p>
      <div id="migProgress" style="margin-top:10px;display:none">
        <div class="progress"><div class="progress-bar" id="migBar" style="width:0%"></div></div>
        <p class="tip" id="migStatus" style="margin-top:6px"></p>
        <div id="migFails" class="tip" style="margin-top:6px"></div>
      </div>
    </div>
    <div class="card">
      <h2>功能开关</h2>
      <div class="check-row">
        <label><input type="checkbox" id="set_gallery_enabled"> 开启公开画廊（首页展示最新图片）</label>
        <label><input type="checkbox" id="set_views_enabled"> 开启访问统计（站内浏览计数）</label>
        <label><input type="checkbox" id="set_my_uploads_enabled"> 开启“我的上传”（访客找回自己传过的图）</label>
      </div>
    </div>
    <div class="card">
      <h2>安全设置</h2>
      <h3>登录保护</h3>
      <div class="form-grid">
        <label>登录连续错几次锁定<input class="input" type="number" id="set_login_max_attempts" min="3" max="20"></label>
        <label>锁定分钟数<input class="input" type="number" id="set_login_lock_minutes" min="1" max="1440"></label>
      </div>
      <p class="tip" style="margin-top:8px">锁定后该 IP 在锁定时长内无法再试密码；登录记录在“系统”页查看。</p>
      <h3 style="margin-top:18px">管理员密码</h3>
      <div class="form-grid">
        <label>当前密码<input class="input" type="password" id="oldPassword" autocomplete="off"></label>
        <label>新密码（至少 6 位）<input class="input" type="password" id="newPassword" autocomplete="off"></label>
      </div>
      <p style="margin-top:10px"><button class="btn small" id="changePwdBtn" type="button">修改密码</button> <span class="tip">改完立即生效，下次登录用新密码。</span></p>
      <h3 style="margin-top:18px">防盗链</h3>
      <div class="check-row">
        <label><input type="checkbox" id="set_hotlink_enabled"> 开启防盗链（外站引用本站图片时拦掉）</label>
      </div>
      <div class="form-grid" style="margin-top:10px">
        <label>防盗链白名单域名（逗号分隔，空 Referer 直接访问不受限）
          <input class="input" id="set_hotlink_domains" placeholder="例如：blog.example.com">
        </label>
      </div>
      <details class="tip" style="margin-top:12px">
        <summary><b>直接图片地址的防盗链配置（点开，nginx 用）</b></summary>
        <span>上面的开关只能拦住 view.php 链接；别人直接贴图片地址（/uploads/...）时，要靠服务器配置。下面是按本站生成的配置，加到 nginx 里并重载后生效：</span>
        <pre id="hotlinkNginx" style="white-space:pre-wrap;margin-top:8px"></pre>
        <button class="btn small ghost" type="button" id="copyNginxBtn">复制配置</button>
      </details>
      <h3 style="margin-top:18px">上传审核</h3>
      <div class="check-row">
        <label><input type="checkbox" id="set_review_enabled"> 访客上传先审核（管理员通过后才公开）</label>
      </div>
      <p class="tip" style="margin-top:8px">开启后访客传的图先进入“图片”页的待审核区，通过后才公开显示。</p>
      <h3 style="margin-top:18px">禁止上传的 IP</h3>
      <div class="form-grid">
        <label>禁止上传的 IP（每行一个，支持 1.2.3.0/24 这样的网段）
          <textarea class="input" id="set_ip_blacklist" rows="2" placeholder="每行一个 IP 或网段"></textarea>
        </label>
      </div>
      <p class="tip" style="margin-top:8px">黑名单里的 IP 打开前台也传不了图；管理员自己登录后上传不受影响。</p>
    </div>
    <div class="card">
      <h2>API Token（PicGo / Typora）</h2>
      <p class="tip">给 PicGo、Typora 等外部工具用的上传凭证，生成后只显示一次明文。</p>
      <p class="hint">重新生成会让旧 Token 立即失效；网页前台上传不受 Token 影响。</p>
      <p class="tip" id="tokenInfo" style="margin-top:8px">正在读取…</p>
      <p id="tokenPlain" style="display:none;margin-top:10px"><input class="input" id="tokenValue" readonly onclick="this.select()"></p>
      <p style="margin-top:12px">
        <button class="btn small" id="genTokenBtn" type="button">生成 / 重新生成 Token</button>
        <button class="btn small ghost" id="revokeTokenBtn" type="button">撤销 Token</button>
        <button class="btn small ghost" id="copyTokenBtn" type="button" style="display:none">复制 Token</button>
      </p>
      <details class="tip" style="margin-top:12px">
        <summary><b>PicGo / Typora 配置说明（点开）</b></summary>
        API 地址：<code id="picgoUrl"></code><br>
        POST 参数名：<code>file</code>，JSON 路径：<code>$.result.0</code>，自定义请求头：<code>Authorization: Bearer 你的 Token</code><br>
        兼容格式：地址后加 <code>?format=picgo&amp;api=1</code>，PicGo 收到 <code>{success:true, result:[url]}</code>。<br>
        Typora：偏好设置 → 图像 → 上传服务选 Custom Image Uploader，命令填 <code>curl -F "file=@{filepath}" "你的域名/api/upload.php?format=typora&amp;api=1" -H "Authorization: Bearer 你的 Token"</code>（需装 curl）。
      </details>
    </div>
    <div class="save-bar"><span id="saveState" class="tip">设置未更改</span><button class="btn" id="saveSettingsBtn" type="button">保存全部设置</button></div>
  </div>

  <!-- 系统 -->
  <div class="tabpage" id="tab-system" style="display:none">
    <div class="card">
      <h2>一键更新</h2>
      <p class="tip">对接 GitHub 仓库 <b>xiaowucom/image-hosting</b>，更新前自动备份，失败自动回滚。</p>
      <details class="tip" style="margin-top:6px">
        <summary>更新时哪些东西不会动？（点开）</summary>
        只替换程序文件，config.php、图片、数据库一个都不动；公开仓库无需登录。
      </details>
      <p class="tip" style="margin-top:8px">当前版本：<b>v<?php echo h($version); ?></b> · <span id="updateInfo">正在检查…</span></p>
      <p style="margin-top:12px"><button class="btn small" id="checkUpdateBtn" type="button">检查更新</button>
      <button class="btn small" id="doUpdateBtn" type="button">立即更新到最新版</button></p>
      <div id="updateNotes" class="tip" style="margin-top:10px"></div>
      <h2 style="margin-top:18px">手动上传 zip 更新</h2>
      <p class="tip">服务器连不上 GitHub 时用：把仓库下载的 zip 传上来更新，同样先备份、失败回滚。</p>
      <div class="row" style="margin-top:10px"><input class="input" type="file" id="manualUpdateFile" accept=".zip"><button class="btn small" id="manualUpdateBtn" type="button">上传并更新</button></div>
      <p class="tip" style="margin-top:8px" id="manualUpdateResult"></p>
    </div>
    <div class="card">
      <h2>备份 / 恢复</h2>
      <p><button class="btn small" id="makeBackupBtn" type="button">生成新备份</button></p>
      <div id="backupList" style="margin-top:10px"><p class="tip">加载中…</p></div>
      <h2 style="margin-top:18px">从备份恢复</h2>
      <p class="tip">恢复前会自动备份当前站。只恢复数据库、设置和图片文件，不动程序文件。</p>
      <div class="row" style="margin-top:10px"><input class="input" type="file" id="restoreFile" accept=".zip"><button class="btn small" id="restoreBtn" type="button">恢复</button></div>
    </div>
    <div class="card">
      <h2>运维工具</h2>
      <p>
        <button class="btn small" id="repairThumbsBtn" type="button">补生成缺失缩略图</button>
        <button class="btn small" id="cleanOrphansBtn" type="button">清理孤儿文件</button>
        <button class="btn small danger" id="deleteInstallBtn" type="button">删除 install.php</button>
      </p>
      <p class="tip" style="margin-top:8px" id="maintResult"></p>
    </div>
    <div class="card">
      <h2>健康检查</h2>
      <div id="healthList"><p class="tip">加载中…</p></div>
    </div>
    <div class="card">
      <h2>登录日志（最近 30 条）</h2>
      <div id="loginLog"><p class="tip">加载中…</p></div>
    </div>
    <div class="card">
      <h2>后台操作记录（最近 50 条）</h2>
      <div id="opsList"><p class="tip">加载中…</p></div>
      <p style="margin-top:10px"><button class="btn small ghost" id="clearOpsBtn" type="button">清空记录</button></p>
    </div>
  </div>

  <!-- 图片详情弹窗 -->
  <div class="modal" id="detailModal" style="display:none">
    <div class="modal-card">
      <div class="modal-head"><b id="detailTitle">图片详情</b><button class="btn small ghost" type="button" onclick="closeModal()">✕</button></div>
      <div id="detailBody"></div>
    </div>
  </div>
  <div class="toast" id="toast"></div>
<script>
var csrf = '<?php echo h(csrf_token()); ?>';
var page = 1, keyword = '', sort = 'date_desc', per = 20, albumFilter = -1, dateFilter = '', sizeFilter = '';
var trashPage = 1;
var itemsById = {};
var settingsCache = null;
var albumsCache = [];
function toast(msg, ok) {
  var t = document.getElementById('toast');
  t.textContent = msg; t.className = 'toast show ' + (ok === false ? 'err' : '');
  clearTimeout(t._timer); t._timer = setTimeout(function () { t.className = 'toast'; }, 2600);
}
function toggleTheme() {
  var html = document.documentElement;
  var next = html.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
  html.setAttribute('data-theme', next);
  try { localStorage.setItem('imghost_theme', next); } catch (e) {}
  syncThemeBtn();
}
/* v1.3.3：深色模式按钮用 SVG 图标（月亮/太阳），不用 emoji */
var MOON_SVG = '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z"/></svg>';
var SUN_SVG = '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>';
function syncThemeBtn() {
  var dark = document.documentElement.getAttribute('data-theme') === 'dark';
  var ico = document.getElementById('themeIco'), txt = document.getElementById('themeTxt');
  if (ico) ico.innerHTML = dark ? SUN_SVG : MOON_SVG;
  if (txt) txt.textContent = dark ? '浅色' : '深色';
}
(function () { try { var s = localStorage.getItem('imghost_theme'); if (s) document.documentElement.setAttribute('data-theme', s); } catch (e) {} syncThemeBtn(); })();
function switchTab(name) {
  document.querySelectorAll('#tabs .tab').forEach(function (b) { b.classList.toggle('active', b.dataset.tab === name); });
  document.querySelectorAll('.tabpage').forEach(function (p) { p.style.display = p.id === 'tab-' + name ? 'block' : 'none'; });
  if (name === 'settings' && !settingsCache) loadSettings();
  if (name === 'system') { loadHealth(); checkUpdate(false); }
  if (name === 'trash') loadTrash();
}
document.querySelectorAll('#tabs .tab').forEach(function (b) { b.addEventListener('click', function () { switchTab(b.dataset.tab); }); });
function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
function loadStats() {
  fetch('api/stats.php').then(function (r) { return r.json(); }).then(function (res) {
    if (res.code !== 0) return;
    document.getElementById('statTotal').textContent = res.data.total;
    document.getElementById('statSize').textContent = res.data.total_size_text;
    document.getElementById('statToday').textContent = res.data.today;
    document.getElementById('statWeek').textContent = res.data.week;
    document.getElementById('statViews').textContent = res.data.views;
    document.getElementById('statTrash').textContent = res.data.trash;
    document.getElementById('trashCount').textContent = res.data.trash ? '(' + res.data.trash + ')' : '';
    /* v1.3.3：系统存储容量 */
    var dk = res.data.disk;
    if (dk) {
      document.getElementById('diskFill').style.width = dk.used_pct + '%';
      document.getElementById('diskText').textContent = '磁盘总容量 ' + dk.total_text + ' · 已用 ' + dk.used_text + '（' + dk.used_pct + '%）· 剩余 ' + dk.free_text + '；图床图片共占用 ' + res.data.total_size_text + '。';
    } else {
      document.getElementById('diskText').textContent = '读取磁盘容量失败。';
    }
    var ch = document.getElementById('chart');
    var max = 1; (res.data.daily || []).forEach(function (d) { max = Math.max(max, d.count); });
    ch.innerHTML = (res.data.daily || []).map(function (d) {
      return '<div class="bar"><i style="height:' + Math.round(d.count / max * 90) + 'px"></i><span>' + d.date + '</span><b>' + d.count + '</b></div>';
    }).join('');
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
  var checked = document.querySelectorAll('#tab-images .sel:checked');
  var bar = document.getElementById('batchBar');
  bar.style.display = checked.length ? 'flex' : 'none';
  document.getElementById('selCount').textContent = '已选 ' + checked.length + ' 张';
}
function selectedIds(scope) {
  return Array.prototype.map.call(document.querySelectorAll(scope + ' .sel:checked'), function (c) { return parseInt(c.value, 10); });
}
function copyText(text, btn) {
  var done = function () { if (btn) { var t = btn.textContent; btn.textContent = '已复制 ✓'; setTimeout(function () { btn.textContent = t; }, 1200); } toast('已复制'); };
  if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(text).then(done, function () { toast('复制失败，请手动复制', false); });
  else toast('复制失败，请手动复制', false);
}
function renderList(items, trashMode) {
  var html = '';
  if (!items.length) return '<p class="tip">' + (trashMode ? '回收站是空的。' : '还没有图片，先去首页传一张吧。') + '</p>';
  html = '<div class="admin-list">';
  items.forEach(function (it) {
    var thumb = it.thumb_url || it.url;
    html += '<div class="admin-item">' +
      '<input type="checkbox" class="sel" value="' + it.id + '" onchange="' + (trashMode ? 'updateTrashBar()' : 'updateBatchBar()') + '">' +
      '<a href="view.php?id=' + it.id + '" target="_blank"><img src="' + esc(thumb) + '" alt="" loading="lazy"></a>' +
      '<div class="admin-info"><div class="admin-name"><a href="javascript:void(0)" onclick="showDetail(' + it.id + ')">' + esc(it.original_name) + '</a>' + (it.album_name ? ' <span class="tip">[' + esc(it.album_name) + ']</span>' : '') + (it.note ? ' <span class="tip">备注：' + esc(it.note) + '</span>' : '') + '</div>' +
      '<div class="admin-url">' + esc(it.url) + '</div>' +
      '<div class="admin-meta">' + esc(it.size_text) + ' · ' + esc(it.created_at) + (it.width ? ' · ' + it.width + '×' + it.height : '') + ' · 浏览 ' + (it.views || 0) + ' 次' + (it.deleted_at ? ' · 删于 ' + esc(it.deleted_at) : '') + '</div></div>' +
      '<div class="admin-actions">' +
      (trashMode
        ? '<button class="btn small" onclick="restoreImg(' + it.id + ')">恢复</button> <button class="btn small danger" onclick="hardDelImg(' + it.id + ')">彻底删除</button>'
        : '<button class="btn small" onclick="copyUrl(\'' + it.url + '\',this)">复制链接</button> <button class="btn small danger" onclick="delImg(' + it.id + ')">移入回收站</button>') +
      '</div></div>';
  });
  return html + '</div>';
}
function load() {
  fetch('api/list.php?page=' + page + '&per=' + per + '&keyword=' + encodeURIComponent(keyword) + '&sort=' + encodeURIComponent(sort) + '&album=' + albumFilter + '&date_range=' + dateFilter + '&size_range=' + sizeFilter)
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (res.code !== 0) { document.getElementById('list').innerHTML = '<p class="tip">' + esc(res.msg) + '</p>'; return; }
      var d = res.data;
      itemsById = {};
      d.items.forEach(function (it) { itemsById[it.id] = it; });
      document.getElementById('list').innerHTML = renderList(d.items, false);
      updateBatchBar();
      var pages = Math.max(1, d.pages || Math.ceil(d.total / d.per));
      document.getElementById('pager').innerHTML =
        '<button class="btn small ghost" ' + (page <= 1 ? 'disabled' : '') + ' onclick="gotoPage(' + (page - 1) + ')">上一页</button>' +
        '<span style="line-height:34px">第 ' + page + ' / ' + pages + ' 页，共 ' + d.total + ' 张</span>' +
        '<button class="btn small ghost" ' + (page >= pages ? 'disabled' : '') + ' onclick="gotoPage(' + (page + 1) + ')">下一页</button>' +
        '<span class="tip">跳到 <input class="input" id="jumpInput" style="width:64px;padding:4px 8px" type="number" min="1" max="' + pages + '"> 页</span>' +
        '<button class="btn small ghost" onclick="jumpPage(' + pages + ')">跳转</button>';
    });
}
function gotoPage(p) { page = p; load(); }
function jumpPage(pages) {
  var v = parseInt((document.getElementById('jumpInput') || {}).value, 10);
  if (!v || v < 1) v = 1; if (v > pages) v = pages;
  page = v; load();
}
function loadTrash() {
  fetch('api/list.php?page=' + trashPage + '&per=20&trash=1&sort=date_desc')
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (res.code !== 0) { document.getElementById('trashList').innerHTML = '<p class="tip">' + esc(res.msg) + '</p>'; return; }
      var d = res.data;
      d.items.forEach(function (it) { itemsById[it.id] = it; });
      document.getElementById('trashList').innerHTML = renderList(d.items, true);
      updateTrashBar();
      var pages = Math.max(1, d.pages || Math.ceil(d.total / d.per));
      document.getElementById('trashPager').innerHTML =
        '<button class="btn small ghost" ' + (trashPage <= 1 ? 'disabled' : '') + ' onclick="gotoTrashPage(' + (trashPage - 1) + ')">上一页</button>' +
        '<span style="line-height:34px">第 ' + trashPage + ' / ' + pages + ' 页，共 ' + d.total + ' 张</span>' +
        '<button class="btn small ghost" ' + (trashPage >= pages ? 'disabled' : '') + ' onclick="gotoTrashPage(' + (trashPage + 1) + ')">下一页</button>';
    });
}
function gotoTrashPage(p) { trashPage = p; loadTrash(); }
function updateTrashBar() {
  var checked = document.querySelectorAll('#tab-trash .sel:checked');
  var bar = document.getElementById('trashBar');
  bar.style.display = checked.length ? 'flex' : 'none';
  document.getElementById('trashSelCount').textContent = '已选 ' + checked.length + ' 张';
}
function copyUrl(u, btn) { copyText(u, btn); }
function postAction(url, fd, cb) {
  fetch(url, { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (res) {
    toast(res.msg, res.code === 0); if (cb) cb(res);
  }).catch(function () { toast('网络错误', false); });
}
function delImg(id) {
  if (!confirm('移入回收站吗？之后还能恢复。')) return;
  var fd = new FormData(); fd.append('id', id); fd.append('csrf', csrf); fd.append('action', 'trash');
  postAction('api/delete.php', fd, function () { load(); loadStats(); });
}
function hardDelImg(id) {
  if (!confirm('彻底删除吗？存储文件和记录都会删掉，无法恢复。')) return;
  var fd = new FormData(); fd.append('id', id); fd.append('csrf', csrf); fd.append('action', 'hard');
  postAction('api/delete.php', fd, function () { loadTrash(); loadStats(); });
}
function restoreImg(id) {
  var fd = new FormData(); fd.append('id', id); fd.append('csrf', csrf); fd.append('action', 'restore');
  postAction('api/delete.php', fd, function () { loadTrash(); loadStats(); load(); });
}
function albumOptions(selected) {
  var html = '<option value="0">未分组</option>';
  albumsCache.forEach(function (a) {
    html += '<option value="' + a.id + '"' + (String(a.id) === String(selected) ? ' selected' : '') + '>' + esc(a.name) + '</option>';
  });
  return html;
}
function showDetail(id) {
  var it = itemsById[id]; if (!it) return;
  document.getElementById('detailTitle').textContent = it.original_name;
  document.getElementById('detailBody').innerHTML =
    '<p style="text-align:center"><img src="' + esc(it.thumb_url || it.url) + '" style="max-width:100%;max-height:280px;border:2px solid var(--ink);border-radius:10px"></p>' +
    '<div class="tip" style="margin-top:10px">直链：<br><code>' + esc(it.url) + '</code><br>' +
    '大小：' + esc(it.size_text) + ' · 尺寸：' + (it.width || '-') + '×' + (it.height || '-') + '<br>' +
    '上传时间：' + esc(it.created_at) + ' · 浏览：' + (it.views || 0) + ' 次<br>' +
    '存储路径：' + esc(it.path || '') + (it.album_name ? '<br>分组：' + esc(it.album_name) : '') + '<br>' +
    'Markdown：<br><code>![](' + esc(it.url) + ')</code></div>' +
    '<div class="form-grid" style="margin-top:12px">' +
    '<label>名称<input class="input" id="editName" value="' + esc(it.original_name) + '"></label>' +
    '<label>备注<input class="input" id="editNote" placeholder="这张图是干嘛用的…" value="' + esc(it.note || '') + '"></label>' +
    '<label>分组<select class="input" id="editAlbum">' + albumOptions(it.album_id || 0) + '</select></label>' +
    '</div>' +
    '<p style="margin-top:12px"><button class="btn small" onclick="saveDetail(' + it.id + ')">保存修改</button> ' +
    '<button class="btn small" onclick="copyText(\'' + it.url + '\',this)">复制直链</button> ' +
    '<button class="btn small" onclick="window.open(\'view.php?id=' + it.id + '\',\'_blank\')">打开原图</button></p>';
  document.getElementById('detailModal').style.display = 'flex';
}
function saveDetail(id) {
  var fd = new FormData(); fd.append('csrf', csrf); fd.append('id', id);
  fd.append('original_name', document.getElementById('editName').value);
  fd.append('note', document.getElementById('editNote').value);
  fd.append('album_id', document.getElementById('editAlbum').value);
  postAction('api/image_edit.php', fd, function (res) { if (res.code === 0) { closeModal(); load(); } });
}
function closeModal() { document.getElementById('detailModal').style.display = 'none'; }
document.getElementById('detailModal').addEventListener('click', function (e) { if (e.target === this) closeModal(); });
document.getElementById('searchBtn').addEventListener('click', function () { keyword = document.getElementById('keyword').value.trim(); sort = document.getElementById('sort').value; page = 1; load(); });
document.getElementById('keyword').addEventListener('keydown', function (e) { if (e.key === 'Enter') { keyword = this.value.trim(); sort = document.getElementById('sort').value; page = 1; load(); } });
document.getElementById('sort').addEventListener('change', function () { sort = this.value; page = 1; load(); });
document.getElementById('perSel').addEventListener('change', function () { per = parseInt(this.value, 10); page = 1; load(); });
document.getElementById('selectAll').addEventListener('change', function () {
  var boxes = document.querySelectorAll('#tab-images .sel');
  for (var i = 0; i < boxes.length; i++) boxes[i].checked = this.checked;
  updateBatchBar();
});
document.getElementById('selectAllTrash').addEventListener('change', function () {
  var boxes = document.querySelectorAll('#tab-trash .sel');
  for (var i = 0; i < boxes.length; i++) boxes[i].checked = this.checked;
  updateTrashBar();
});
document.getElementById('batchCopyBtn').addEventListener('click', function () {
  var ids = selectedIds('#tab-images'); if (!ids.length) return;
  copyText(ids.map(function (id) { return itemsById[id].url; }).join('\n'), this);
});
document.getElementById('batchCopyMdBtn').addEventListener('click', function () {
  var ids = selectedIds('#tab-images'); if (!ids.length) return;
  copyText(ids.map(function (id) { return '![](' + itemsById[id].url + ')'; }).join('\n'), this);
});
document.getElementById('batchDelBtn').addEventListener('click', function () {
  var ids = selectedIds('#tab-images'); if (!ids.length) return;
  if (!confirm('确定把选中的 ' + ids.length + ' 张移入回收站吗？')) return;
  var fd = new FormData(); fd.append('ids', JSON.stringify(ids)); fd.append('csrf', csrf); fd.append('action', 'trash');
  postAction('api/batch_delete.php', fd, function () { load(); loadStats(); });
});
document.getElementById('batchRestoreBtn').addEventListener('click', function () {
  var ids = selectedIds('#tab-trash'); if (!ids.length) return;
  var fd = new FormData(); fd.append('ids', JSON.stringify(ids)); fd.append('csrf', csrf); fd.append('action', 'restore');
  postAction('api/batch_delete.php', fd, function () { loadTrash(); loadStats(); load(); });
});
document.getElementById('batchHardDelBtn').addEventListener('click', function () {
  var ids = selectedIds('#tab-trash'); if (!ids.length) return;
  if (!confirm('确定彻底删除选中的 ' + ids.length + ' 张吗？无法恢复。')) return;
  var fd = new FormData(); fd.append('ids', JSON.stringify(ids)); fd.append('csrf', csrf); fd.append('action', 'hard');
  postAction('api/batch_delete.php', fd, function () { loadTrash(); loadStats(); });
});
document.getElementById('purgeTrashBtn').addEventListener('click', function () {
  if (!confirm('清理所有已过期的回收站图片吗？')) return;
  var fd = new FormData(); fd.append('action', 'purge_trash'); fd.append('csrf', csrf);
  postAction('api/maintenance.php', fd, function () { loadTrash(); loadStats(); });
});
document.getElementById('genTokenBtn').addEventListener('click', function () {
  if (!confirm('生成新 Token 会让旧 Token 立即失效，确定继续吗？')) return;
  var fd = new FormData(); fd.append('action', 'generate'); fd.append('csrf', csrf);
  fetch('api/token.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (res) {
    if (res.code !== 0) { toast(res.msg, false); return; }
    document.getElementById('tokenValue').value = res.data.token;
    document.getElementById('tokenPlain').style.display = 'block';
    document.getElementById('copyTokenBtn').style.display = 'inline-block';
    toast(res.msg); loadTokenInfo();
  });
});
document.getElementById('revokeTokenBtn').addEventListener('click', function () {
  if (!confirm('撤销后所有用该 Token 的外部工具都会上传失败，确定撤销吗？')) return;
  var fd = new FormData(); fd.append('action', 'revoke'); fd.append('csrf', csrf);
  fetch('api/token.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (res) {
    toast(res.msg, res.code === 0); document.getElementById('tokenPlain').style.display = 'none'; document.getElementById('copyTokenBtn').style.display = 'none'; loadTokenInfo();
  });
});
document.getElementById('copyTokenBtn').addEventListener('click', function () { copyText(document.getElementById('tokenValue').value, this); });
document.getElementById('picgoUrl').textContent = location.origin + location.pathname.replace(/admin\.php$/, '') + 'api/upload.php';
/* ---- 设置 ---- */
function loadSettings() {
  fetch('api/settings.php').then(function (r) { return r.json(); }).then(function (res) {
    if (res.code !== 0) { toast(res.msg, false); return; }
    settingsCache = res.data;
    var s = res.data;
    Object.keys(s).forEach(function (k) {
      var el = document.getElementById('set_' + k);
      if (!el) return;
      if (el.type === 'checkbox') el.checked = !!s[k];
      else if (el.type !== 'password') el.value = s[k];
    });
    document.getElementById('set_oss_access_key_secret').placeholder = s.oss_secret_set ? '已填写，留空不改' : '未填写';
    document.getElementById('set_cos_secret_key').placeholder = s.cos_secret_set ? '已填写，留空不改' : '未填写';
    toggleStorageFields();
    document.getElementById('migFrom').value = s.storage;
    document.getElementById('migTo').value = s.storage === 'local' ? 'oss' : 'local';
    document.getElementById('hotlinkNginx').textContent = s.hotlink_nginx || '';
    updateLogoPreview();
  });
}
/* v1.3.3：网站 Logo 预览 / 上传 / 清除 */
function updateLogoPreview() {
  var v = document.getElementById('set_site_logo').value.trim();
  var img = document.getElementById('logoPreview');
  if (v) { img.src = v; img.style.display = 'inline-block'; } else { img.style.display = 'none'; }
}
document.getElementById('set_site_logo').addEventListener('input', updateLogoPreview);
document.getElementById('uploadLogoBtn').addEventListener('click', function () {
  var f = document.getElementById('logoFile').files[0];
  if (!f) { toast('请先选择 Logo 图片', false); return; }
  var fd = new FormData(); fd.append('csrf', csrf); fd.append('logo', f);
  fetch('api/logo.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (res) {
    toast(res.msg, res.code === 0);
    if (res.code === 0) { document.getElementById('set_site_logo').value = res.data.url; updateLogoPreview(); markSettingsDirty(); }
  }).catch(function () { toast('网络错误', false); });
});
document.getElementById('clearLogoBtn').addEventListener('click', function () {
  var fd = new FormData(); fd.append('csrf', csrf); fd.append('action', 'clear');
  fetch('api/logo.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (res) {
    if (res.code === 0) { document.getElementById('set_site_logo').value = ''; document.getElementById('logoFile').value = ''; updateLogoPreview(); markSettingsDirty(); }
    toast(res.msg, res.code === 0);
  }).catch(function () { toast('网络错误', false); });
});
/* v1.3.3：设置改动提示（底部保存栏常驻，改了就提示未保存） */
function markSettingsDirty() { document.getElementById('saveState').textContent = '有未保存的更改'; }
document.querySelectorAll('#tab-settings input, #tab-settings select, #tab-settings textarea').forEach(function (el) {
  if (el.id === 'oldPassword' || el.id === 'newPassword' || el.id === 'tokenValue' || el.id === 'logoFile' || el.id.indexOf('mig') === 0) return;
  el.addEventListener('input', markSettingsDirty);
  el.addEventListener('change', markSettingsDirty);
});
document.getElementById('copyNginxBtn').addEventListener('click', function () { copyText(document.getElementById('hotlinkNginx').textContent, this); });
function toggleStorageFields() {
  var v = document.getElementById('set_storage').value;
  document.getElementById('ossFields').style.display = v === 'oss' ? 'grid' : 'none';
  document.getElementById('cosFields').style.display = v === 'cos' ? 'grid' : 'none';
}
document.getElementById('set_storage').addEventListener('change', toggleStorageFields);
document.getElementById('saveSettingsBtn').addEventListener('click', function () {
  var fd = new FormData();
  fd.append('csrf', csrf);
  fd.append('full', '1'); /* v1.3.3：全量保存标记（见 api/settings.php），缺失的开关按“关”处理 */
  document.querySelectorAll('#tab-settings input, #tab-settings select, #tab-settings textarea').forEach(function (el) {
    var k = el.id.replace(/^set_/, '');
    if (!k || el.id === 'oldPassword' || el.id === 'newPassword' || el.id === 'tokenValue' || el.id.indexOf('mig') === 0) return;
    if (el.type === 'checkbox') fd.append(k, el.checked ? '1' : '0');
    else fd.append(k, el.value);
  });
  fetch('api/settings.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (res) {
    toast(res.msg, res.code === 0);
    if (res.code === 0) { document.getElementById('saveState').textContent = '已保存'; loadSettings(); }
  });
});
document.getElementById('changePwdBtn').addEventListener('click', function () {
  var fd = new FormData(); fd.append('csrf', csrf); fd.append('action', 'change_password');
  fd.append('old_password', document.getElementById('oldPassword').value);
  fd.append('new_password', document.getElementById('newPassword').value);
  fetch('api/settings.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (res) {
    toast(res.msg, res.code === 0);
    if (res.code === 0) { document.getElementById('oldPassword').value = ''; document.getElementById('newPassword').value = ''; }
  });
});
document.getElementById('testStorageBtn').addEventListener('click', function () {
  var fd = new FormData(); fd.append('csrf', csrf); fd.append('action', 'test_storage');
  document.getElementById('storageTestResult').textContent = '测试中…';
  fetch('api/maintenance.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (res) {
    document.getElementById('storageTestResult').textContent = res.msg;
    toast(res.msg, res.code === 0);
  });
});
/* ---- 存储迁移 ---- */
var migTimer = null;
function migRender(d) {
  document.getElementById('migProgress').style.display = 'block';
  var pct = d.total > 0 ? Math.round(d.done / d.total * 100) : 0;
  document.getElementById('migBar').style.width = pct + '%';
  var txt = '已搬 ' + d.done + ' / ' + d.total + '（成功 ' + d.ok + '，失败 ' + d.fail + '）';
  if (d.status === 'done') txt += '——迁移完成' + (d.fail > 0 ? '，有失败项见下方' : '');
  if (d.status === 'cancelled') txt += '——已取消';
  document.getElementById('migStatus').textContent = txt;
  document.getElementById('migFails').innerHTML = (d.failures || []).map(function (f) {
    return '<div>#' + f.id + ' ' + f.name + '：' + f.error + '</div>';
  }).join('');
  var running = d.status === 'running';
  document.getElementById('migStartBtn').disabled = running;
  document.getElementById('migCancelBtn').style.display = running ? 'inline-block' : 'none';
  return running;
}
function migPoll() {
  var fd = new FormData(); fd.append('csrf', csrf); fd.append('action', 'step');
  fetch('api/migrate.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (res) {
    if (res.code !== 0) { toast(res.msg, false); migTimer = null; return; }
    if (migRender(res.data)) migTimer = setTimeout(migPoll, 800);
    else { migTimer = null; if (res.data.status === 'done') toast('迁移完成', res.data.fail === 0); }
  }).catch(function () { migTimer = null; toast('网络错误', false); });
}
document.getElementById('migStartBtn').addEventListener('click', function () {
  var from = document.getElementById('migFrom').value, to = document.getElementById('migTo').value;
  if (from === to) { toast('源存储和目标存储一样', false); return; }
  if (!confirm('开始把图片从 ' + from + ' 搬到 ' + to + ' 吗？搬的过程中不要关闭页面，失败的单张会记下来继续搬。')) return;
  var fd = new FormData(); fd.append('csrf', csrf); fd.append('action', 'start');
  fd.append('from', from); fd.append('to', to);
  fd.append('delete_source', document.getElementById('migDelete').checked ? '1' : '0');
  fd.append('auto_switch', document.getElementById('migSwitch').checked ? '1' : '0');
  fetch('api/migrate.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (res) {
    toast(res.msg, res.code === 0);
    if (res.code !== 0) return;
    migRender(res.data);
    migTimer = setTimeout(migPoll, 800);
  });
});
document.getElementById('migCancelBtn').addEventListener('click', function () {
  var fd = new FormData(); fd.append('csrf', csrf); fd.append('action', 'cancel');
  fetch('api/migrate.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (res) {
    if (migTimer) { clearTimeout(migTimer); migTimer = null; }
    if (res.data) migRender(res.data);
    toast(res.msg, res.code === 0);
  });
});
/* ---- 系统 ---- */
function checkUpdate(showToast, force) {
  var ctl = new AbortController();
  var timer = setTimeout(function () { ctl.abort(); }, 12000);
  fetch('api/update.php?action=check' + (force ? '&force=1' : ''), { signal: ctl.signal }).then(function (r) { return r.json(); }).then(function (res) {
    clearTimeout(timer);
    if (res.code !== 0) { document.getElementById('updateInfo').textContent = '检查失败：' + res.msg; document.getElementById('updateHint').textContent = '检查更新失败'; document.getElementById('updateBanner').style.display = 'none'; return; }
    var d = res.data;
    var txt = d.has_update ? '有新版本 v' + d.version + '，可以更新' : '已是最新版 v' + d.version;
    if (d.source === 'fallback') txt = '无法查到 GitHub 版本（网络/限流），当前 v' + d.version + '，仍可直接用 main 分支更新';
    if (d.cached) txt += '（1 小时内的缓存结果，点“检查更新”强制刷新）';
    document.getElementById('updateInfo').textContent = txt;
    document.getElementById('updateHint').textContent = txt;
    document.getElementById('updateNotes').textContent = d.notes ? ('更新说明：' + d.notes) : '';
    /* v1.3.3：总览顶部横幅——有新版本才显示，最新版不提示 */
    var banner = document.getElementById('updateBanner');
    if (d.has_update) {
      banner.style.display = 'flex';
      document.getElementById('updateBannerVer').textContent = 'v' + d.version;
      document.getElementById('updateBannerNotes').textContent = d.notes ? String(d.notes).split('\n')[0] : '';
    } else {
      banner.style.display = 'none';
    }
    if (showToast) toast(txt, true);
  }).catch(function (e) {
    clearTimeout(timer);
    var msg = e && e.name === 'AbortError' ? '检查超时：GitHub 在国内访问不稳定，请稍后再试，或直接用手动上传 zip 更新' : '检查失败：网络错误';
    document.getElementById('updateInfo').textContent = msg;
    document.getElementById('updateHint').textContent = msg;
    document.getElementById('updateBanner').style.display = 'none';
    if (showToast) toast(msg, false);
  });
}
document.getElementById('checkUpdateBtn').addEventListener('click', function () { checkUpdate(true, true); });
document.getElementById('doUpdateBtn').addEventListener('click', function () {
  if (!confirm('开始更新吗？更新前会自动备份整站，失败会自动回滚。更新过程中请不要关闭页面。')) return;
  var btn = this; btn.disabled = true; btn.textContent = '更新中…';
  var fd = new FormData(); fd.append('csrf', csrf);
  fetch('api/update.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (res) {
    btn.disabled = false; btn.textContent = '立即更新到最新版';
    toast(res.msg, res.code === 0);
    if (res.code === 0) setTimeout(function () { location.reload(); }, 1500);
  }).catch(function () { btn.disabled = false; btn.textContent = '立即更新到最新版'; toast('网络错误', false); });
});
document.getElementById('manualUpdateBtn').addEventListener('click', function () {
  var file = document.getElementById('manualUpdateFile').files[0];
  var out = document.getElementById('manualUpdateResult');
  if (!file) { out.textContent = '请先选择 zip 更新包'; return; }
  if (!/\.zip$/i.test(file.name)) { out.textContent = '只接受 .zip 更新包'; return; }
  if (file.size > 10 * 1024 * 1024) { out.textContent = '更新包超过 10MB'; return; }
  if (!confirm('用这个 zip 包更新吗？更新前会自动备份整站，失败会自动回滚。更新过程中请不要关闭页面。')) return;
  var btn = this; btn.disabled = true; btn.textContent = '更新中…'; out.textContent = '正在上传并更新…';
  var fd = new FormData(); fd.append('csrf', csrf); fd.append('zip', file);
  fetch('api/upload_update.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (res) {
    btn.disabled = false; btn.textContent = '上传并更新';
    out.textContent = res.msg; toast(res.msg, res.code === 0);
    if (res.code === 0) setTimeout(function () { location.reload(); }, 1500);
  }).catch(function () { btn.disabled = false; btn.textContent = '上传并更新'; out.textContent = '网络错误'; toast('网络错误', false); });
});
function loadHealth() {
  fetch('api/health.php').then(function (r) { return r.json(); }).then(function (res) {
    if (res.code !== 0) return;
    var d = res.data;
    document.getElementById('healthList').innerHTML = d.items.map(function (it) {
      var dot = '<span class="dot ' + (it[1] === 'ok' ? 'dot-ok' : (it[1] === 'warn' ? 'dot-warn' : 'dot-bad')) + '"></span>';
      return '<div class="health-row"><b>' + esc(it[0]) + '</b><span>' + dot + ' ' + esc(it[2]) + '</span></div>';
    }).join('');
    document.getElementById('loginLog').innerHTML = d.login_log.length
      ? '<div class="log-table">' + d.login_log.map(function (l) {
          return '<div class="log-row"><span>' + esc(l.time) + '</span><span>' + esc(l.ip) + '</span><span>' + (l.ok ? '<span class="ok-text">成功</span>' : '<span class="fail-text">失败</span>') + '</span><span>' + esc(l.reason || '') + '</span></div>';
        }).join('') + '</div>'
      : '<p class="tip">暂无登录记录。</p>';
    document.getElementById('backupList').innerHTML = d.backups.length
      ? d.backups.map(function (b) {
          return '<div class="health-row"><b>' + esc(b.name) + '</b><span>' + esc(b.size) + ' · ' + esc(b.time) + ' <a href="api/backup.php?download=' + encodeURIComponent(b.name) + '">下载</a></span></div>';
        }).join('')
      : '<p class="tip">暂无备份，点“生成新备份”创建一个。</p>';
  });
}
document.getElementById('makeBackupBtn').addEventListener('click', function () {
  var fd = new FormData(); fd.append('csrf', csrf); fd.append('action', 'make');
  fetch('api/backup.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (res) {
    toast(res.msg, res.code === 0); if (res.code === 0) loadHealth();
  });
});
document.getElementById('restoreBtn').addEventListener('click', function () {
  var f = document.getElementById('restoreFile').files[0];
  if (!f) { toast('请先选择备份 zip 文件', false); return; }
  if (!confirm('恢复会覆盖当前数据库和图片，恢复前会自动备份当前站，确定继续吗？')) return;
  var fd = new FormData(); fd.append('csrf', csrf); fd.append('action', 'restore'); fd.append('backup', f);
  fetch('api/backup.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (res) {
    toast(res.msg, res.code === 0); if (res.code === 0) { loadStats(); load(); }
  });
});
function maintAction(action, msg) {
  var fd = new FormData(); fd.append('csrf', csrf); fd.append('action', action);
  fetch('api/maintenance.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (res) {
    document.getElementById('maintResult').textContent = res.msg;
    toast(res.msg, res.code === 0); if (res.code === 0) { loadHealth(); loadStats(); load(); }
  });
}
document.getElementById('repairThumbsBtn').addEventListener('click', function () { maintAction('repair_thumbs'); });
document.getElementById('cleanOrphansBtn').addEventListener('click', function () { if (confirm('删除所有孤儿文件吗？')) maintAction('clean_orphans'); });
document.getElementById('deleteInstallBtn').addEventListener('click', function () { if (confirm('确定删除 install.php 吗？删了之后不能再用它重设密码。')) maintAction('delete_install'); });
/* ---- 相册分组 ---- */
function loadAlbums() {
  fetch('api/albums.php').then(function (r) { return r.json(); }).then(function (res) {
    if (res.code !== 0) return;
    albumsCache = res.data.albums || [];
    var sel = document.getElementById('albumFilter');
    var cur = sel.value;
    sel.innerHTML = '<option value="-1">全部分组</option><option value="0">未分组</option>' +
      albumsCache.map(function (a) { return '<option value="' + a.id + '">' + esc(a.name) + '（' + a.count + '）</option>'; }).join('');
    sel.value = cur;
    var bsel = document.getElementById('batchAlbumSel');
    bsel.innerHTML = '<option value="">移入分组…</option><option value="0">未分组</option>' +
      albumsCache.map(function (a) { return '<option value="' + a.id + '">' + esc(a.name) + '</option>'; }).join('');
    document.getElementById('albumList').innerHTML = albumsCache.length
      ? albumsCache.map(function (a) {
        return '<div class="row" style="margin-top:8px"><span style="flex:1">' + esc(a.name) + ' <span class="tip">（' + a.count + ' 张）</span></span>' +
          '<button class="btn small ghost" type="button" onclick="renameAlbum(' + a.id + ',\'' + esc(a.name).replace(/'/g, "\\'") + '\')">改名</button> ' +
          '<button class="btn small danger" type="button" onclick="deleteAlbum(' + a.id + ')">删除</button></div>';
      }).join('')
      : '<p class="tip">还没有分组，新建一个吧。</p>';
  });
}
function albumPost(fd, cb) {
  fetch('api/albums.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (res) {
    toast(res.msg, res.code === 0); if (res.code === 0) { loadAlbums(); load(); } if (cb) cb(res);
  });
}
document.getElementById('createAlbumBtn').addEventListener('click', function () {
  var name = document.getElementById('newAlbumName').value.trim();
  if (!name) { toast('请填写分组名', false); return; }
  var fd = new FormData(); fd.append('csrf', csrf); fd.append('action', 'create'); fd.append('name', name);
  albumPost(fd, function (res) { if (res.code === 0) document.getElementById('newAlbumName').value = ''; });
});
function renameAlbum(id, oldName) {
  var name = prompt('分组改名：', oldName);
  if (name === null || name.trim() === '') return;
  var fd = new FormData(); fd.append('csrf', csrf); fd.append('action', 'rename'); fd.append('id', id); fd.append('name', name.trim());
  albumPost(fd);
}
function deleteAlbum(id) {
  if (!confirm('删除这个分组吗？里面的图片会回到未分组，不会删图。')) return;
  var fd = new FormData(); fd.append('csrf', csrf); fd.append('action', 'delete'); fd.append('id', id);
  albumPost(fd);
}
document.getElementById('albumFilter').addEventListener('change', function () { albumFilter = parseInt(this.value, 10); page = 1; load(); });
document.getElementById('dateFilter').addEventListener('change', function () { dateFilter = this.value; page = 1; load(); });
document.getElementById('sizeFilter').addEventListener('change', function () { sizeFilter = this.value; page = 1; load(); });
document.getElementById('batchMoveBtn').addEventListener('click', function () {
  var ids = selectedIds('#tab-images'); if (!ids.length) return;
  var albumId = document.getElementById('batchAlbumSel').value;
  if (albumId === '') { toast('请先选要移入的分组', false); return; }
  var fd = new FormData(); fd.append('ids', JSON.stringify(ids)); fd.append('csrf', csrf); fd.append('action', 'assign'); fd.append('album_id', albumId);
  postAction('api/batch_edit.php', fd, function () { load(); });
});
document.getElementById('batchRenameBtn').addEventListener('click', function () {
  var ids = selectedIds('#tab-images'); if (!ids.length) return;
  var prefix = prompt('批量改名：输入前缀，改完是“前缀-1、前缀-2…”', '图片');
  if (prefix === null || prefix.trim() === '') return;
  var fd = new FormData(); fd.append('ids', JSON.stringify(ids)); fd.append('csrf', csrf); fd.append('action', 'rename'); fd.append('prefix', prefix.trim());
  postAction('api/batch_edit.php', fd, function () { load(); });
});
/* ---- 上传审核 ---- */
function loadPending() {
  fetch('api/list.php?page=1&per=20&pending=1').then(function (r) { return r.json(); }).then(function (res) {
    if (res.code !== 0) return;
    var d = res.data;
    document.getElementById('reviewCount').textContent = d.total ? '（' + d.total + ' 张）' : '';
    document.getElementById('reviewCard').style.display = d.total || (settingsCache && settingsCache.review_enabled) ? 'block' : 'none';
    if (!d.items.length) { document.getElementById('reviewList').innerHTML = '<p class="tip">没有待审核的图片。</p>'; return; }
    d.items.forEach(function (it) { itemsById[it.id] = it; });
    document.getElementById('reviewList').innerHTML = '<div class="admin-list">' + d.items.map(function (it) {
      var thumb = it.thumb_url || it.url;
      return '<div class="admin-item">' +
        '<a href="view.php?id=' + it.id + '" target="_blank"><img src="' + esc(thumb) + '" alt="" loading="lazy"></a>' +
        '<div class="admin-info"><div class="admin-name">' + esc(it.original_name) + '</div>' +
        '<div class="admin-meta">' + esc(it.size_text) + ' · ' + esc(it.created_at) + '</div></div>' +
        '<div class="admin-actions"><button class="btn small" onclick="reviewImg(' + it.id + ',\'approve\')">通过</button> ' +
        '<button class="btn small danger" onclick="reviewImg(' + it.id + ',\'reject\')">拒绝</button></div></div>';
    }).join('') + '</div>';
  });
}
function reviewImg(id, action) {
  var fd = new FormData(); fd.append('csrf', csrf); fd.append('action', action); fd.append('id', id);
  postAction('api/review.php', fd, function () { loadPending(); load(); loadStats(); });
}
document.getElementById('approveAllBtn').addEventListener('click', function () {
  if (!confirm('通过全部待审核图片吗？')) return;
  var fd = new FormData(); fd.append('csrf', csrf); fd.append('action', 'approve_all');
  postAction('api/review.php', fd, function () { loadPending(); load(); loadStats(); });
});
/* ---- 后台操作记录 ---- */
function loadOps() {
  fetch('api/ops.php').then(function (r) { return r.json(); }).then(function (res) {
    if (res.code !== 0) return;
    var items = res.data.items || [];
    document.getElementById('opsList').innerHTML = items.length
      ? items.map(function (it) { return '<div class="tip" style="margin-top:4px">' + esc(it.created_at) + ' · <b>' + esc(it.action) + '</b>' + (it.detail ? ' ' + esc(it.detail) : '') + '</div>'; }).join('')
      : '<p class="tip">还没有操作记录。</p>';
  });
}
document.getElementById('clearOpsBtn').addEventListener('click', function () {
  if (!confirm('清空全部操作记录吗？')) return;
  var fd = new FormData(); fd.append('csrf', csrf); fd.append('action', 'clear');
  postAction('api/ops.php', fd, loadOps);
});
loadStats();
loadTokenInfo();
load();
loadAlbums();
loadPending();
loadOps();
checkUpdate(false);
</script>
<?php endif; ?>
  <div class="footer">轻量图床 v<?php echo h($version); ?> · 后台仅管理员可见</div>
</div>
</body>
</html>
