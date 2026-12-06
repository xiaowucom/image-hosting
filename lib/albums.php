<?php
/**
 * 相册分组 v1.3：分组存在 albums 表，图片用 album_id 关联（0 = 未分组）。
 * 删分组时里面的图片回到未分组，不删图。
 */

require_once __DIR__ . '/db.php';

function album_list()
{
    $pdo = db();
    $albums = $pdo->query('SELECT a.*, (SELECT COUNT(*) FROM images i WHERE i.album_id = a.id AND i.deleted_at = \'\') AS count FROM albums a ORDER BY a.id ASC')->fetchAll();
    return $albums;
}

function album_create($name)
{
    $name = mb_substr(trim((string)$name), 0, 30);
    if ($name === '') {
        throw new RuntimeException('分组名不能为空');
    }
    $pdo = db();
    $stmt = $pdo->prepare('INSERT INTO albums (name, created_at) VALUES (:n, :t)');
    $stmt->execute([':n' => $name, ':t' => date('Y-m-d H:i:s')]);
    return (int)$pdo->lastInsertId();
}

function album_rename($id, $name)
{
    $name = mb_substr(trim((string)$name), 0, 30);
    if ($name === '') {
        throw new RuntimeException('分组名不能为空');
    }
    $stmt = db()->prepare('UPDATE albums SET name = :n WHERE id = :id');
    $stmt->execute([':n' => $name, ':id' => (int)$id]);
    return $stmt->rowCount();
}

function album_delete($id)
{
    $pdo = db();
    $pdo->prepare('UPDATE images SET album_id = 0 WHERE album_id = :id')->execute([':id' => (int)$id]);
    $stmt = $pdo->prepare('DELETE FROM albums WHERE id = :id');
    $stmt->execute([':id' => (int)$id]);
    return $stmt->rowCount();
}

/** 把一批图片移入分组（album_id=0 为移出到未分组） */
function album_assign_images(array $ids, $albumId)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), function ($id) {
        return $id > 0;
    })));
    if (empty($ids)) {
        return 0;
    }
    $albumId = (int)$albumId;
    if ($albumId !== 0) {
        $exists = db()->prepare('SELECT COUNT(*) FROM albums WHERE id = :id');
        $exists->execute([':id' => $albumId]);
        if ((int)$exists->fetchColumn() === 0) {
            throw new RuntimeException('分组不存在');
        }
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare("UPDATE images SET album_id = ? WHERE id IN ($placeholders)");
    $stmt->execute(array_merge([$albumId], $ids));
    return $stmt->rowCount();
}
