<?php
/**
 * SQLite 数据库：文件数据库，无需 MySQL。
 * 数据库文件在 data/images.db，首次访问时自动建表。
 */

require_once __DIR__ . '/helpers.php';

function db()
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    $dir = __DIR__ . '/../data';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $file = $dir . '/images.db';
    $pdo = new PDO('sqlite:' . $file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    // 建表（不存在时）
    $pdo->exec("CREATE TABLE IF NOT EXISTS images (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        filename TEXT NOT NULL,
        original_name TEXT NOT NULL DEFAULT '',
        size INTEGER NOT NULL DEFAULT 0,
        mime TEXT NOT NULL DEFAULT '',
        width INTEGER NOT NULL DEFAULT 0,
        height INTEGER NOT NULL DEFAULT 0,
        path TEXT NOT NULL,
        url TEXT NOT NULL,
        ip_hash TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL
    )");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_images_created ON images(created_at DESC)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_images_name ON images(original_name)");
    // v1.1 迁移：老库加缩略图字段（不存在才加，已有数据不受影响）
    // v1.2 迁移：views（浏览量）、hash（文件去重）、deleted_at（回收站，''=正常）
    $cols = $pdo->query("PRAGMA table_info(images)")->fetchAll(PDO::FETCH_COLUMN, 1);
    $add = [
        'thumb_path' => "ALTER TABLE images ADD COLUMN thumb_path TEXT NOT NULL DEFAULT ''",
        'thumb_url' => "ALTER TABLE images ADD COLUMN thumb_url TEXT NOT NULL DEFAULT ''",
        'views' => "ALTER TABLE images ADD COLUMN views INTEGER NOT NULL DEFAULT 0",
        'hash' => "ALTER TABLE images ADD COLUMN hash TEXT NOT NULL DEFAULT ''",
        'deleted_at' => "ALTER TABLE images ADD COLUMN deleted_at TEXT NOT NULL DEFAULT ''",
    ];
    foreach ($add as $col => $sql) {
        if (!in_array($col, $cols, true)) {
            $pdo->exec($sql);
        }
    }
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_images_deleted ON images(deleted_at)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_images_hash ON images(hash)");
    // v1.3 迁移：相册分组（albums 表 + images.album_id，0=未分组）、图片备注 note
    $pdo->exec("CREATE TABLE IF NOT EXISTS albums (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        created_at TEXT NOT NULL
    )");
    $add13 = [
        'album_id' => "ALTER TABLE images ADD COLUMN album_id INTEGER NOT NULL DEFAULT 0",
        'note' => "ALTER TABLE images ADD COLUMN note TEXT NOT NULL DEFAULT ''",
        'pending' => "ALTER TABLE images ADD COLUMN pending INTEGER NOT NULL DEFAULT 0",
        'medium_path' => "ALTER TABLE images ADD COLUMN medium_path TEXT NOT NULL DEFAULT ''",
        'medium_url' => "ALTER TABLE images ADD COLUMN medium_url TEXT NOT NULL DEFAULT ''",
    ];
    foreach ($add13 as $col => $sql) {
        if (!in_array($col, $cols, true)) {
            $pdo->exec($sql);
        }
    }
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_images_album ON images(album_id)");
    // v1.3 后台操作记录表
    $pdo->exec("CREATE TABLE IF NOT EXISTS op_log (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        action TEXT NOT NULL,
        detail TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL
    )");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_op_log_created ON op_log(created_at DESC)");
    return $pdo;
}

/** 正常图片（不在回收站、已通过审核）的 WHERE 片段 */
function db_visible_where()
{
    return "deleted_at = '' AND pending = 0";
}

