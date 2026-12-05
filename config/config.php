<?php
/**
 * 图床系统 - 主配置文件
 * 出厂默认值。v1.2 起后台设置页的设置存在 data/settings.json，
 * 会在文件末尾叠加到这里，优先级高于这里的值；直接改这里仍可作为默认值。
 * 不要把真实密码、密钥写进 git 或公开演示站。
 */

$config = [
    // 站点标题（显示在首页顶部）
    'site_name' => '小吾图床',
    // 站点副标题
    'site_desc' => '轻量、快速、免费的图片托管',
    // 站点根地址，留空则自动推断。换域名后改成新域名，例如 https://img.example.com
    // 注意：末尾不要加斜杠 /
    'base_url' => '',

    // 上传限制：单个文件最大 5MB（单位：字节）
    'max_size' => 5 * 1024 * 1024,

    // v1.1 图片处理（需 GD 扩展；GD 不可用时自动跳过，不阻塞上传）
    'thumb_width' => 320,   // 缩略图最长边（px），不放大
    'thumb_quality' => 80,  // 缩略图质量 0-100
    'compress_quality' => 82, // 原图压缩质量 0-100
    // JPG / PNG 上传时自动转 WebP（GIF 不转，保动画；WebP 本身不转）
    // 转完反而更大时自动保留原格式
    'convert_webp' => true,
    // 允许的图片类型（扩展名 + MIME 一起校验，缺一不可）
    'allowed_ext'  => ['jpg', 'jpeg', 'png', 'gif', 'webp'],
    'allowed_mime' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],

    // 存储方式：local（本地，默认）/ oss（阿里云 OSS，需另配）/ cos（腾讯云 COS，需另配）
    'storage' => 'local',
    // 本地存储根目录（相对项目根目录）
    'local_dir' => __DIR__ . '/../uploads',

    // 阿里云 OSS 配置（仅当 storage = oss 时生效，见 config/storage_oss.php）
    'oss' => [
        'endpoint'        => '', // 例如 oss-cn-hangzhou.aliyuncs.com
        'bucket'          => '',
        'access_key_id'   => '',
        'access_key_secret' => '',
        // 自定义域名（可选，留空则用 bucket 域名）
        'custom_domain'   => '',
    ],

    // 腾讯云 COS 配置（仅当 storage = cos 时生效，见 config/storage_cos.php）
    'cos' => [
        'region'     => '', // 例如 ap-guangzhou
        'bucket'     => '', // 格式：bucketname-1234567890
        'secret_id'  => '',
        'secret_key' => '',
        'custom_domain' => '',
    ],

    // 管理后台：密码不在这里写死。
    // 首次打开 install.php 设置管理员密码，密码哈希保存在 data/.admin.json（权限 600）。
    // 忘记密码：删除 data/.admin.json 后重新打开 install.php 设置。
];

// v1.2：后台设置（data/settings.json）叠加到出厂配置上
require_once __DIR__ . '/../lib/settings.php';
return settings_apply($config);
