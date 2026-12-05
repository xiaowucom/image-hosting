<?php
/**
 * 图片列表接口 GET /api/list.php?page=1&per=20&keyword=xxx
 * 仅管理员可访问（后台管理页调用）。
 */
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/db.php';

if (!admin_logged_in()) {
    json_fail('请先登录管理员', 1, 401);
}
$page = (int)($_GET['page'] ?? 1);
$per = (int)($_GET['per'] ?? 20);
$keyword = trim($_GET['keyword'] ?? '');
$sort = trim($_GET['sort'] ?? 'date_desc');
$data = db_list_images($page, $per, $keyword, $sort);
foreach ($data['items'] as &$item) {
    $item['size_text'] = format_size($item['size']);
    // 老图没有缩略图时回退到原图
    if (empty($item['thumb_url'])) {
        $item['thumb_url'] = $item['url'];
    }
}
json_ok($data);
