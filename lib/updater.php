<?php
/**
 * 一键更新 v1.2：对接 GitHub 仓库 xiaowucom/image-hosting。
 * 流程：查 GitHub Releases 最新版 → 比本地 VERSION → 下载 zip →
 * 更新前备份整站 → 只替换程序文件（永不碰 config.php / data/ / uploads/）
 * → 跑一次数据库迁移（打开首页/后台即触发）→ 成功显示新版本，失败自动回滚。
 * 公开仓库，无需 Token；GitHub API 未登录限流 60 次/小时，失败时自动改用 main 分支 zip 比对。
 */

define('IMG_UPDATE_REPO', 'xiaowucom/image-hosting');
define('IMG_UPDATE_API', 'https://api.github.com/repos/' . IMG_UPDATE_REPO . '/releases/latest');
define('IMG_UPDATE_ZIP', 'https://codeload.github.com/' . IMG_UPDATE_REPO . '/zip/refs/heads/main');

function app_version()
{
    $f = __DIR__ . '/../VERSION';
    return is_file($f) ? trim(file_get_contents($f)) : '1.0.0';
}

function update_http_get($url, $timeout = 8)
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_USERAGENT => 'ImageHost-Updater/1.0',
        CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json'],
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($body === false || $code >= 400) ? null : $body;
}

/** 查最新版：返回 ['version'=>..., 'tag'=>..., 'notes'=>..., 'zip_url'=>..., 'has_update'=>bool]
 *  v1.3：国内服务器访问 GitHub 时好时坏，之前每次点检查都现查两次 GitHub、
 *  超时又长（15 秒×2），页面看起来像卡死。现在结果缓存 1 小时，超时改成 8 秒，
 *  查版顺序：Release API → Contents API → jsDelivr → 放弃比对。
 *  v1.3.3：jsDelivr 挪到最后——它的 @main 有缓存，实测返回旧版本号（main 已是 1.3.2，它还给 1.2.0）。 */
