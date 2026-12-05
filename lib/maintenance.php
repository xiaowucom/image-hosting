<?php
/**
 * 运维工具 v1.2：健康检查、缩略图补生成、孤儿文件清理、备份/恢复。
 * 只供后台系统页调用，全部要求管理员登录 + CSRF。
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/image.php';

/** 健康检查：返回每项 [名称, 状态 ok/warn/fail, 说明] */
function health_check(array $config)
{
    $items = [];
    $items[] = ['PHP 版本', version_compare(PHP_VERSION, '8.0', '>=') ? 'ok' : 'warn', PHP_VERSION . (version_compare(PHP_VERSION, '8.0', '>=') ? '（符合要求）' : '（建议 8.0+）')];
    $items[] = ['GD 扩展', extension_loaded('gd') ? 'ok' : 'warn', extension_loaded('gd') ? '已开启，支持缩略图与压缩' : '未开启，上传仍可用但无缩略图/压缩'];
    $items[] = ['SQLite 扩展', extension_loaded('pdo_sqlite') ? 'ok' : 'fail', extension_loaded('pdo_sqlite') ? '已开启' : '未开启，图床无法运行'];
    $items[] = ['cURL 扩展', extension_loaded('curl') ? 'ok' : 'warn', extension_loaded('curl') ? '已开启，支持远程拉取与一键更新' : '未开启，远程拉取与一键更新不可用'];
    $items[] = ['Zip 扩展', extension_loaded('zip') ? 'ok' : 'warn', extension_loaded('zip') ? '已开启，支持备份与一键更新' : '未开启，备份与一键更新不可用'];
    $free = disk_free_space(__DIR__ . '/..');
    $total = disk_total_space(__DIR__ . '/..');
    $freeText = $free === false ? '未知' : format_size($free) . ' / ' . format_size($total);
    $items[] = ['磁盘空间', ($free === false || $free > 100 * 1024 * 1024) ? 'ok' : 'warn', '剩余 ' . $freeText];
    $dataDir = __DIR__ . '/../data';
    $uploadsDir = __DIR__ . '/../uploads';
    $items[] = ['data/ 可写', is_writable($dataDir) ? 'ok' : 'fail', is_writable($dataDir) ? '正常' : '不可写，请改权限'];
    $items[] = ['uploads/ 可写', is_writable($uploadsDir) ? 'ok' : 'fail', is_writable($uploadsDir) ? '正常' : '不可写，请改权限'];
    $pdo = db();
    $missing = (int)$pdo->query("SELECT COUNT(*) FROM images WHERE deleted_at = '' AND (thumb_url = '' OR thumb_url IS NULL)")->fetchColumn();
    $items[] = ['缺缩略图', $missing === 0 ? 'ok' : 'warn', $missing === 0 ? '无' : $missing . ' 张老图缺缩略图，可在下方一键补生成'];
    $orphans = count(find_orphan_files($config));
    $items[] = ['孤儿文件', $orphans === 0 ? 'ok' : 'warn', $orphans === 0 ? '无' : $orphans . ' 个文件在磁盘上但数据库里没有记录，可一键清理'];
    $trash = (int)$pdo->query("SELECT COUNT(*) FROM images WHERE deleted_at != ''")->fetchColumn();
    $items[] = ['回收站', 'ok', $trash . ' 张图片在回收站中'];
    $items[] = ['当前版本', 'ok', 'v' . (is_file(__DIR__ . '/../VERSION') ? trim(file_get_contents(__DIR__ . '/../VERSION')) : '?')];
    $items[] = ['存储方式', 'ok', $config['storage'] === 'local' ? '本地存储' : strtoupper($config['storage'])];
    return $items;
}

