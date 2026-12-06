<?php
/**
 * 图片处理 v1.1：缩略图 + 自动压缩 / 转 WebP（GD 实现，零依赖）。
 *
 * 规则：
 *  1. GIF 不转 WebP（会丢动画），只做缩略图（取首帧静态图）；
 *  2. JPG / PNG 在开启 convert_webp 且 GD 支持 imagewebp 时转 WebP，
 *     否则 JPG 按 compress_quality 重编码、PNG 按默认压缩重编码；
 *  3. 缩略图最长边默认 320px，不放大；优先存 WebP，GD 不支持 WebP 时存 JPG；
 *  4. GD 不可用时静默跳过压缩与缩略图，原图照常保存（不阻塞上传）。
 */

/** 从文件加载 GD 图像资源，失败返回 null */
function img_load($path, $mime)
{
    if (!extension_loaded('gd')) {
        return null;
    }
    switch ($mime) {
        case 'image/jpeg':
            return function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($path) : null;
        case 'image/png':
            return function_exists('imagecreatefrompng') ? @imagecreatefrompng($path) : null;
        case 'image/gif':
            return function_exists('imagecreatefromgif') ? @imagecreatefromgif($path) : null;
        case 'image/webp':
            return function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : null;
        default:
            return null;
    }
}

/** 把 GD 图像按目标格式写入文件，返回是否成功 */
function img_save($im, $path, $mime, $quality)
{
    switch ($mime) {
        case 'image/webp':
            return function_exists('imagewebp') ? imagewebp($im, $path, (int)$quality) : false;
        case 'image/jpeg':
            return imagejpeg($im, $path, (int)$quality);
        case 'image/png':
            // PNG quality 0-100 换算成压缩等级 0-9（数值越大文件越小）
            $level = (int)round((100 - (int)$quality) / 100 * 9);
            return imagepng($im, $path, max(0, min(9, $level)));
        case 'image/gif':
            return imagegif($im, $path);
        default:
            return false;
    }
}

/**
 * v1.3 手机照片自动转正：按 EXIF Orientation 把 JPEG 转正（就地改写）。
 * 只处理 image/jpeg 且 PHP 有 exif 扩展时；返回转正后的 [width, height]，不需转返回 null。
 */
function img_fix_orientation($tmpPath, $mime, $width, $height)
{
    if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) {
        return null;
    }
    $exif = @exif_read_data($tmpPath);
    $orient = (int)($exif['Orientation'] ?? 1);
    if ($orient < 2 || $orient > 8) {
        return null;
    }
    $im = img_load($tmpPath, $mime);
    if ($im === false || $im === null) {
        return null;
    }
    // 3: 180°, 6: 顺时针 90°, 8: 逆时针 90°；2/4/5/7 带镜像
    switch ($orient) {
        case 2: imageflip($im, IMG_FLIP_HORIZONTAL); break;
        case 3: $im = imagerotate($im, 180, 0); break;
        case 4: imageflip($im, IMG_FLIP_VERTICAL); break;
        case 5: imageflip($im, IMG_FLIP_HORIZONTAL); $im = imagerotate($im, 270, 0); break;
        case 6: $im = imagerotate($im, 270, 0); break;
        case 7: imageflip($im, IMG_FLIP_HORIZONTAL); $im = imagerotate($im, 90, 0); break;
        case 8: $im = imagerotate($im, 90, 0); break;
    }
    $out = tempnam(sys_get_temp_dir(), 'imghost_ori_');
    $ok = imagejpeg($im, $out, 92);
    imagedestroy($im);
    if (!$ok || !is_file($out) || filesize($out) === 0) {
        @unlink($out);
        return null;
    }
    if (!@rename($out, $tmpPath)) {
        @unlink($out);
        return null;
    }
    $swap = in_array($orient, [5, 6, 7, 8], true);
    return ['width' => $swap ? $height : $width, 'height' => $swap ? $width : $height];
}

/**
 * 生成中图：最长边 $maxSide px（默认 1024），等比缩放，不放大。
 * 返回临时文件路径（调用方负责上传后删除）；失败返回 null。
 * 格式与原图最终格式一致（WebP 转换后就是 WebP）。
 */
