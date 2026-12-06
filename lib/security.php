<?php
/**
 * 安全辅助 v1.2：登录限流 + 登录日志 + 上传限流 + 存储配额。
 * 全部用 data/ 下的 JSON 文件存状态，不动数据库结构，升级无痛。
 */

function security_dir()
{
    return __DIR__ . '/../data';
}

function security_read_json($name, $default)
{
    $file = security_dir() . '/' . $name;
    if (!is_file($file)) {
        return $default;
    }
    $data = json_decode(file_get_contents($file), true);
    return is_array($data) ? $data : $default;
}

function security_write_json($name, $data)
{
    $file = security_dir() . '/' . $name;
    file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    @chmod($file, 0600);
}

function client_ip()
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    return $ip;
}

/** ---------- 登录限流 ---------- */
/** 返回剩余锁定秒数，0 表示未锁定 */
function login_lock_remaining($ip, $maxAttempts, $lockMinutes)
{
    $st = security_read_json('login_attempts.json', []);
    $rec = $st[$ip] ?? null;
    if (!$rec) {
        return 0;
    }
    if (($rec['locked_until'] ?? 0) > time()) {
        return (int)($rec['locked_until'] - time());
    }
    // 锁过期且超过 1 小时未再失败，清掉计数
    if (time() - ($rec['last_fail'] ?? 0) > 3600) {
        unset($st[$ip]);
        security_write_json('login_attempts.json', $st);
    }
    return 0;
}

function login_record_fail($ip, $maxAttempts, $lockMinutes)
{
    $st = security_read_json('login_attempts.json', []);
    $rec = $st[$ip] ?? ['fails' => 0, 'last_fail' => 0, 'locked_until' => 0];
    $rec['fails'] = ($rec['fails'] ?? 0) + 1;
    $rec['last_fail'] = time();
    if ($rec['fails'] >= $maxAttempts) {
        $rec['locked_until'] = time() + $lockMinutes * 60;
    }
    $st[$ip] = $rec;
    security_write_json('login_attempts.json', $st);
    return $rec;
}

function login_record_success($ip)
{
    $st = security_read_json('login_attempts.json', []);
    unset($st[$ip]);
    security_write_json('login_attempts.json', $st);
}

/** 登录日志：最多保留 200 条 */
function login_log($ip, $ok, $reason = '')
{
    $log = security_read_json('login_log.json', []);
    array_unshift($log, [
        'time' => date('Y-m-d H:i:s'),
        'ip' => $ip,
        'ok' => $ok ? 1 : 0,
        'reason' => $reason,
    ]);
    security_write_json('login_log.json', array_slice($log, 0, 200));
}

/** ---------- 上传限流 ---------- */
/** 返回 [是否允许, 原因]；每小时每 IP 最多 N 张，0 = 不限 */
function upload_rate_check($ip, $perHour)
{
    $perHour = (int)$perHour;
    if ($perHour <= 0) {
        return [true, ''];
    }
    $st = security_read_json('upload_rate.json', []);
    $hour = date('Y-m-d H:00');
    $key = $ip . '|' . $hour;
    $count = $st[$key] ?? 0;
    if ($count >= $perHour) {
        return [false, '上传太频繁了，每小时最多 ' . $perHour . ' 张，稍后再试'];
    }
    return [true, ''];
}

function upload_rate_hit($ip)
{
    $st = security_read_json('upload_rate.json', []);
    $hour = date('Y-m-d H:00');
    $key = $ip . '|' . $hour;
    $st[$key] = ($st[$key] ?? 0) + 1;
    // 只保留最近 3 小时的计数
    foreach ($st as $k => $v) {
        if (strpos($k, $hour) === false && strpos($k, date('Y-m-d H:00', time() - 3600)) === false && strpos($k, date('Y-m-d H:00', time() - 7200)) === false) {
            unset($st[$k]);
        }
    }
    security_write_json('upload_rate.json', $st);
}

/** ---------- 存储配额 ---------- */
/** 返回 [是否允许, 原因]；配额 MB，0 = 不限；$newBytes 为本次要新增的字节 */
/** ---------- 上传 IP 黑名单 v1.3 ---------- */
/** $list：逗号/换行分隔的 IP，支持单个 IP 与 CIDR（如 1.2.3.0/24）。管理员不受限。 */
function ip_is_blocked($ip, $list)
{
    $ip = trim((string)$ip);
    if ($ip === '' || $ip === 'unknown') {
        return false;
    }
    $entries = preg_split('/[,\r\n]+/', (string)$list, -1, PREG_SPLIT_NO_EMPTY);
    $long = ip2long($ip);
    foreach ($entries as $e) {
        $e = trim($e);
        if ($e === '') {
            continue;
        }
        if (strpos($e, '/') !== false) {
            list($net, $bits) = explode('/', $e, 2);
            $bits = (int)$bits;
            $netLong = ip2long(trim($net));
            if ($long === false || $netLong === false || $bits < 0 || $bits > 32) {
                continue;
            }
            $mask = $bits === 0 ? 0 : (~0 << (32 - $bits));
            if (($long & $mask) === ($netLong & $mask)) {
                return true;
            }
        } elseif ($e === $ip) {
            return true;
        }
    }
    return false;
}

function storage_quota_check($pdo, $quotaMb, $newBytes)
{
    $quotaMb = (int)$quotaMb;
    if ($quotaMb <= 0) {
        return [true, ''];
    }
    $used = (int)$pdo->query("SELECT COALESCE(SUM(size),0) FROM images WHERE deleted_at = ''")->fetchColumn();
    if ($used + $newBytes > $quotaMb * 1024 * 1024) {
        return [false, '存储空间已满（配额 ' . $quotaMb . ' MB，已用 ' . round($used / 1024 / 1024, 1) . ' MB），请联系管理员清理'];
    }
    return [true, ''];
}
