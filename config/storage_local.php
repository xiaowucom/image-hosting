<?php
/**
 * 本地存储：默认方式，文件保存在 uploads/ 年/月/ 子目录。
 * 目录穿越防护：$key 只允许字母、数字、下划线、连字符、点与斜杠，
 * 且不允许出现 ".."。
 */

class LocalStorage implements StorageInterface
{
    private $root;
    private $config;

    public function __construct(array $config)
    {
        $this->config = $config;
        $this->root = rtrim($config['local_dir'], '/');
        if (!is_dir($this->root)) {
            mkdir($this->root, 0755, true);
        }
    }

    public function put($tmpPath, $key)
    {
        $key = $this->safeKey($key);
        $dest = $this->root . '/' . $key;
        $dir = dirname($dest);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        // 上传文件用 move_uploaded_file，远程拉取的文件用 rename/copy
        if (is_uploaded_file($tmpPath)) {
            if (!move_uploaded_file($tmpPath, $dest)) {
                throw new RuntimeException('文件保存失败');
            }
        } else {
            if (!rename($tmpPath, $dest)) {
                throw new RuntimeException('文件保存失败');
            }
        }
        chmod($dest, 0644);
        return $this->url($key);
    }

    public function delete($key)
    {
        $key = $this->safeKey($key);
        $file = $this->root . '/' . $key;
        if (is_file($file)) {
            unlink($file);
        }
        return true;
    }

    public function download($key, $destPath)
    {
        $key = $this->safeKey($key);
        $file = $this->root . '/' . $key;
        if (!is_file($file)) {
            throw new RuntimeException('本地文件不存在：' . $key);
        }
        if (!copy($file, $destPath)) {
            throw new RuntimeException('本地文件读取失败：' . $key);
        }
        return true;
    }

    public function url($key)
    {
        $key = $this->safeKey($key);
        return base_url($this->config) . '/uploads/' . $key;
    }

    /** 键名白名单校验，拒绝一切目录穿越 */
    private function safeKey($key)
    {
        $key = str_replace('\\', '/', (string)$key);
        if (strpos($key, '..') !== false || $key === '' || $key[0] === '/') {
            throw new InvalidArgumentException('非法的文件路径');
        }
        if (!preg_match('#^[A-Za-z0-9_\-./]+$#', $key)) {
            throw new InvalidArgumentException('非法的文件路径');
        }
        return $key;
    }
}