function img_make_medium($srcPath, $mime, $width, $height, array $config)
{
    if (!extension_loaded('gd')) {
        return null;
    }
    $maxSide = (int)($config['medium_width'] ?? 1024);
    if ($maxSide <= 0) {
        $maxSide = 1024;
    }
    if (max($width, $height) <= $maxSide) {
        return null; // 本来就比中图小，不用再生成
    }
    $scale = $maxSide / max(1, max($width, $height));
    $mw = max(1, (int)round($width * $scale));
    $mh = max(1, (int)round($height * $scale));
    $src = img_load($srcPath, $mime);
    if ($src === false || $src === null) {
        return null;
    }
    $med = imagecreatetruecolor($mw, $mh);
    if (in_array($mime, ['image/png', 'image/webp', 'image/gif'], true)) {
        imagealphablending($med, false);
        imagesavealpha($med, true);
        $transparent = imagecolorallocatealpha($med, 0, 0, 0, 127);
        imagefill($med, 0, 0, $transparent);
    }
    imagecopyresampled($med, $src, 0, 0, 0, 0, $mw, $mh, $width, $height);
    imagedestroy($src);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'][$mime] ?? 'jpg';
    $tmp = tempnam(sys_get_temp_dir(), 'imghost_med_') . '.' . $ext;
    $quality = (int)($config['compress_quality'] ?? 82);
    $ok = img_save($med, $tmp, $mime, $quality);
    imagedestroy($med);
    if (!$ok || !is_file($tmp) || filesize($tmp) === 0) {
        @unlink($tmp);
        return null;
    }
    return ['path' => $tmp, 'ext' => $ext, 'width' => $mw, 'height' => $mh];
}

/**
 * 原图压缩 / 转 WebP：就地改写 $tmpPath。
 * 返回 [ext, mime, width, height]；不需要处理或处理失败时返回 null（调用方保留原值）。
 */
function img_compress_in_place($tmpPath, array $check, array $config)
{
    if (!extension_loaded('gd')) {
        return null;
    }
    $mime = $check['mime'];
    // GIF 不转格式、不重编码（保动画）；WebP 本身已够小
    if ($mime === 'image/gif' || $mime === 'image/webp') {
        return null;
    }
    $convert = !empty($config['convert_webp']) && function_exists('imagewebp');
    $targetMime = $convert ? 'image/webp' : $mime;
    $targetExt = $convert ? 'webp' : $check['ext'];
    $im = img_load($tmpPath, $mime);
    if ($im === false || $im === null) {
        return null;
    }
    // PNG 转 WebP 要保留透明通道；JPG 不需要
    if ($targetMime === 'image/webp') {
        imagepalettetotruecolor($im);
        imagealphablending($im, false);
        imagesavealpha($im, true);
    }
    $out = tempnam(sys_get_temp_dir(), 'imghost_cmp_');
    $quality = (int)($config['compress_quality'] ?? 82);
    $ok = img_save($im, $out, $targetMime, $quality);
    imagedestroy($im);
    if (!$ok || !is_file($out) || filesize($out) === 0) {
        @unlink($out);
        return null;
    }
    // 转完反而更大就不换（小图 PNG 转 WebP 有时更占地方）
    if (filesize($out) >= filesize($tmpPath)) {
        @unlink($out);
        return null;
    }
    if (!@rename($out, $tmpPath)) {
        @unlink($out);
        return null;
    }
    return ['ext' => $targetExt, 'mime' => $targetMime, 'width' => $check['width'], 'height' => $check['height']];
}

/**
 * 生成缩略图：最长边 $maxSide px，等比缩放，不放大。
 * 返回缩略图临时文件路径（调用方负责上传后删除）；失败返回 null。
 * 缩略图格式优先 WebP，否则 JPG。
 */
function img_make_thumb($srcPath, $mime, $width, $height, array $config)
{
    if (!extension_loaded('gd')) {
        return null;
    }
    $maxSide = (int)($config['thumb_width'] ?? 320);
    if ($maxSide <= 0) {
        $maxSide = 320;
    }
    // 小图不放大，直接用原图尺寸做缩略图
    $scale = min(1, $maxSide / max(1, max($width, $height)));
    $tw = max(1, (int)round($width * $scale));
    $th = max(1, (int)round($height * $scale));
    $src = img_load($srcPath, $mime);
    if ($src === false || $src === null) {
        return null;
    }
    $thumb = imagecreatetruecolor($tw, $th);
    // 透明底：PNG / WebP / GIF 缩略图保留透明
    if (in_array($mime, ['image/png', 'image/webp', 'image/gif'], true)) {
        imagealphablending($thumb, false);
        imagesavealpha($thumb, true);
        $transparent = imagecolorallocatealpha($thumb, 0, 0, 0, 127);
        imagefill($thumb, 0, 0, $transparent);
    }
    imagecopyresampled($thumb, $src, 0, 0, 0, 0, $tw, $th, $width, $height);
    imagedestroy($src);
    $thumbMime = function_exists('imagewebp') ? 'image/webp' : 'image/jpeg';
    $thumbExt = $thumbMime === 'image/webp' ? 'webp' : 'jpg';
    $tmp = tempnam(sys_get_temp_dir(), 'imghost_thumb_') . '.' . $thumbExt;
    $quality = (int)($config['thumb_quality'] ?? 80);
    $ok = img_save($thumb, $tmp, $thumbMime, $quality);
    imagedestroy($thumb);
    if (!$ok || !is_file($tmp) || filesize($tmp) === 0) {
        @unlink($tmp);
        return null;
    }
    return ['path' => $tmp, 'ext' => $thumbExt, 'mime' => $thumbMime, 'width' => $tw, 'height' => $th];
}
