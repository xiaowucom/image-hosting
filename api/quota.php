<?php
/**
 * 存储用量接口 GET /api/quota.php（公开，无需登录，v1.3）
 * 上传页显示剩余空间用，只返回用量数字，不暴露任何图片信息。
 */
$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/db.php';

$used = (int)db()->query("SELECT COALESCE(SUM(size), 0) FROM images WHERE deleted_at = '' AND pending = 0")->fetchColumn();
$quotaMb = (int)($config['storage_quota_mb'] ?? 0);
json_ok([
    'used_bytes' => $used,
    'used_mb' => round($used / 1024 / 1024, 1),
    'quota_mb' => $quotaMb,
    'remaining_mb' => $quotaMb > 0 ? max(0, round($quotaMb - $used / 1024 / 1024, 1)) : null,
]);
