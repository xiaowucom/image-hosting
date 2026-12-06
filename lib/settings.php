<?php
/**
 * 后台设置存储 v1.2：设置存在 data/settings.json（600 权限），不写进 config.php。
 * 好处：一键更新替换程序文件时不会丢设置；config.php 只保留出厂默认值。
 * config.php 在返回前调用 settings_apply() 把这里的设置叠加上去，
 * 所以所有 require config.php 的地方自动拿到生效配置，无需改调用方。
 */

function settings_file()
{
    return __DIR__ . '/../data/settings.json';
}

/** 默认设置（与 config.php 出厂值一致） */
function settings_defaults()
{
    return [
        'site_name' => '小吾图床',
        'site_desc' => '轻量、快速、免费的图片托管',
        'site_logo' => '',
        'base_url' => '',
        'max_size_mb' => 5,
        'max_batch' => 10,
        'allowed_ext' => 'jpg,jpeg,png,gif,webp',
        'thumb_width' => 320,
        'thumb_quality' => 80,
        'medium_width' => 1024,
        'compress_quality' => 82,
        'convert_webp' => true,
        'storage' => 'local',
        'oss_endpoint' => '',
        'oss_bucket' => '',
        'oss_access_key_id' => '',
        'oss_access_key_secret' => '',
        'oss_custom_domain' => '',
        'cos_region' => '',
        'cos_bucket' => '',
        'cos_secret_id' => '',
        'cos_secret_key' => '',
        'cos_custom_domain' => '',
        'upload_rate_per_hour' => 50,
        'storage_quota_mb' => 0,
        'recycle_days' => 30,
        'gallery_enabled' => false,
        'dark_default' => 'light',
        'views_enabled' => true,
        'my_uploads_enabled' => true,
        'allow_remote_fetch' => true,
        'allow_anonymous_upload' => true,
        'login_max_attempts' => 5,
        'login_lock_minutes' => 15,
        'hotlink_enabled' => false,
        'hotlink_domains' => '',
        'ip_blacklist' => '',
        'review_enabled' => false,
        'upload_rules' => '仅支持 JPG / PNG / GIF / WebP，单张不超过 5MB；请勿上传违法、侵权内容。',
        'theme_default' => 'minimal',
        'theme_front' => '',
        'theme_admin' => '',
    ];
}

/** 读设置（文件不存在时返回默认值） */
function settings_get_all()
{
    $defaults = settings_defaults();
    $file = settings_file();
    if (!is_file($file)) {
        return $defaults;
    }
    $data = json_decode(file_get_contents($file), true);
    if (!is_array($data)) {
        return $defaults;
    }
    return array_merge($defaults, $data);
}

function settings_get($key, $default = null)
{
    $all = settings_get_all();
    return $all[$key] ?? $default;
}

