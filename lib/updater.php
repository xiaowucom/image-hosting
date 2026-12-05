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

function update_http_get($url, $timeout = 15)
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_USERAGENT => 'ImageHost-Updater/1.0',
        CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json'],
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($body === false || $code >= 400) ? null : $body;
}

/** 查最新版：返回 ['version'=>..., 'tag'=>..., 'notes'=>..., 'zip_url'=>..., 'has_update'=>bool] */
function update_check()
{
    $local = app_version();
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
    // 没发过 Release（API 返回 404）或限流时，再试 Contents API 读 main 分支的 VERSION 文件直接比版本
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

/** 执行更新：下载 → 备份 → 替换（跳过 config.php / data/ / uploads/）→ 返回新版本 */
function update_run()
{
    $root = realpath(__DIR__ . '/..');
    $tmpZip = tempnam(sys_get_temp_dir(), 'imghost_update_') . '.zip';
    $tmpDir = sys_get_temp_dir() . '/imghost_update_' . uniqid();
    $backupFile = null;
    try {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('服务器未安装 Zip 扩展，无法解压更新包');
        }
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
            throw new RuntimeException('更新包下载失败（HTTP ' . $code . '），请检查服务器能否访问 GitHub');
        }
        // 先备份，失败则直接停，不动任何文件
        $backupFile = update_backup($root);
        // 解压到临时目录
        mkdir($tmpDir, 0755, true);
        $zip = new ZipArchive();
        if ($zip->open($tmpZip) !== true) {
            throw new RuntimeException('更新包损坏，无法解压');
        }
        $zip->extractTo($tmpDir);
        $zip->close();
        // GitHub zip 顶层是 image-hosting-main/ 或 xiaowucom-image-hosting-xxx/
        $subdirs = array_filter(glob($tmpDir . '/*'), 'is_dir');
        if (!$subdirs) {
            throw new RuntimeException('更新包结构异常');
        }
        $src = reset($subdirs);
        if (!is_file($src . '/index.php') || !is_file($src . '/VERSION')) {
            throw new RuntimeException('更新包里没有图床程序文件，更新已中止（已备份，未改动）');
        }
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
        // 新 VERSION
        $newVersion = trim(file_get_contents($src . '/VERSION'));
        // 数据库迁移：打开 db() 即自动执行
        require_once __DIR__ . '/db.php';
        db();
        return ['version' => $newVersion, 'backup' => basename($backupFile)];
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
        @unlink($tmpZip);
        if (is_dir($tmpDir)) {
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($tmpDir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $item) {
                $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            }
            @rmdir($tmpDir);
        }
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
