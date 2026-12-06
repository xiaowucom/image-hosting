<?php
/**
 * 通用工具函数：不含任何远程调用、遥测与后门。
 * 所有函数均为纯本地逻辑。
 */

if (!function_exists('h')) {
    /** HTML 转义，防止 XSS */
    function h($s)
    {
        return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('json_ok')) {
    /** 输出成功 JSON 并结束 */
    function json_ok($data = [], $msg = 'ok')
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['code' => 0, 'msg' => $msg, 'data' => $data],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('json_fail')) {
    /** 输出失败 JSON 并结束 */
    function json_fail($msg = 'error', $code = 1, $http = 400)
    {
        http_response_code($http);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['code' => $code, 'msg' => $msg, 'data' => null],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('base_url')) {
    /** 推断站点根地址：优先用配置，其次用当前请求自动推断 */
    function base_url(array $config)
    {
        if (!empty($config['base_url'])) {
            return rtrim($config['base_url'], '/');
        }
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $dir = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/');
        // API 在 /api 子目录下，根目录要往上退一层
        if (substr($dir, -4) === '/api') {
            $dir = substr($dir, 0, -4);
        }
        return $scheme . '://' . $host . ($dir === '/' ? '' : $dir);
    }
}

if (!function_exists('random_filename')) {
    /**
     * 生成随机文件名：日期 + 16 字节随机十六进制 + 扩展名。
     * 原文件名一律丢弃，防止目录遍历与特殊字符攻击。
     */
    function random_filename($ext)
    {
        $ext = strtolower(preg_replace('/[^a-z0-9]/', '', $ext));
        return date('YmdHis') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    }
}

if (!function_exists('format_size')) {
    /** 字节数转人类可读格式 */
    function format_size($bytes)
    {
        $bytes = (int)$bytes;
        if ($bytes < 1024) return $bytes . ' B';
        if ($bytes < 1024 * 1024) return round($bytes / 1024, 1) . ' KB';
        if ($bytes < 1024 * 1024 * 1024) return round($bytes / (1024 * 1024), 2) . ' MB';
        if ($bytes < 1024 * 1024 * 1024 * 1024) return round($bytes / (1024 * 1024 * 1024), 2) . ' GB';
        return round($bytes / (1024 * 1024 * 1024 * 1024), 2) . ' TB';
    }
}

if (!function_exists('client_ip_hash')) {
    /** 客户端 IP 只存哈希，不存明文 IP */
    function client_ip_hash()
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        return hash('sha256', $ip . '|imghost-salt');
    }
}
