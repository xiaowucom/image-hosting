<?php
/**
 * 管理员登录：密码不在代码里写死。
 * 首次使用请打开 install.php 设置密码，哈希保存在 data/.admin.json（600 权限）。
 * 忘记密码：删除 data/.admin.json，重新打开 install.php 设置即可。
 */

session_start();

function admin_file()
{
    return __DIR__ . '/../data/.admin.json';
}

function admin_is_set()
{
    return is_file(admin_file());
}

/** 设置管理员密码（仅 install.php 调用） */
function admin_set_password($password)
{
    if (mb_strlen($password) < 6) {
        throw new RuntimeException('管理员密码至少 6 位');
    }
    $data = ['hash' => password_hash($password, PASSWORD_DEFAULT), 'created_at' => date('Y-m-d H:i:s')];
    $file = admin_file();
    file_put_contents($file, json_encode($data), LOCK_EX);
    chmod($file, 0600);
}

/** 后台改密码：校验旧密码后换新密码 */
function admin_change_password($oldPassword, $newPassword)
{
    if (!admin_check_password($oldPassword)) {
        throw new RuntimeException('当前密码不正确');
    }
    admin_set_password($newPassword);
}

/** 校验密码 */
function admin_check_password($password)
{
    if (!admin_is_set()) {
        return false;
    }
    $data = json_decode(file_get_contents(admin_file()), true);
    if (empty($data['hash'])) {
        return false;
    }
    return password_verify((string)$password, $data['hash']);
}

/** 当前会话是否已登录管理员 */
function admin_logged_in()
{
    return !empty($_SESSION['imghost_admin']) && $_SESSION['imghost_admin'] === true;
}

/** 要求登录，未登录则跳转到 install 或登录页 */
function admin_require_login()
{
    if (!admin_is_set()) {
        header('Location: install.php');
        exit;
    }
    if (!admin_logged_in()) {
        header('Location: admin.php?need_login=1');
        exit;
    }
}

/** 生成 / 校验 CSRF token（删除操作用） */
function csrf_token()
{
    if (empty($_SESSION['imghost_csrf'])) {
        $_SESSION['imghost_csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['imghost_csrf'];
}

function csrf_check($token)
{
    // 注意：会话 token 为空时必须直接拒绝，否则空 token 会与空会话互相“等于”
    $session = $_SESSION['imghost_csrf'] ?? '';
    if ($session === '' || !is_string($token) || $token === '') {
        return false;
    }
    return hash_equals($session, $token);
}
