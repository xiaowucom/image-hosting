<?php
/**
 * 存储接口：本地 / OSS / COS 都实现同一套接口，
 * 换存储只需要改 config.php 里的 'storage'，不用改上传逻辑。
 */

interface StorageInterface
{
    /** 保存文件：$tmpPath 是本地临时文件，$key 是存储键名（相对路径）。成功返回可访问 URL。 */
    public function put($tmpPath, $key);
    /** 删除文件 */
    public function delete($key);
    /** 由键名拼出可访问 URL */
    public function url($key);
    /** 下载文件到本地临时路径（存储迁移用），成功返回 true */
    public function download($key, $destPath);
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../config/storage_local.php';
require_once __DIR__ . '/../config/storage_oss.php';
require_once __DIR__ . '/../config/storage_cos.php';

/** 按配置返回对应的存储实例 */
function storage(array $config)
{
    return storage_named($config['storage'] ?? 'local', $config);
}

/** 按指定类型返回存储实例（存储迁移用，不依赖当前配置的 storage） */
function storage_named($type, array $config)
{
    switch ($type) {
        case 'oss':
            return new OssStorage($config);
        case 'cos':
            return new CosStorage($config);
        case 'local':
        default:
            return new LocalStorage($config);
    }
}
