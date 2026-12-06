<?php
/**
 * 上传校验与保存：所有上传入口（本地上传、粘贴上传、远程 URL 拉取）
 * 都走这里，规则只写一份。
 *
 * 安全规则：
 *  1. 只允许 jpg / jpeg / png / gif / webp（扩展名 + MIME + 真实图片头三重校验）；
 *  2. 单文件不超过 config 里的 max_size（默认 5MB）；
 *  3. 原文件名一律丢弃，改用随机文件名，防目录遍历与特殊字符；
 *  4. 不执行任何外部命令、不做远程代码引入（本文件无任何命令执行函数）。
 */

/** 校验一个已落盘的临时文件是不是合法图片，返回 [扩展名, MIME, 宽, 高] */
function validate_image_file($tmpPath, array $config)
{
    if (!is_file($tmpPath) || filesize($tmpPath) === 0) {
        throw new RuntimeException('文件为空或不存在');
    }
    if (filesize($tmpPath) > $config['max_size']) {
        throw new RuntimeException('文件超过大小限制（最大 ' . format_size($config['max_size']) . '）');
    }
    // 真实 MIME（读文件头，不是看扩展名）
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $tmpPath) : '';
    if ($finfo) finfo_close($finfo);
    if (!in_array($mime, $config['allowed_mime'], true)) {
        throw new RuntimeException('不支持的图片类型（仅支持 JPG / PNG / GIF / WebP）');
    }
    // 真实图片头校验：getimagesize 读不到宽高就不是图片
    $info = @getimagesize($tmpPath);
    if ($info === false) {
        throw new RuntimeException('文件不是有效的图片');
    }
    // 扩展名与 MIME 必须对应，防止改后缀绕过
    $mimeToExt = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    $ext = $mimeToExt[$mime] ?? '';
    if ($ext === '' || !in_array($ext, $config['allowed_ext'], true)) {
        throw new RuntimeException('不支持的图片类型');
    }
    return ['ext' => $ext, 'mime' => $mime, 'width' => (int)$info[0], 'height' => (int)$info[1]];
}

/**
 * 保存一个已校验的临时文件到存储，并写数据库记录。
 * $originalName 仅用于后台展示，不参与任何路径拼接。
 * $pending 为 true 时图片进入待审核状态（v1.3 上传审核），不公开、不计数。
 */