/** 保存设置：只接受白名单键，做类型与范围校验，密钥类字段留空表示不改 */
function settings_save(array $input)
{
    $defaults = settings_defaults();
    $current = settings_get_all();
    $out = $current;
    $boolKeys = ['convert_webp', 'gallery_enabled', 'views_enabled', 'my_uploads_enabled', 'allow_remote_fetch', 'allow_anonymous_upload', 'hotlink_enabled', 'review_enabled'];
    $intKeys = ['max_size_mb', 'max_batch', 'thumb_width', 'thumb_quality', 'medium_width', 'compress_quality', 'upload_rate_per_hour', 'storage_quota_mb', 'recycle_days', 'login_max_attempts', 'login_lock_minutes'];
    $ranges = [
        'max_size_mb' => [1, 100], 'max_batch' => [1, 20], 'thumb_width' => [120, 800],
        'medium_width' => [200, 2000],
        'thumb_quality' => [10, 100], 'compress_quality' => [10, 100],
        'upload_rate_per_hour' => [0, 10000], 'storage_quota_mb' => [0, 1000000],
        'recycle_days' => [1, 365], 'login_max_attempts' => [3, 20], 'login_lock_minutes' => [1, 1440],
    ];
    foreach ($input as $k => $v) {
        if (!array_key_exists($k, $defaults)) {
            continue;
        }
        if (in_array($k, $boolKeys, true)) {
            $out[$k] = ($v === true || $v === '1' || $v === 1 || $v === 'on');
            continue;
        }
        if (in_array($k, $intKeys, true)) {
            $n = (int)$v;
            if (isset($ranges[$k])) {
                $n = max($ranges[$k][0], min($ranges[$k][1], $n));
            }
            $out[$k] = $n;
            continue;
        }
        if (in_array($k, ['oss_access_key_secret', 'cos_secret_key'], true) && trim((string)$v) === '') {
            continue; // 密钥留空 = 不改
        }
        if ($k === 'allowed_ext') {
            $exts = array_values(array_unique(array_filter(array_map(function ($e) {
                return strtolower(preg_replace('/[^a-z0-9]/', '', trim($e)));
            }, explode(',', (string)$v)))));
            $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $exts = array_values(array_intersect($exts, $allowed));
            $out[$k] = $exts ? implode(',', $exts) : 'jpg,jpeg,png,gif,webp';
            continue;
        }
        if ($k === 'dark_default' && !in_array($v, ['light', 'dark'], true)) {
            continue;
        }
        if ($k === 'theme_default' && !in_array($v, ['minimal', 'apple', 'sakura', 'midnight'], true)) {
            continue;
        }
        if (in_array($k, ['theme_front', 'theme_admin'], true) && !in_array($v, ['', 'minimal', 'apple', 'sakura', 'midnight'], true)) {
            continue;
        }
        if ($k === 'storage' && !in_array($v, ['local', 'oss', 'cos'], true)) {
            continue;
        }
        if ($k === 'site_logo') {
            $v = trim((string)$v);
            if ($v === '' || preg_match('#^https?://#i', $v) || preg_match('#^(uploads/|assets/|/)#', $v)) {
                $out[$k] = mb_substr($v, 0, 500);
            }
            continue;
        }
        if ($k === 'base_url' || $k === 'oss_custom_domain' || $k === 'cos_custom_domain') {
            $out[$k] = rtrim(trim((string)$v), '/');
            continue;
        }
        if (in_array($k, ['hotlink_domains', 'ip_blacklist', 'upload_rules'], true)) {
            $out[$k] = is_string($v) ? mb_substr(trim($v), 0, 2000) : $v;
            continue;
        }
        $out[$k] = is_string($v) ? mb_substr(trim($v), 0, 200) : $v;
    }
    $dir = dirname(settings_file());
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    file_put_contents(settings_file(), json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    chmod(settings_file(), 0600);
    return $out;
}

/**
 * 把设置叠加到 config.php 的出厂配置上，返回生效配置。
 * 由 config.php 末尾调用。
 */
function settings_apply(array $config)
{
    $s = settings_get_all();
    $config['site_name'] = $s['site_name'];
    $config['site_desc'] = $s['site_desc'];
    $config['site_logo'] = $s['site_logo'];
    $config['base_url'] = $s['base_url'];
    $config['max_size'] = $s['max_size_mb'] * 1024 * 1024;
    $config['max_batch'] = $s['max_batch'];
    $exts = array_filter(array_map('trim', explode(',', $s['allowed_ext'])));
    $mimeMap = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'];
    $config['allowed_ext'] = $exts;
    $config['allowed_mime'] = array_values(array_unique(array_map(function ($e) use ($mimeMap) {
        return $mimeMap[$e] ?? '';
    }, $exts)));
    $config['allowed_mime'] = array_values(array_filter($config['allowed_mime']));
    $config['thumb_width'] = $s['thumb_width'];
    $config['thumb_quality'] = $s['thumb_quality'];
    $config['medium_width'] = $s['medium_width'];
    $config['compress_quality'] = $s['compress_quality'];
    $config['convert_webp'] = $s['convert_webp'];
    $config['storage'] = $s['storage'];
    $config['oss'] = [
        'endpoint' => $s['oss_endpoint'], 'bucket' => $s['oss_bucket'],
        'access_key_id' => $s['oss_access_key_id'], 'access_key_secret' => $s['oss_access_key_secret'],
        'custom_domain' => $s['oss_custom_domain'],
    ];
    $config['cos'] = [
        'region' => $s['cos_region'], 'bucket' => $s['cos_bucket'],
        'secret_id' => $s['cos_secret_id'], 'secret_key' => $s['cos_secret_key'],
        'custom_domain' => $s['cos_custom_domain'],
    ];
    // v1.2 开关类设置，直接挂在 config 上供各处读取
    $config['upload_rate_per_hour'] = $s['upload_rate_per_hour'];
    $config['storage_quota_mb'] = $s['storage_quota_mb'];
    $config['recycle_days'] = $s['recycle_days'];
    $config['gallery_enabled'] = $s['gallery_enabled'];
    $config['dark_default'] = $s['dark_default'];
    $config['views_enabled'] = $s['views_enabled'];
    $config['my_uploads_enabled'] = $s['my_uploads_enabled'];
    $config['allow_remote_fetch'] = $s['allow_remote_fetch'];
    $config['allow_anonymous_upload'] = $s['allow_anonymous_upload'];
    $config['login_max_attempts'] = $s['login_max_attempts'];
    $config['login_lock_minutes'] = $s['login_lock_minutes'];
    // v1.3 防盗链 / IP 黑名单 / 上传审核
    $config['hotlink_enabled'] = $s['hotlink_enabled'];
    $config['hotlink_domains'] = $s['hotlink_domains'];
    $config['ip_blacklist'] = $s['ip_blacklist'];
    $config['review_enabled'] = $s['review_enabled'];
    $config['upload_rules'] = $s['upload_rules'];
    // v1.3 布局主题：默认主题两边一起改，前后台也可各自单独选（空=跟随默认）
    $config['theme_default'] = $s['theme_default'];
    $config['theme_front'] = $s['theme_front'];
    $config['theme_admin'] = $s['theme_admin'];
    return $config;
}
