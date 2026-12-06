<?php
/**
 * 阿里云 OSS 存储（可选，未配置时不启用）。
 *
 * 开通方法：
 *  1. 在阿里云控制台创建 Bucket，记下 endpoint / bucket / AccessKey。
 *  2. 在 config/config.php 里把 'storage' 改成 'oss'，并填好 'oss' 一节。
 *  3. 本文件用 OSS Signature V1 直接签名上传，不依赖任何 SDK / Composer，
 *     零额外依赖。签名算法见阿里云文档“在 Authorization 头中包含 V1 签名”：
 *     Authorization = "OSS " + AccessKeyId + ":" +
 *         base64(hmac-sha1(AccessKeySecret,
 *             VERB + "\n" + Content-MD5 + "\n" + Content-Type + "\n" +
 *             Date + "\n" + CanonicalizedOSSHeaders + CanonicalizedResource))
 *
 * 实测说明（2026-12-06，用户服务器）：
 *  服务器到 oss-cn-hangzhou.aliyuncs.com 网络通（0.125s，返回 403 属正常未鉴权响应）；
 *  用假 AK / 假 Bucket 做签名直传，云端返回 NoSuchBucket / InvalidAccessKeyId，
 *  说明请求已到达 OSS 且格式被接受，错只在“假 Bucket / 假 AK 不存在”。
 *  完整上传（200）仍需用真实 Bucket + 真实 AccessKey 才能验证，
 *  方法见 docs/STORAGE.md。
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
        $body = file_get_contents($tmpPath);
        if ($body === false) {
            throw new RuntimeException('OSS 上传失败：读不到临时文件');
        }
        $mime = $this->mimeOf($tmpPath, $key);
        $this->request('PUT', $key, $body, $mime);
        return $this->url($key);
    }

    public function delete($key)
    {
        $this->request('DELETE', $key, '', '');
        return true;
    }

    /** 从公开读 URL 下载（迁移用；Bucket 需开启公开读，私有 Bucket 会失败） */
    public function download($key, $destPath)
    {
        $url = $this->url($key);
        $fp = fopen($destPath, 'w');
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FILE => $fp,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_USERAGENT => 'ImageHost-Migrate/1.0',
        ]);
        $ok = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        fclose($fp);
        if (!$ok || $code !== 200 || filesize($destPath) === 0) {
            @unlink($destPath);
            throw new RuntimeException('OSS 下载失败（HTTP ' . $code . '）：' . $key . '（Bucket 需公开读）');
        }
        return true;
    }

    public function url($key)
    {
        $c = $this->config['oss'];
        if (!empty($c['custom_domain'])) {
            return rtrim($c['custom_domain'], '/') . '/' . ltrim($key, '/');
        }
        return 'https://' . $c['bucket'] . '.' . $c['endpoint'] . '/' . ltrim($key, '/');
    }

    /** 签名并发送一次 OSS 请求；非 2xx 时按云端返回的错误码报错 */
    private function request($method, $key, $body, $mime)
    {
        $c = $this->config['oss'];
        $bucket = $c['bucket'];
        $date = gmdate('D, d M Y H:i:s \G\M\T');
        $md5 = $body !== '' ? base64_encode(md5($body, true)) : '';
        $resource = '/' . $bucket . '/' . ltrim($key, '/');
        $stringToSign = $method . "\n" . $md5 . "\n" . $mime . "\n" . $date . "\n" . $resource;
        $sig = base64_encode(hash_hmac('sha1', $stringToSign, $c['access_key_secret'], true));
        $url = 'https://' . $bucket . '.' . $c['endpoint'] . '/' . ltrim($key, '/');
        $headers = [
            'Date: ' . $date,
            'Authorization: OSS ' . $c['access_key_id'] . ':' . $sig,
        ];
        if ($mime !== '') {
            $headers[] = 'Content-Type: ' . $mime;
        }
        if ($md5 !== '') {
            $headers[] = 'Content-MD5: ' . $md5;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $body !== '' ? $body : null,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($resp === false || $code < 200 || $code >= 300) {
            throw new RuntimeException('OSS 请求失败（HTTP ' . $code . '）：' . $this->errorCode($resp) . ($err !== '' ? ' ' . $err : ''));
        }
    }

    /** 从云端返回的 XML 里取 <Code>，取不到就返回原文前 200 字 */
    private function errorCode($resp)
    {
        if (is_string($resp) && preg_match('#<Code>([^<]+)</Code>#', $resp, $m)) {
            return $m[1];
        }
        return is_string($resp) ? mb_substr($resp, 0, 200) : '';
    }

    private function mimeOf($tmpPath, $key)
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $tmpPath) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        if ($mime !== '' && strpos($mime, 'image/') === 0) {
            return $mime;
        }
        $ext = strtolower(pathinfo($key, PATHINFO_EXTENSION));
        $map = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'];
        return $map[$ext] ?? 'application/octet-stream';
    }
}