/** 后台统计：总数、总占用、今日上传、近 7 天、回收站数、总浏览量、近 7 天每天上传数 */
function db_stats()
{
    $pdo = db();
    $vis = db_visible_where();
    $total = (int)$pdo->query("SELECT COUNT(*) FROM images WHERE $vis")->fetchColumn();
    $size = (int)$pdo->query("SELECT COALESCE(SUM(size), 0) FROM images WHERE $vis")->fetchColumn();
    $trash = (int)$pdo->query("SELECT COUNT(*) FROM images WHERE deleted_at != ''")->fetchColumn();
    $views = (int)$pdo->query("SELECT COALESCE(SUM(views), 0) FROM images WHERE $vis")->fetchColumn();
    // 注意：created_at 是 PHP 的 date() 生成的，用 PHP 的日期算今日/近 7 天，
    // 不能用 SQLite 的 localtime——两边时区不一致时今日统计会是 0
    $todayStart = date('Y-m-d 00:00:00');
    $weekStart = date('Y-m-d 00:00:00', strtotime('-6 days'));
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM images WHERE $vis AND created_at >= :t");
    $stmt->execute([':t' => $todayStart]);
    $today = (int)$stmt->fetchColumn();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM images WHERE $vis AND created_at >= :t");
    $stmt->execute([':t' => $weekStart]);
    $week = (int)$stmt->fetchColumn();
    // 近 7 天每天上传数（画趋势图用）
    $daily = [];
    for ($i = 6; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-$i days"));
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM images WHERE $vis AND created_at >= :s AND created_at < :e");
        $stmt->execute([':s' => $d . ' 00:00:00', ':e' => date('Y-m-d 00:00:00', strtotime($d . ' +1 day'))]);
        $daily[] = ['date' => substr($d, 5), 'count' => (int)$stmt->fetchColumn()];
    }
    return ['total' => $total, 'total_size' => $size, 'today' => $today, 'week' => $week, 'trash' => $trash, 'views' => $views, 'daily' => $daily];
}

