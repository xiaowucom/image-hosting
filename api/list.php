<?php
/**
 * 图片列表接口 GET /api/list.php?page=1&per=20&keyword=xxx&sort=date_desc&trash=0
 * 管理员登录或有效 API Token（v1.2 外部工具拉列表用）可访问。
 */
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/api_token.php';

if (!admin_logged_in() && !api_token_check()) {
    json_fail('请先登录管理员', 1, 401);
}
$page = (int)($_GET['page'] ?? 1);
$per = (int)($_GET['per'] ?? 20);
$keyword = trim($_GET['keyword'] ?? '');
$sort = trim($_GET['sort'] ?? 'date_desc');
$trash = !empty($_GET['trash']);
$album = isset($_GET['album']) ? (int)$_GET['album'] : -1;
$pendingOnly = !empty($_GET['pending']);
$dateRange = in_array($_GET['date_range'] ?? '', ['today', 'week', 'month'], true) ? $_GET['date_range'] : '';
$sizeRange = in_array($_GET['size_range'] ?? '', ['small', 'medium', 'large', 'huge'], true) ? $_GET['size_range'] : '';
$data = db_list_images($page, $per, $keyword, $sort, $trash, $album, $pendingOnly, $dateRange, $sizeRange);
$data['pending_count'] = db_pending_count();
$data['pages'] = $data['per'] > 0 ? (int)ceil($data['total'] / $data['per']) : 0;
foreach ($data['items'] as &$item) {
    $item['size_text'] = format_size($item['size']);
    // 老图没有缩略图时回退到原图
    if (empty($item['thumb_url'])) {
        $item['thumb_url'] = $item['url'];
    }
}
json_ok($data);