function save_uploaded_image($tmpPath, $originalName, array $config, $pending = false)
{
    $check = validate_image_file($tmpPath, $config);
    require_once __DIR__ . '/image.php';
    // v1.3：手机照片按 EXIF 自动转正（先转正再压缩，宽高随之修正）
    $fixed = img_fix_orientation($tmpPath, $check['mime'], $check['width'], $check['height']);
    if ($fixed !== null) {
        $check['width'] = $fixed['width'];
        $check['height'] = $fixed['height'];
    }
    // v1.1：先压缩 / 转 WebP（就地改写临时文件），再按最终格式入库
    $compressed = img_compress_in_place($tmpPath, $check, $config);
    if ($compressed !== null) {
        $check = $compressed;
    }
    // v1.2 去重：同一文件只存一份，重复上传直接返回已有图片
    $hash = hash_file('sha256', $tmpPath) ?: '';
    if ($hash !== '') {
        $existing = db_find_by_hash($hash);
        if ($existing) {
            return [
                'id' => (int)$existing['id'],
                'url' => $existing['url'],
                'thumb_url' => $existing['thumb_url'] ?: $existing['url'],
                'name' => $existing['filename'],
                'size' => format_size((int)$existing['size']),
                'size_bytes' => (int)$existing['size'],
                'width' => (int)$existing['width'],
                'height' => (int)$existing['height'],
                'duplicate' => true,
                'pending' => false,
                'medium_url' => $existing['medium_url'] ?? '',
            ];
        }
    }
    // v1.1：生成缩略图（最长边 thumb_width，默认 320px）
    $thumb = img_make_thumb($tmpPath, $check['mime'], $check['width'], $check['height'], $config);
    // v1.3：生成中图（最长边 medium_width，默认 1024px；小图不生成）
    $medium = img_make_medium($tmpPath, $check['mime'], $check['width'], $check['height'], $config);
    // 注意：put() 会把临时文件移走，所以大小要先读出来
    $size = filesize($tmpPath) ?: 0;
    $key = date('Y') . '/' . date('m') . '/' . random_filename($check['ext']);
    $store = storage($config);
    $url = $store->put($tmpPath, $key);
    $thumbPath = '';
    $thumbUrl = '';
    if ($thumb !== null) {
        try {
            $thumbKey = 'thumbs/' . date('Y') . '/' . date('m') . '/' . random_filename($thumb['ext']);
            $thumbUrl = $store->put($thumb['path'], $thumbKey);
            $thumbPath = $thumbKey;
        } catch (Throwable $e) {
            // 缩略图失败不阻塞上传，原图已保存
            $thumbPath = '';
            $thumbUrl = '';
        } finally {
            if (is_file($thumb['path'])) {
                @unlink($thumb['path']);
            }
        }
    }
    $mediumPath = '';
    $mediumUrl = '';
    if ($medium !== null) {
        try {
            $mediumKey = 'medium/' . date('Y') . '/' . date('m') . '/' . random_filename($medium['ext']);
            $mediumUrl = $store->put($medium['path'], $mediumKey);
            $mediumPath = $mediumKey;
        } catch (Throwable $e) {
            $mediumPath = '';
            $mediumUrl = '';
        } finally {
            if (is_file($medium['path'])) {
                @unlink($medium['path']);
            }
        }
    }
    $id = db_insert_image([
        'filename'      => basename($key),
        'original_name' => mb_substr((string)$originalName, 0, 120),
        'size'          => $size,
        'mime'          => $check['mime'],
        'width'         => $check['width'],
        'height'        => $check['height'],
        'path'          => $key,
        'url'           => $url,
        'thumb_path'    => $thumbPath,
        'thumb_url'     => $thumbUrl,
        'medium_path'   => $mediumPath,
        'medium_url'    => $mediumUrl,
        'hash'          => $hash,
        'pending'       => $pending ? 1 : 0,
    ]);
    return [
        'id'        => $id,
        'url'       => $url,
        'thumb_url' => $thumbUrl ?: $url,
        'medium_url' => $mediumUrl,
        'name'      => basename($key),
        'size'      => format_size($size),
        'size_bytes' => $size,
        'width'     => $check['width'],
        'height'    => $check['height'],
        'duplicate' => false,
        'pending'   => $pending ? true : false,
    ];
}

/** 从远程 URL 拉取图片到本地临时文件（带大小与类型限制，防 SSRF 基础版） */
function fetch_remote_image($url, array $config)
{
    $url = trim((string)$url);
    if (!preg_match('#^https?://#i', $url)) {
        throw new RuntimeException('只支持 http / https 图片地址');
    }
    $host = parse_url($url, PHP_URL_HOST);
    if ($host === null) {
        throw new RuntimeException('图片地址无效');
    }
    // 基础 SSRF 防护：拒绝内网地址（localhost、10/8、172.16/12、192.168/16、169.254/16）
    // 注意：host 本身就是 IP 字面量时，gethostbyname 会原样返回，要直接用它判断
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        $ip = $host;
    } else {
        $ip = gethostbyname($host);
        if ($ip === $host) {
            throw new RuntimeException('无法解析图片地址');
        }
    }
    $long = ip2long($ip);
    $isPrivate = $ip === '127.0.0.1'
        || ($long >= ip2long('10.0.0.0') && $long <= ip2long('10.255.255.255'))
        || ($long >= ip2long('172.16.0.0') && $long <= ip2long('172.31.255.255'))
        || ($long >= ip2long('192.168.0.0') && $long <= ip2long('192.168.255.255'))
        || ($long >= ip2long('169.254.0.0') && $long <= ip2long('169.254.255.255'));
    if ($isPrivate) {
        throw new RuntimeException('不允许拉取内网地址的图片');
    }

    $tmp = tempnam(sys_get_temp_dir(), 'imghost_');
    $fp = fopen($tmp, 'w');
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_FILE           => $fp,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_USERAGENT      => 'ImageHost/1.0',
        CURLOPT_SSL_VERIFYPEER => true,
        // 超过上限立即中断，避免被大文件拖垮
        CURLOPT_NOPROGRESS     => false,
        CURLOPT_PROGRESSFUNCTION => function ($ch, $dlTotal, $dlNow) use ($config) {
            return ($dlNow > $config['max_size']) ? 1 : 0;
        },
    ]);
    $ok = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    fclose($fp);
    if (!$ok || $httpCode !== 200) {
        @unlink($tmp);
        throw new RuntimeException('远程图片下载失败（HTTP ' . $httpCode . '）');
    }
    return $tmp;
}