/** 写入一条图片记录，返回自增 id */
function db_insert_image(array $row)
{
    $pdo = db();
    $stmt = $pdo->prepare("INSERT INTO images
        (filename, original_name, size, mime, width, height, path, url, thumb_path, thumb_url, medium_path, medium_url, hash, ip_hash, pending, created_at)
        VALUES (:filename, :original_name, :size, :mime, :width, :height, :path, :url, :thumb_path, :thumb_url, :medium_path, :medium_url, :hash, :ip_hash, :pending, :created_at)");
    $stmt->execute([
        ':filename'      => $row['filename'],
        ':original_name' => $row['original_name'],
        ':size'          => $row['size'],
        ':mime'          => $row['mime'],
        ':width'         => $row['width'],
        ':height'        => $row['height'],
        ':path'          => $row['path'],
        ':url'           => $row['url'],
        ':thumb_path'    => $row['thumb_path'] ?? '',
        ':thumb_url'     => $row['thumb_url'] ?? '',
        ':medium_path'   => $row['medium_path'] ?? '',
        ':medium_url'    => $row['medium_url'] ?? '',
        ':hash'          => $row['hash'] ?? '',
        ':ip_hash'       => client_ip_hash(),
        ':pending'       => !empty($row['pending']) ? 1 : 0,
        ':created_at'    => date('Y-m-d H:i:s'),
    ]);
    return (int)$pdo->lastInsertId();
}

/** 按文件哈希找已存在的正常图片（去重用），返回记录或 null */
function db_find_by_hash($hash)
{
    if ($hash === '') {
        return null;
    }
    $stmt = db()->prepare("SELECT * FROM images WHERE hash = :h AND deleted_at = '' LIMIT 1");
    $stmt->execute([':h' => $hash]);
    return $stmt->fetch() ?: null;
}

/** 浏览量 +1（仅站内计数：画廊、灯箱、后台预览调用） */
function db_hit_view($id)
{
    $stmt = db()->prepare("UPDATE images SET views = views + 1 WHERE id = :id AND deleted_at = '' AND pending = 0");
    $stmt->execute([':id' => (int)$id]);
}

/** 待审核图片数（后台角标用） */
function db_pending_count()
{
    return (int)db()->query("SELECT COUNT(*) FROM images WHERE pending = 1 AND deleted_at = ''")->fetchColumn();
}

/** 移入回收站（软删除） */
function db_trash_image($id)
{
    $stmt = db()->prepare("UPDATE images SET deleted_at = :t WHERE id = :id AND deleted_at = ''");
    return $stmt->execute([':t' => date('Y-m-d H:i:s'), ':id' => (int)$id]);
}

/** 从回收站恢复 */
function db_restore_image($id)
{
    $stmt = db()->prepare("UPDATE images SET deleted_at = '' WHERE id = :id");
    return $stmt->execute([':id' => (int)$id]);
}

/** 清理过期回收站：超过 $days 天的彻底删除记录（文件由调用方另行删除），返回删除的记录 */
function db_purge_trash($days)
{
    $cutoff = date('Y-m-d H:i:s', strtotime("-$days days"));
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM images WHERE deleted_at != '' AND deleted_at < :c");
    $stmt->execute([':c' => $cutoff]);
    $rows = $stmt->fetchAll();
    if ($rows) {
        $ids = array_column($rows, 'id');
        $pdo->exec("DELETE FROM images WHERE id IN (" . implode(',', array_map('intval', $ids)) . ")");
    }
    return $rows;
}

/** 按 id 查一条记录 */
function db_get_image($id)
{
    $stmt = db()->prepare("SELECT * FROM images WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => (int)$id]);
    return $stmt->fetch() ?: null;
}

/** 分页 + 关键词搜索查图片列表，$sort：date_desc（默认）/ date_asc / size_desc / size_asc / views_desc
 *  $trashed：false=正常图片，true=只看回收站 */
function db_list_images($page = 1, $per = 20, $keyword = '', $sort = 'date_desc', $trashed = false, $albumId = -1, $pendingOnly = false, $dateRange = '', $sizeRange = '')
{
    $page = max(1, (int)$page);
    $per  = min(100, max(1, (int)$per));
    $offset = ($page - 1) * $per;
    $orders = [
        'date_desc' => 'images.id DESC',
        'date_asc'  => 'images.id ASC',
        'size_desc' => 'images.size DESC, images.id DESC',
        'size_asc'  => 'images.size ASC, images.id DESC',
        'views_desc' => 'images.views DESC, images.id DESC',
    ];
    $order = $orders[$sort] ?? $orders['date_desc'];
    $pdo = db();
    $conds = [$trashed ? "images.deleted_at != ''" : "images.deleted_at = ''"];
    $params = [];
    if (!$trashed) {
        // 回收站里不过滤审核状态（被拒进回收站的待审核图也要能看到）
        if ($pendingOnly) {
            $conds[] = "images.pending = 1";
        } else {
            $conds[] = "images.pending = 0";
        }
    }
    if ($keyword !== '') {
        $conds[] = "(images.original_name LIKE :kw OR images.filename LIKE :kw OR images.note LIKE :kw)";
        $params[':kw'] = '%' . $keyword . '%';
    }
    if ($albumId >= 0) {
        $conds[] = "images.album_id = :album";
        $params[':album'] = (int)$albumId;
    }
    // v1.3 后台按日期 / 大小筛选
    if ($dateRange === 'today') {
        $conds[] = "images.created_at >= :ds";
        $params[':ds'] = date('Y-m-d 00:00:00');
    } elseif ($dateRange === 'week') {
        $conds[] = "images.created_at >= :ds";
        $params[':ds'] = date('Y-m-d 00:00:00', strtotime('-6 days'));
    } elseif ($dateRange === 'month') {
        $conds[] = "images.created_at >= :ds";
        $params[':ds'] = date('Y-m-d 00:00:00', strtotime('-29 days'));
    }
    if ($sizeRange === 'small') {
        $conds[] = "images.size < 102400";
    } elseif ($sizeRange === 'medium') {
        $conds[] = "images.size >= 102400 AND images.size < 1048576";
    } elseif ($sizeRange === 'large') {
        $conds[] = "images.size >= 1048576 AND images.size < 5242880";
    } elseif ($sizeRange === 'huge') {
        $conds[] = "images.size >= 5242880";
    }
    $where = 'WHERE ' . implode(' AND ', $conds);
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM images $where");
    $stmt->execute($params);
    $total = (int)$stmt->fetchColumn();
    $stmt = $pdo->prepare("SELECT images.*, albums.name AS album_name FROM images LEFT JOIN albums ON albums.id = images.album_id $where ORDER BY $order LIMIT :limit OFFSET :offset");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $per, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    return ['total' => $total, 'page' => $page, 'per' => $per, 'items' => $stmt->fetchAll()];
}

/** 前台画廊：最新 N 张正常图片（可按分组筛，albumId=-1 为全部） */
function db_latest_images($limit = 24, $albumId = -1)
{
    if ($albumId >= 0) {
        $stmt = db()->prepare("SELECT * FROM images WHERE deleted_at = '' AND pending = 0 AND album_id = :a ORDER BY id DESC LIMIT :l");
        $stmt->bindValue(':a', (int)$albumId, PDO::PARAM_INT);
    } else {
        $stmt = db()->prepare("SELECT * FROM images WHERE deleted_at = '' AND pending = 0 ORDER BY id DESC LIMIT :l");
    }
    $stmt->bindValue(':l', max(1, (int)$limit), PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/** 按 id 删除一条记录 */
function db_delete_image($id)
{
    $stmt = db()->prepare("DELETE FROM images WHERE id = :id");
    return $stmt->execute([':id' => (int)$id]);
}
