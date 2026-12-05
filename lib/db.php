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
    $cols = $pdo->query("PRAGMA table_info(images)")->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('thumb_path', $cols, true)) {
        $pdo->exec("ALTER TABLE images ADD COLUMN thumb_path TEXT NOT NULL DEFAULT ''");
    }
    if (!in_array('thumb_url', $cols, true)) {
        $pdo->exec("ALTER TABLE images ADD COLUMN thumb_url TEXT NOT NULL DEFAULT ''");
    }
    return $pdo;
}

/** 后台统计：总数、总占用、今日上传、最大单图 */
function db_stats()
{
    $pdo = db();
    $total = (int)$pdo->query("SELECT COUNT(*) FROM images")->fetchColumn();
    $size = (int)$pdo->query("SELECT COALESCE(SUM(size), 0) FROM images")->fetchColumn();
    // 注意：created_at 是 PHP 的 date() 生成的，用 PHP 的日期算今日/近 7 天，
    // 不能用 SQLite 的 localtime——两边时区不一致时今日统计会是 0
    $todayStart = date('Y-m-d 00:00:00');
    $weekStart = date('Y-m-d 00:00:00', strtotime('-6 days'));
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM images WHERE created_at >= :t");
    $stmt->execute([':t' => $todayStart]);
    $today = (int)$stmt->fetchColumn();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM images WHERE created_at >= :t");
    $stmt->execute([':t' => $weekStart]);
    $week = (int)$stmt->fetchColumn();
    return ['total' => $total, 'total_size' => $size, 'today' => $today, 'week' => $week];
}

/** 写入一条图片记录，返回自增 id */
function db_insert_image(array $row)
{
    $pdo = db();
    $stmt = $pdo->prepare("INSERT INTO images
        (filename, original_name, size, mime, width, height, path, url, thumb_path, thumb_url, ip_hash, created_at)
        VALUES (:filename, :original_name, :size, :mime, :width, :height, :path, :url, :thumb_path, :thumb_url, :ip_hash, :created_at)");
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
        ':ip_hash'       => client_ip_hash(),
        ':created_at'    => date('Y-m-d H:i:s'),
    ]);
    return (int)$pdo->lastInsertId();
}

/** 按 id 查一条记录 */
function db_get_image($id)
{
    $stmt = db()->prepare("SELECT * FROM images WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => (int)$id]);
    return $stmt->fetch() ?: null;
}

/** 分页 + 关键词搜索查图片列表，$sort：date_desc（默认）/ date_asc / size_desc / size_asc */
function db_list_images($page = 1, $per = 20, $keyword = '', $sort = 'date_desc')
{
    $page = max(1, (int)$page);
    $per  = min(100, max(1, (int)$per));
    $offset = ($page - 1) * $per;
    $orders = [
        'date_desc' => 'id DESC',
        'date_asc'  => 'id ASC',
        'size_desc' => 'size DESC, id DESC',
        'size_asc'  => 'size ASC, id DESC',
    ];
    $order = $orders[$sort] ?? $orders['date_desc'];
    $pdo = db();
    $where = '';
    $params = [];
    if ($keyword !== '') {
        $where = "WHERE original_name LIKE :kw OR filename LIKE :kw";
        $params[':kw'] = '%' . $keyword . '%';
    }
    if ($keyword !== '') {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM images WHERE original_name LIKE :kw OR filename LIKE :kw");
        $stmt->execute($params);
        $total = (int)$stmt->fetchColumn();
    } else {
        $total = (int)$pdo->query("SELECT COUNT(*) FROM images")->fetchColumn();
    }
    $stmt = $pdo->prepare("SELECT * FROM images $where ORDER BY $order LIMIT :limit OFFSET :offset");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $per, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    return ['total' => $total, 'page' => $page, 'per' => $per, 'items' => $stmt->fetchAll()];
}

/** 按 id 删除一条记录 */
function db_delete_image($id)
{
    $stmt = db()->prepare("DELETE FROM images WHERE id = :id");
    return $stmt->execute([':id' => (int)$id]);
}
