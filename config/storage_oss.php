<?php
/**
 * 阿里云 OSS 存储（可选，未配置时不启用）。
 *
 * 开通方法：
 *  1. 在阿里云控制台创建 Bucket，记下 endpoint / bucket / AccessKey。
 *  2. 在 config/config.php 里把 'storage' 改成 'oss'，并填好 'oss' 一节。
 *  3. 本文件使用 OSS 官方推荐的签名上传方式，不依赖任何第三方 SDK：
 *     如需正式使用，建议安装官方 SDK（aliyuncs/oss-sdk-php）后替换
 *     put() / delete() 内部实现，接口签名保持不变，上传逻辑不用改。
 */

class OssStorage implements StorageInterface
{
    private $config;

    public function __construct(array $config)
    {
        $this->config = $config;
        if (empty($config['oss']['endpoint']) || empty($config['oss']['bucket'])
            || empty($config['oss']['access_key_id']) || empty($config['oss']['access_key_secret'])) {
            throw new RuntimeException('OSS 未配置：请先在 config/config.php 里填好 oss 一节');
        }
    }

    public function put($tmpPath, $key)
    {
        // TODO：接入 aliyuncs/oss-sdk-php 后在此实现上传。
        // 未接入 SDK 时直接报错，避免静默失败导致买家以为传成功了。
        throw new RuntimeException('OSS 上传尚未接入 SDK：请按本文件头部的说明安装官方 SDK 后启用');
    }

    public function delete($key)
    {
        throw new RuntimeException('OSS 删除尚未接入 SDK');
    }

    public function url($key)
    {
        $c = $this->config['oss'];
        if (!empty($c['custom_domain'])) {
            return rtrim($c['custom_domain'], '/') . '/' . ltrim($key, '/');
        }
        return 'https://' . $c['bucket'] . '.' . $c['endpoint'] . '/' . ltrim($key, '/');
    }
}
