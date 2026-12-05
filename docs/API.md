# API 文档（v1.1）

## 上传接口

`POST /api/upload.php`

表单字段：`file`（单张或 `file[]` 多张，一次最多 10 张；也兼容 `image` 字段）。

默认返回：

```json
{ "code": 0, "msg": "上传成功", "data": { "items": [{ "id": 1, "url": "https://域名/uploads/2026/12/xxx.webp", "thumb_url": "https://域名/uploads/thumbs/2026/12/xxx.webp", "name": "xxx.webp", "size": "123.4 KB", "width": 1200, "height": 800 }], "errors": [] } }
```

### PicGo 兼容

地址：`POST /api/upload.php?format=picgo&api=1`

返回：`{ "success": true, "result": ["https://域名/uploads/..."] }`

PicGo 配置（web-uploader 插件或自定义图床）：API 地址填上面这个，POST 参数名 `file`，JSON 路径 `$.result.0`，请求头 `Authorization: Bearer 你的 Token`。

### Typora 兼容

地址：`POST /api/upload.php?format=typora&api=1`

返回：`{ "success": 1, "message": "ok", "url": "https://域名/uploads/..." }`

Typora → 偏好设置 → 图像 → 上传服务选 Custom Image Uploader，命令（需装 curl）：

```bash
curl -F "file=@{filepath}" "https://你的域名/api/upload.php?format=typora&api=1" -H "Authorization: Bearer 你的 Token"
```

## API Token

在管理后台「API Token」卡片里生成 / 撤销。生成时明文只显示一次，请立即复制保存；重新生成会让旧 Token 立即失效。

Token 传递方式（任选其一）：

- 请求头 `Authorization: Bearer <token>`
- 请求头 `X-API-Token: <token>`
- 表单字段 `token` 或查询参数 `?token=`

规则：网页前台上传不受 Token 影响；带 `api=1` 参数的外部上传请求，在已生成 Token 时必须带有效 Token；未生成 Token 时外部上传也放行（保持 v1.0 兼容）。

## 后台接口（仅管理员登录后可用）

| 接口 | 方法 | 说明 |
|---|---|---|
| `GET /api/stats.php` | GET | 统计：`total` 总数、`total_size` 总字节、`total_size_text`、`today` 今日上传、`week` 近 7 天上传 |
| `GET /api/list.php?page=1&per=20&keyword=&sort=date_desc` | GET | 列表；`sort` 可选 `date_desc` / `date_asc` / `size_desc` / `size_asc`；每项含 `thumb_url`（老图回退为原图） |
| `POST /api/delete.php` | POST | 单张删除，参数 `id`、`csrf`；同时删原图、缩略图与数据库记录 |
| `POST /api/batch_delete.php` | POST | 批量删除，参数 `ids`（JSON 数组或逗号分隔，最多 100 张）、`csrf`；返回 `deleted` / `failed` |
| `GET /api/token.php` | GET | Token 掩码信息（`exists` / `prefix` / `created_at`，不含明文） |
| `POST /api/token.php` | POST | `action=generate` 生成（返回一次明文 `token`）/ `action=revoke` 撤销，需 `csrf` |

远程 URL 上传：`POST /api/fetch_url.php`，参数 `url`，走同一套校验、压缩与缩略图流程。
