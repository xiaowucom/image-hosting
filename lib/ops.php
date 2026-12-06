<?php
/**
 * 后台操作记录 v1.3：管理员在后台做的关键操作记一笔（删图、批量操作、分组、
 * 审核、改设置、更新、迁移等），存在 op_log 表，只保留最近 200 条。
 * 作用：图丢了、设置变了，能回来查是谁（只有一个管理员，就是“什么时候干了什么”）。
 */

require_once __DIR__ . '/db.php';

function op_log($action, $detail = '')
{
    try {
        $pdo = db();
        $stmt = $pdo->prepare('INSERT INTO op_log (action, detail, created_at) VALUES (:a, :d, :t)');
        $stmt->execute([':a' => mb_substr((string)$action, 0, 40), ':d' => mb_substr((string)$detail, 0, 200), ':t' => date('Y-m-d H:i:s')]);
        // 只留最近 200 条
        $pdo->exec('DELETE FROM op_log WHERE id NOT IN (SELECT id FROM op_log ORDER BY id DESC LIMIT 200)');
    } catch (Throwable $ignored) {
    }
}

function op_list($limit = 50)
{
    return db()->query('SELECT * FROM op_log ORDER BY id DESC LIMIT ' . max(1, (int)$limit))->fetchAll();
}

function op_clear()
{
    db()->exec('DELETE FROM op_log');
}