/** 找出孤儿文件：uploads/ 下存在、但数据库 path/thumb_path 里都没有的文件 */
function find_orphan_files(array $config)
{
    $pdo = db();
    $known = [];
    foreach ($pdo->query("SELECT path, thumb_path FROM images")->fetchAll() as $row) {
        if (!empty($row['path'])) {
            $known[$row['path']] = true;
        }
        if (!empty($row['thumb_path'])) {
            $known[$row['thumb_path']] = true;
        }
    }
    $orphans = [];
    $base = rtrim($config['local_dir'], '/');
    if (!is_dir($base)) {
        return $orphans;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($it as $file) {
        $rel = substr($file->getPathname(), strlen($base) + 1);
        if (basename($rel) === '.htaccess') {
            continue;
        }
        if (!isset($known[$rel])) {
            $orphans[] = $rel;
        }
    }
    return $orphans;
}

/** 一键补生成缺失缩略图：返回 [成功数, 失败数] */
function repair_thumbs(array $config)
{
    $pdo = db();
    $rows = $pdo->query("SELECT * FROM images WHERE deleted_at = '' AND (thumb_url = '' OR thumb_url IS NULL)")->fetchAll();
    $ok = 0;
    $fail = 0;
    $store = storage($config);
    foreach ($rows as $row) {
        try {
            $localPath = $config['local_dir'] . '/' . $row['path'];
            $tmp = null;
            if ($config['storage'] === 'local' && is_file($localPath)) {
                $tmp = $localPath;
            } else {
                // 云存储：先下载到临时文件再生成
                $tmp = tempnam(sys_get_temp_dir(), 'imghost_thumb_');
                $data = @file_get_contents($row['url']);
                if ($data === false) {
                    throw new RuntimeException('下载原图失败');
                }
                file_put_contents($tmp, $data);
            }
            $info = @getimagesize($tmp);
            if ($info === false) {
                throw new RuntimeException('原图损坏');
            }
            $thumb = img_make_thumb($tmp, $row['mime'], (int)$info[0], (int)$info[1], $config);
            if ($thumb === null) {
                throw new RuntimeException('GD 未开启或生成失败');
            }
            $thumbKey = 'thumbs/' . date('Y') . '/' . date('m') . '/' . random_filename($thumb['ext']);
            $thumbUrl = $store->put($thumb['path'], $thumbKey);
            $stmt = $pdo->prepare("UPDATE images SET thumb_path = :tp, thumb_url = :tu WHERE id = :id");
            $stmt->execute([':tp' => $thumbKey, ':tu' => $thumbUrl, ':id' => $row['id']]);
            $ok++;
            if (is_file($thumb['path'])) {
                @unlink($thumb['path']);
            }
            if ($tmp !== $localPath && is_file($tmp)) {
                @unlink($tmp);
            }
        } catch (Throwable $e) {
            $fail++;
        }
    }
    return [$ok, $fail];
}

/** 清理孤儿文件：返回删除个数 */
function clean_orphans(array $config)
{
    $orphans = find_orphan_files($config);
    $base = rtrim($config['local_dir'], '/');
    $n = 0;
    foreach ($orphans as $rel) {
        $path = $base . '/' . $rel;
        if (strpos(realpath($path) ?: $path, realpath($base)) === 0 && is_file($path)) {
            @unlink($path);
            $n++;
        }
    }
    return $n;
}

/** 打包备份：数据库 + uploads/ + 设置，返回 zip 路径 */
function make_backup($root)
{
    $dir = $root . '/data/backups';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $file = $dir . '/backup-' . date('Ymd-His') . '.zip';
    $zip = new ZipArchive();
    if ($zip->open($file, ZipArchive::CREATE) !== true) {
        throw new RuntimeException('无法创建备份文件');
    }
    $zip->addFile($root . '/data/images.db', 'images.db');
    if (is_file($root . '/data/settings.json')) {
        $zip->addFile($root . '/data/settings.json', 'settings.json');
    }
    $uploads = $root . '/uploads';
    if (is_dir($uploads)) {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($uploads, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($it as $item) {
            if (basename($item->getPathname()) === '.htaccess') {
                continue;
            }
            $rel = substr($item->getPathname(), strlen($root) + 1);
            $zip->addFile($item->getPathname(), $rel);
        }
    }
    $zip->close();
    return $file;
}
