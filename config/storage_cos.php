<?php
/**
 * 腾讯云 COS 存储（可选，未配置时不启用）。
 *
 * 开通方法：
 *  1. 在腾讯云控制台创建存储桶，记下 region / bucket / SecretId / SecretKey。
 *     bucket 格式为：存储桶名-APPID，例如 example-1250000000。
 *  2. 在 config/config.php 里把 'storage' 改成 'cos'，并填好 'cos' 一节。
 *  3. 本文件预留了接口位置，建议安装官方 SDK（qcloud/cos-sdk-v5）后
 *     替换 put() / delete() 内部实现，接口签名保持不变，上传逻辑不用改。
 */

class CosStorage implements StorageInterface
{
    private $config;

    public function __construct(array $config)
    {
        $this->config = $config;
        if (empty($config['cos']['region']) || empty($config['cos']['bucket'])
            || empty($config['cos']['secret_id']) || empty($config['cos']['secret_key'])) {
            throw new RuntimeException('COS 未配置：请先在 config/config.php 里填好 cos 一节');
        }
    }

    public function put($tmpPath, $key)
    {
        // TODO：接入 qcloud/cos-sdk-v5 后在此实现上传。
        throw new RuntimeException('COS 上传尚未接入 SDK：请按本文件头部的说明安装官方 SDK 后启用');
    }

    public function delete($key)
    {
        throw new RuntimeException('COS 删除尚未接入 SDK');
    }

    public function url($key)
    {
        $c = $this->config['cos'];
        if (!empty($c['custom_domain'])) {
            return rtrim($c['custom_domain'], '/') . '/' . ltrim($key, '/');
        }
        return 'https://' . $c['bucket'] . '.cos.' . $c['region'] . '.myqcloud.com/' . ltrim($key, '/');
    }
}
