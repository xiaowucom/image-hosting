<?php
/**
 * API Token v1.1：给 PicGo / Typora 等外部工具用的上传凭证。
 *
 * 存储：data/.api_token.json（600 权限），只存哈希，不存明文。
 * 生成时只在当次响应里返回一次明文 Token，之后只显示前 6 位掩码。
 * 校验：Authorization: Bearer <token> / X-API-Token 头 / token 表单字段 / ?token=。
 * 网页前台上传不受 Token 影响；带 api=1 参数的外部上传请求在已生成 Token 时必须带 Token。
 */

function api_token_file()
{
    return __DIR__ . '/../data/.api_token.json';
}

function api_token_exists()
{
    return is_file(api_token_file());
}

/** 生成新 Token（旧的立即失效），返回明文 Token（只返回这一次） */
function api_token_generate()
{
    $token = bin2hex(random_bytes(24)); // 48 位十六进制
    $data = [
        'hash' => hash('sha256', $token),
        'prefix' => substr($token, 0, 6),
        'created_at' => date('Y-m-d H:i:s'),
    ];
    $file = api_token_file();
    file_put_contents($file, json_encode($data), LOCK_EX);
    chmod($file, 0600);
    return $token;
}

/** 撤销 Token */
function api_token_revoke()
{
    $file = api_token_file();
    if (is_file($file)) {
        unlink($file);
    }
    return true;
}

/** 已生成 Token 的掩码信息（给后台展示用，不含明文） */
function api_token_info()
{
    if (!api_token_exists()) {
        return ['exists' => false, 'prefix' => '', 'created_at' => ''];
    }
    $data = json_decode(file_get_contents(api_token_file()), true) ?: [];
    return [
        'exists' => true,
        'prefix' => $data['prefix'] ?? '',
        'created_at' => $data['created_at'] ?? '',
    ];
}

/** 从当前请求里取出 Token（头 / 字段 / 查询参数） */
function api_token_from_request()
{
    $headers = [];
    if (function_exists('getallheaders')) {
        $headers = getallheaders() ?: [];
    }
    // getallheaders 在部分环境下不可用，补读 $_SERVER
    $auth = $headers['Authorization'] ?? $headers['authorization'] ?? ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if ($auth !== '' && preg_match('/^Bearer\s+(.+)$/i', trim($auth), $m)) {
        return trim($m[1]);
    }
    if (!empty($headers['X-API-Token'])) {
        return trim($headers['X-API-Token']);
    }
    if (!empty($_SERVER['HTTP_X_API_TOKEN'])) {
        return trim($_SERVER['HTTP_X_API_TOKEN']);
    }
    if (!empty($_POST['token'])) {
        return trim($_POST['token']);
    }
    if (!empty($_GET['token'])) {
        return trim($_GET['token']);
    }
    return '';
}

/** 校验请求带的 Token 是否与已生成的一致；未生成 Token 时返回 false */
function api_token_check()
{
    $token = api_token_from_request();
    if ($token === '' || !api_token_exists()) {
        return false;
    }
    $data = json_decode(file_get_contents(api_token_file()), true) ?: [];
    if (empty($data['hash'])) {
        return false;
    }
    return hash_equals($data['hash'], hash('sha256', $token));
}

/**
 * 外部上传鉴权：请求带 api=1（PicGo / 脚本调用）且已生成 Token 时，必须带有效 Token；
 * 网页前台上传（不带 api=1）不受影响；未生成 Token 时外部上传也放行（保持 v1.0 兼容）。
 */
function api_token_require_for_external()
{
    $isExternal = isset($_GET['api']) || isset($_POST['api']);
    if (!$isExternal) {
        return;
    }
    if (api_token_exists() && !api_token_check()) {
        json_fail('外部上传需要有效的 API Token（后台生成后在 PicGo 里填好）', 1, 401);
    }
}
