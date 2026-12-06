<?php
/**
 * 存储迁移 v1.3：把已有的图片（含缩略图、回收站里的）在本地 / OSS / COS 之间搬家。
 *
 * 做法：按 id 顺序分批搬（每批 5 张），每张：从源存储下载 → 上传到目标存储（同一个 key，
 * 所以文件名不变）→ 更新数据库里的 url / thumb_url → 成功后按选项删源文件。
 * 失败的单张记下来继续搬下一张，不会整批卡死；搬完后可自动把存储方式切换到目标。
 * 状态存在 data/migration_state.json，前端轮询 step 直到 done。
 * 注意：从 OSS / COS 往外搬需要源 Bucket 开启公开读（私有桶下载会失败并记为失败项）。
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/ops.php';

function migrate_state_file()
{
    return __DIR__ . '/../data/migration_state.json';
}

function migrate_load_state()
{
    $f = migrate_state_file();
    if (!is_file($f)) {
        return null;
    }
    $s = json_decode(file_get_contents($f), true);
    return is_array($s) ? $s : null;
}

function migrate_save_state(array $state)
{
    file_put_contents(migrate_state_file(), json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    @chmod(migrate_state_file(), 0600);
}

function migrate_storage_name($type)
{
    return ['local' => '本地存储', 'oss' => '阿里云 OSS', 'cos' => '腾讯云 COS'][$type] ?? $type;
}

/** 开始一次迁移：校验目标存储可用（先写一个探测小文件再删掉），建状态 */
function migrate_start($from, $to, $deleteSource, $autoSwitch, array $config)
{
    $from = in_array($from, ['local', 'oss', 'cos'], true) ? $from : 'local';
    $to = in_array($to, ['local', 'oss', 'cos'], true) ? $to : 'local';
    if ($from === $to) {
        throw new RuntimeException('源存储和目标存储一样，不用迁移');
    }
    $cur = migrate_load_state();
    if ($cur && ($cur['status'] ?? '') === 'running') {
        throw new RuntimeException('已有迁移正在进行，先等它跑完或取消');
    }
    // 目标存储必须能实例化（缺配置会在这里报错），再写探测文件验证读写
    $target = storage_named($to, $config);
    $probeKey = 'migrate-probe-' . uniqid() . '.txt';
    $probeTmp = tempnam(sys_get_temp_dir(), 'imghost_probe_');
    file_put_contents($probeTmp, 'probe');
    try {
        $target->put($probeTmp, $probeKey);
        $target->delete($probeKey);
    } catch (Throwable $e) {
        @unlink($probeTmp);
        throw new RuntimeException('目标存储不可用：' . $e->getMessage());
    }
    @unlink($probeTmp);
    $pdo = db();
    $total = (int)$pdo->query('SELECT COUNT(*) FROM images')->fetchColumn();
    $state = [
        'status' => 'running',
        'from' => $from, 'to' => $to,
        'delete_source' => (bool)$deleteSource,
        'auto_switch' => (bool)$autoSwitch,
        'total' => $total, 'done' => 0, 'ok' => 0, 'fail' => 0,
        'last_id' => 0, 'failures' => [],
        'started_at' => date('Y-m-d H:i:s'), 'finished_at' => '',
    ];
    migrate_save_state($state);
    return $state;
}

/** 搬一批（默认 5 张），返回最新状态 */
function migrate_step($batch = 5, array $config = null)
{
    $state = migrate_load_state();
    if (!$state || ($state['status'] ?? '') !== 'running') {
        return $state;
    }
    if ($config === null) {
        $config = require __DIR__ . '/../config/config.php';
    }
    $from = storage_named($state['from'], $config);
    $to = storage_named($state['to'], $config);
    $pdo = db();
    $stmt = $pdo->prepare('SELECT * FROM images WHERE id > :last ORDER BY id ASC LIMIT :n');
    $stmt->bindValue(':last', (int)$state['last_id'], PDO::PARAM_INT);
    $stmt->bindValue(':n', (int)$batch, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();
    if (!$rows) {
        return migrate_finish($state, $config);
    }
    foreach ($rows as $row) {
        $state['last_id'] = (int)$row['id'];
        $state['done']++;
        try {
            migrate_one($row, $from, $to, $state, $pdo);
            $state['ok']++;
        } catch (Throwable $e) {
            $state['fail']++;
            $state['failures'][] = ['id' => (int)$row['id'], 'name' => $row['original_name'] ?: $row['filename'], 'error' => $e->getMessage()];
            if (count($state['failures']) > 50) {
                array_shift($state['failures']);
            }
        }
        migrate_save_state($state);
    }
    if ($state['done'] >= $state['total']) {
        return migrate_finish($state, $config);
    }
    return $state;
}

/** 搬一张：原图 + 缩略图，成功后更新数据库，失败抛错（调用方记失败） */
function migrate_one(array $row, $from, $to, array $state, PDO $pdo)
{
    $tmp = tempnam(sys_get_temp_dir(), 'imghost_mig_');
    $tmpThumb = tempnam(sys_get_temp_dir(), 'imghost_mig_t_');
    try {
        $from->download($row['path'], $tmp);
        $newUrl = $to->put($tmp, $row['path']);
        $newThumbUrl = $row['thumb_url'];
        $thumbOk = false;
        if (!empty($row['thumb_path'])) {
            try {
                $from->download($row['thumb_path'], $tmpThumb);
                $newThumbUrl = $to->put($tmpThumb, $row['thumb_path']);
                $thumbOk = true;
            } catch (Throwable $e) {
                // 缩略图搬不动不阻塞，原图已搬完，缩略图 URL 保持原样
                $thumbOk = false;
            }
        }
        $stmt = $pdo->prepare('UPDATE images SET url = :u, thumb_url = :t WHERE id = :id');
        $stmt->execute([':u' => $newUrl, ':t' => $newThumbUrl, ':id' => (int)$row['id']]);
        if (!empty($state['delete_source'])) {
            try {
                $from->delete($row['path']);
            } catch (Throwable $ignored) {
            }
            if ($thumbOk && !empty($row['thumb_path'])) {
                try {
                    $from->delete($row['thumb_path']);
                } catch (Throwable $ignored) {
                }
            }
        }
    } finally {
        @unlink($tmp);
        @unlink($tmpThumb);
    }
}

function migrate_finish(array $state, array $config)
{
    $state['status'] = 'done';
    $state['finished_at'] = date('Y-m-d H:i:s');
    if (!empty($state['auto_switch']) && $state['fail'] === 0) {
        settings_save(['storage' => $state['to']]);
    }
    migrate_save_state($state);
    if (function_exists('op_log')) {
        op_log('存储迁移完成', $state['from'] . ' → ' . $state['to'] . '，成功 ' . $state['ok'] . ' 张，失败 ' . $state['fail'] . ' 张');
    }
    return $state;
}

function migrate_cancel()
{
    $state = migrate_load_state();
    if (!$state) {
        return null;
    }
    $state['status'] = 'cancelled';
    $state['finished_at'] = date('Y-m-d H:i:s');
    migrate_save_state($state);
    return $state;
}