function update_check($force = false)
{
    $local = app_version();
    $cacheFile = __DIR__ . '/../data/update_check_cache.json';
    if (!$force && is_file($cacheFile)) {
        $cached = json_decode(file_get_contents($cacheFile), true);
        if (is_array($cached) && isset($cached['time']) && time() - $cached['time'] < 3600 && isset($cached['result'])) {
            $cached['result']['cached'] = true;
            $cached['result']['has_update'] = version_compare($cached['result']['version'], $local, '>');
            return $cached['result'];
        }
    }
    $result = update_check_live($local);
    @file_put_contents($cacheFile, json_encode(['time' => time(), 'result' => $result], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    @chmod($cacheFile, 0600);
    $result['cached'] = false;
    return $result;
}

function update_check_live($local)
{
    $body = update_http_get(IMG_UPDATE_API);
    if ($body !== null) {
        $rel = json_decode($body, true);
        if (!empty($rel['tag_name'])) {
            $tag = ltrim($rel['tag_name'], 'vV');
            return [
                'version' => $tag,
                'tag' => $rel['tag_name'],
                'notes' => $rel['body'] ?? '',
                'zip_url' => $rel['zipball_url'] ?? IMG_UPDATE_ZIP,
                'has_update' => version_compare($tag, $local, '>'),
                'source' => 'release',
            ];
        }
    }
    // v1.3.3：查版顺序调整——Contents API 放前面，jsDelivr 放后面。
    // 原因：jsDelivr 的 @main 有缓存，实测会返回旧版本号（仓库 main 已是 1.3.2，它还返回 1.2.0），
    // 先信它会把“有新版”误判成“已是最新”。Contents API 直接读 main 分支的 VERSION 文件，最准。
    // 注意：不用 raw.githubusercontent.com——部分服务器连不上它，Contents API 走 api.github.com 更稳
    $body = update_http_get('https://api.github.com/repos/' . IMG_UPDATE_REPO . '/contents/VERSION?ref=main');
    if ($body !== null) {
        $data = json_decode($body, true);
        if (!empty($data['content'])) {
            $remote = trim(base64_decode(str_replace("\n", '', $data['content'])));
            if (preg_match('/^\d+\.\d+\.\d+$/', $remote)) {
                return [
                    'version' => $remote,
                    'tag' => 'v' . $remote,
                    'notes' => '仓库暂无 Release，按 main 分支版本号比对。',
                    'zip_url' => IMG_UPDATE_ZIP,
                    'has_update' => version_compare($remote, $local, '>'),
                    'source' => 'contents-api',
                ];
            }
        }
    }
    // Contents API 查不到（限流/网络问题）时，再试 jsDelivr 读 main 分支的 VERSION（国内访问快，但可能返回旧缓存版本）
    $jsd = update_http_get('https://cdn.jsdelivr.net/gh/' . IMG_UPDATE_REPO . '@main/VERSION');
    if ($jsd !== null) {
        $remote = trim($jsd);
        if (preg_match('/^\d+\.\d+\.\d+$/', $remote)) {
            return [
                'version' => $remote,
                'tag' => 'v' . $remote,
                'notes' => '仓库暂无 Release，按 main 分支版本号比对（jsDelivr，可能有缓存延迟）。',
                'zip_url' => IMG_UPDATE_ZIP,
                'has_update' => version_compare($remote, $local, '>'),
                'source' => 'jsdelivr',
            ];
        }
    }
    // 都查不到时回退：不强制比版本，可直接用 main 分支更新
    return [
        'version' => $local,
        'tag' => '',
        'notes' => '无法从 GitHub 查到最新版本（可能网络不通或 API 限流），可直接用 main 分支更新。',
        'zip_url' => IMG_UPDATE_ZIP,
        'has_update' => false,
        'source' => 'fallback',
    ];
}

/** 备份整站到 data/backups/，返回备份文件路径 */
function update_backup($root)
{
    $dir = $root . '/data/backups';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $file = $dir . '/backup-' . date('Ymd-His') . '-' . app_version() . '.zip';
    $zip = new ZipArchive();
    if ($zip->open($file, ZipArchive::CREATE) !== true) {
        throw new RuntimeException('无法创建备份文件');
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($it as $item) {
        $rel = substr($item->getPathname(), strlen($root) + 1);
        if (strpos($rel, 'data/backups/') === 0) {
            continue; // 备份不含旧备份
        }
        if ($item->isDir()) {
            $zip->addEmptyDir($rel);
        } else {
            $zip->addFile($item->getPathname(), $rel);
        }
    }
    $zip->close();
    // 只保留最近 5 个备份
    $backs = glob($dir . '/backup-*.zip');
    rsort($backs);
    foreach (array_slice($backs, 5) as $old) {
        @unlink($old);
    }
    return $file;
}

/** 校验更新包：拒绝目录穿越条目，解压后确认是图床程序包。返回 ['tmpDir'=>..., 'src'=>..., 'version'=>...] */
function update_validate_zip($tmpZip)
{
    $zip = new ZipArchive();
    if ($zip->open($tmpZip) !== true) {
        throw new RuntimeException('更新包损坏，无法解压');
    }
    // 防 zip-slip：拒绝含 .. 或绝对路径的条目
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        if ($name === false || strpos($name, '..') !== false || $name[0] === '/' || $name[0] === '\\') {
            $zip->close();
            throw new RuntimeException('更新包包含非法路径，已拒绝');
        }
    }
    $tmpDir = sys_get_temp_dir() . '/imghost_update_' . uniqid();
    mkdir($tmpDir, 0755, true);
    $zip->extractTo($tmpDir);
    $zip->close();
    // 顶层可能直接是程序文件，也可能是 GitHub zip 的 image-hosting-main/ 子目录
    $src = $tmpDir;
    if (!is_file($src . '/index.php') || !is_file($src . '/VERSION')) {
        $subdirs = array_filter(glob($tmpDir . '/*'), 'is_dir');
        if (!$subdirs) {
            throw new RuntimeException('更新包结构异常');
        }
        $src = reset($subdirs);
    }
    if (!is_file($src . '/index.php') || !is_file($src . '/VERSION')) {
        throw new RuntimeException('更新包里没有图床程序文件，更新已中止（已备份，未改动）');
    }
    $ver = trim(file_get_contents($src . '/VERSION'));
    if (!preg_match('/^\d+\.\d+\.\d+$/', $ver)) {
        throw new RuntimeException('更新包 VERSION 格式不对');
    }
    return ['tmpDir' => $tmpDir, 'src' => $src, 'version' => $ver];
}

function update_rmdir_recursive($dir)
{
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($dir);
}

/** 用本地 zip 包执行更新：备份 → 校验 → 替换（跳过 config.php / data/ / uploads/）→ 返回新版本。
 *  在线更新（update_run）和手动上传（api/upload_update.php）共用这一路。 */
function update_apply_zip($tmpZip)
{
    $root = realpath(__DIR__ . '/..');
    $backupFile = null;
    $validated = null;
    try {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('服务器未安装 Zip 扩展，无法解压更新包');
        }
        if (!is_file($tmpZip) || filesize($tmpZip) < 1000) {
            throw new RuntimeException('更新包无效或太小');
        }
        // 先备份，失败则直接停，不动任何文件
        $backupFile = update_backup($root);
        $validated = update_validate_zip($tmpZip);
        $src = $validated['src'];
        // 替换文件：只跳过 config/config.php（用户配置）、data/、uploads/、screenshots/
        // 注意：config/ 下的其他文件（storage_oss.php 等）要正常更新
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $item) {
            $rel = substr($item->getPathname(), strlen($src) + 1);
            $top = explode('/', $rel)[0];
            if ($rel === 'config/config.php' || $top === 'data' || $top === 'uploads' || $top === 'screenshots') {
                continue;
            }
            $dest = $root . '/' . $rel;
            if ($item->isDir()) {
                if (!is_dir($dest)) {
                    mkdir($dest, 0755, true);
                }
            } else {
                $destDir = dirname($dest);
                if (!is_dir($destDir)) {
                    mkdir($destDir, 0755, true);
                }
                copy($item->getPathname(), $dest);
            }
        }
        // 数据库迁移：打开 db() 即自动执行
        require_once __DIR__ . '/db.php';
        db();
        // 更新后检查缓存失效，下次检查重新查 GitHub
        @unlink(__DIR__ . '/../data/update_check_cache.json');
        return ['version' => $validated['version'], 'backup' => basename($backupFile)];
    } catch (Throwable $e) {
        // 失败回滚：用备份恢复
        if ($backupFile && is_file($backupFile)) {
            try {
                update_rollback($root, $backupFile);
            } catch (Throwable $ignored) {
            }
        }
        throw $e;
    } finally {
        if ($validated && isset($validated['tmpDir'])) {
            update_rmdir_recursive($validated['tmpDir']);
        }
    }
}

/** 在线更新：下载 GitHub zip → update_apply_zip */
function update_run()
{
    $tmpZip = tempnam(sys_get_temp_dir(), 'imghost_update_') . '.zip';
    try {
        $info = update_check();
        $zipUrl = $info['zip_url'];
        $fp = fopen($tmpZip, 'w');
        $ch = curl_init($zipUrl);
        curl_setopt_array($ch, [
            CURLOPT_FILE => $fp,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_USERAGENT => 'ImageHost-Updater/1.0',
        ]);
        $ok = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        fclose($fp);
        if (!$ok || $code >= 400 || filesize($tmpZip) < 1000) {
            throw new RuntimeException('更新包下载失败（HTTP ' . $code . '），请检查服务器能否访问 GitHub，或改用手动上传 zip 更新');
        }
        return update_apply_zip($tmpZip);
    } finally {
        @unlink($tmpZip);
    }
}

/** 用备份 zip 恢复整站（回滚用） */
function update_rollback($root, $backupFile)
{
    $zip = new ZipArchive();
    if ($zip->open($backupFile) !== true) {
        throw new RuntimeException('备份文件无法打开，无法回滚');
    }
    $zip->extractTo($root);
    $zip->close();
}
