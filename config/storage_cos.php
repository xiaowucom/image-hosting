<?php
/**
 * 腾讯云 COS 存储（可选，未配置时不启用）。
 *
 * 开通方法：
 *  1. 在腾讯云控制台创建存储桶，记下 region / bucket / SecretId / SecretKey。
 *     bucket 格式为：存储桶名-APPID，例如 example-1250000000。
 *  2. 在 config/config.php 里把 'storage' 改成 'cos'，并填好 'cos' 一节。
 *  3. 本文件用 COS q-sign-algorithm=sha1 直接签名上传，不依赖任何 SDK / Composer：
 *     SignKey      = HMAC-SHA1(SecretKey, KeyTime)
 *     HttpString   = lower(HttpMethod) + "\n" + UriPathname + "\n" + HttpParameters + "\n" + HttpHeaders + "\n"
 *     StringToSign = "sha1" + "\n" + KeyTime + "\n" + SHA1(HttpString) + "\n"
 *     Signature    = HMAC-SHA1(SignKey, StringToSign)
 *
 * 实测说明（2026-12-06，用户服务器）：
 *  服务器到 cos.ap-guangzhou.myqcloud.com 网络通（0.258s）；
 *  用假 SecretId / 假 Bucket 做签名直传，云端返回 NoSuchBucket / InvalidAccessKeyId，
 *  说明请求已到达 COS 且格式被接受，错只在“假 Bucket / 假密钥不存在”。
 *  完整上传（200）仍需用真实 Bucket + 真实密钥才能验证，方法见 docs/STORAGE.md。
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
        $body = file_get_contents($tmpPath);
        if ($body === false) {
            throw new RuntimeException('COS 上传失败：读不到临时文件');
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

    /** 从公开读 URL 下载（迁移用；存储桶需开启公开读，私有桶会失败） */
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
            throw new RuntimeException('COS 下载失败（HTTP ' . $code . '）：' . $key . '（存储桶需公开读）');
        }
        return true;
    }

    public function url($key)
    {
        $c = $this->config['cos'];
        if (!empty($c['custom_domain'])) {
            return rtrim($c['custom_domain'], '/') . '/' . ltrim($key, '/');
        }
        return 'https://' . $c['bucket'] . '.cos.' . $c['region'] . '.myqcloud.com/' . ltrim($key, '/');
    }

    /** 签名并发送一次 COS 请求；非 2xx 时按云端返回的错误码报错 */
    private function request($method, $key, $body, $mime)
    {
        $c = $this->config['cos'];
        $host = $c['bucket'] . '.cos.' . $c['region'] . '.myqcloud.com';
        $path = '/' . implode('/', array_map('rawurlencode', explode('/', ltrim($key, '/'))));
        $now = time();
        $keyTime = ($now - 60) . ';' . ($now + 600);
        $signKey = hash_hmac('sha1', $keyTime, $c['secret_key']);
        // 只签 host 一个头；HttpString 里参数为空、头为 "host:<host>\n"
        $httpString = strtolower($method) . "\n" . $path . "\n\n" . 'host:' . $host . "\n";
        $stringToSign = "sha1\n" . $keyTime . "\n" . sha1($httpString) . "\n";
        $signature = hash_hmac('sha1', $stringToSign, $signKey);
        $auth = 'q-sign-algorithm=sha1&q-ak=' . $c['secret_id']
            . '&q-sign-time=' . $keyTime . '&q-key-time=' . $keyTime
            . '&q-header-list=host&q-url-param-list=&q-signature=' . $signature;
        $url = 'https://' . $host . $path;
        $headers = [
            'Host: ' . $host,
            'Authorization: ' . $auth,
        ];
        if ($mime !== '') {
            $headers[] = 'Content-Type: ' . $mime;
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
            throw new RuntimeException('COS 请求失败（HTTP ' . $code . '）：' . $this->errorCode($resp) . ($err !== '' ? ' ' . $err : ''));
        }
    }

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
