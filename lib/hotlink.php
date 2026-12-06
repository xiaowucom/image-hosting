<?php
/**
 * 防盗链 v1.3：检查请求来源是否允许引用本站图片。
 * 规则：开了开关才拦；空 Referer（直接访问、聊天 App 内打开）放行；
 * 本站域名 + 白名单域名（含子域名）放行；其余外链返回 403。
 * 注意：这只能拦住走 view.php 的引用；直接图片地址（/uploads/...）由
 * Web 服务器层拦，nginx 配置见 docs/nginx-hotlink.conf，后台设置页可直接复制。
 */

require_once __DIR__ . '/helpers.php';

/** 返回 [是否允许, 原因] */
function hotlink_check(array $config)
{
    if (empty($config['hotlink_enabled'])) {
        return [true, ''];
    }
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    if ($ref === '') {
        return [true, ''];
    }
    $host = strtolower((string)parse_url($ref, PHP_URL_HOST));
    if ($host === '') {
        return [true, ''];
    }
    $allowed = [];
    $own = strtolower((string)parse_url(base_url($config), PHP_URL_HOST));
    if ($own !== '') {
        $allowed[] = $own;
    }
    $httpHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    if ($httpHost !== '') {
        $allowed[] = $httpHost;
    }
    $extra = preg_split('/[,\r\n]+/', (string)($config['hotlink_domains'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
    foreach ($extra as $d) {
        $d = strtolower(trim($d));
        if ($d !== '') {
            $allowed[] = $d;
        }
    }
    foreach ($allowed as $d) {
        if ($host === $d || substr($host, -strlen('.' . $d)) === '.' . $d) {
            return [true, ''];
        }
    }
    return [false, '本站图片不允许在 ' . $host . ' 上外链引用'];
}

/** 生成当前站点的 nginx 防盗链配置（直接图片地址用，后台设置页展示） */
function hotlink_nginx_snippet(array $config)
{
    $host = parse_url(base_url($config), PHP_URL_HOST) ?: ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $extra = array_filter(array_map('trim', preg_split('/[,\r\n]+/', (string)($config['hotlink_domains'] ?? ''), -1, PREG_SPLIT_NO_EMPTY)));
    $domains = implode(' ', array_merge([$host], $extra));
    return "location ^~ /img/uploads/ {\n"
        . "    valid_referers none blocked {$domains};\n"
        . "    if (\$invalid_referer) {\n"
        . "        return 403;\n"
        . "    }\n"
        . "}\n"
        . "# 说明：把上面这段加到 nginx 站点配置里（/img/ 是图床的安装路径，按实际路径改），\n"
        . "# 然后 nginx -t && nginx -s reload。直接图片地址的外链会被拦，空 Referer 直接访问放行。";
}
