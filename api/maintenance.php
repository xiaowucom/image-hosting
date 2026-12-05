<?php
/**
 * 运维操作接口 POST /api/maintenance.php（仅管理员 + CSRF）
 * action：repair_thumbs（补缩略图）/ clean_orphans（清孤儿文件）/
 *   purge_trash（清理过期回收站）/ delete_install（删除 install.php）/
 *   test_storage（测试当前存储连接：OSS ListBuckets / COS 简单探测）
 */
require_once __DIR__ . '/../lib/auth.php';
$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/maintenance.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('仅支持 POST', 1, 405);
}
if (!admin_logged_in()) {
    json_fail('请先登录管理员', 1, 401);
}
if (!csrf_check($_POST['csrf'] ?? '')) {
    json_fail('安全校验失败，请刷新页面重试', 1, 403);
}
$action = $_POST['action'] ?? '';
try {
    if ($action === 'repair_thumbs') {
        list($ok, $fail) = repair_thumbs($config);
        json_ok(['ok' => $ok, 'fail' => $fail], "补生成完成：成功 {$ok} 张" . ($fail ? "，失败 {$fail} 张" : ''));
    }
    if ($action === 'clean_orphans') {
        $n = clean_orphans($config);
        json_ok(['cleaned' => $n], "已清理 {$n} 个孤儿文件");
    }
    if ($action === 'purge_trash') {
        $rows = db_purge_trash($config['recycle_days'] ?? 30);
        // 顺带删这些图的文件
        require_once __DIR__ . '/../lib/storage.php';
        $store = storage($config);
        foreach ($rows as $row) {
            try { $store->delete($row['path']); } catch (Throwable $ignored) {}
            if (!empty($row['thumb_path'])) {
                try { $store->delete($row['thumb_path']); } catch (Throwable $ignored) {}
            }
        }
        json_ok(['purged' => count($rows)], '已彻底清理 ' . count($rows) . ' 张过期回收站图片');
    }
    if ($action === 'delete_install') {
        $f = __DIR__ . '/../install.php';
        if (!is_file($f)) {
            json_ok([], 'install.php 已不存在');
        }
        if (@unlink($f)) {
            json_ok([], 'install.php 已删除');
        }
        json_fail('删除失败，请检查文件权限');
    }
    if ($action === 'test_storage') {
        if ($config['storage'] === 'local') {
            $dir = $config['local_dir'];
            $writable = is_dir($dir) && is_writable($dir);
            json_ok(['ok' => $writable], $writable ? '本地存储正常，uploads/ 可写' : '本地存储不可写，请检查 uploads/ 权限');
        }
        // OSS / COS：用一个带错误签名的探测请求看能否通到云端（与 v1.1 自测同款思路）
        $host = $config['storage'] === 'oss'
            ? 'https://' . ($config['oss']['endpoint'] ?: 'oss-cn-hangzhou.aliyuncs.com')
            : 'https://cos.' . ($config['cos']['region'] ?: 'ap-guangzhou') . '.myqcloud.com';
        $ch = curl_init($host . '/');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_NOBODY => true]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code > 0) {
            json_ok(['ok' => true], '已连通 ' . ($config['storage'] === 'oss' ? '阿里云 OSS' : '腾讯云 COS') . '（HTTP ' . $code . '），请用真实 Bucket + 密钥上传一张图做最终验证');
        }
        json_fail('连接失败，请检查 endpoint / region 与服务器网络');
    }
    json_fail('未知操作');
} catch (Throwable $e) {
    json_fail($e->getMessage());
}
