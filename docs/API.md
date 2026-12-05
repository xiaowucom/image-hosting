# API 文档（v1.2）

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
| `GET /api/stats.php` | GET | 统计：`total` 总数、`total_size` 总字节、`total_size_text`、`today` 今日上传、`week` 近 7 天上传；v1.2 新增 `trash` 回收站数、`views` 总浏览量、`daily` 近 7 天每天上传数 |
| `GET /api/list.php?page=1&per=20&keyword=&sort=date_desc` | GET | 列表；`sort` 可选 `date_desc` / `date_asc` / `size_desc` / `size_asc` / `views_desc`；`trash=1` 只看回收站；每项含 `thumb_url`（老图回退为原图）、`views`；v1.2 起有效 API Token 也能调用 |
| `POST /api/delete.php` | POST | 参数 `id`、`csrf`、`action`：`trash`（默认，移入回收站）/ `restore`（恢复）/ `hard`（彻底删除，同时删原图、缩略图与数据库记录） |
| `POST /api/batch_delete.php` | POST | 批量操作，参数 `ids`（JSON 数组或逗号分隔，最多 100 张）、`csrf`、`action`：`trash` / `restore` / `hard`；返回 `done` / `failed` |
| `GET /api/token.php` | GET | Token 掩码信息（`exists` / `prefix` / `created_at`，不含明文） |
| `POST /api/token.php` | POST | `action=generate` 生成（返回一次明文 `token`）/ `action=revoke` 撤销，需 `csrf` |
| `GET /api/settings.php` | GET | 当前后台设置（密钥不回显明文，只返回是否已填） |
| `POST /api/settings.php` | POST | 保存设置 / 改密码（`action=change_password`，需当前密码），需 `csrf` |
| `GET /api/health.php` | GET | 健康检查项 + 登录日志（最近 30 条）+ 备份列表 |
| `POST /api/maintenance.php` | POST | 运维操作，需 `csrf`；`action`：`repair_thumbs`（补缩略图）/ `clean_orphans`（清孤儿文件）/ `purge_trash`（清过期回收站）/ `delete_install`（删 install.php）/ `test_storage`（测存储连接） |
| `GET /api/backup.php?download=文件名` | GET | 下载备份 zip |
| `POST /api/backup.php` | POST | `action=make` 生成备份 / `action=restore` 上传备份 zip 恢复（恢复前自动备份当前站），需 `csrf` |
| `GET /api/update.php?action=check` | GET | 查 GitHub 最新版（Release，暂无 Release 时用 Contents API 读 VERSION 比对） |
| `POST /api/update.php` | POST | 执行一键更新（下载 → 备份 → 替换 → 迁移，失败自动回滚），需 `csrf` |

远程 URL 上传：`POST /api/fetch_url.php`，参数 `url`（单个）或 `urls`（多行文本 / JSON 数组，v1.2 批量拉取），走同一套校验、压缩与缩略图流程。

统计链接：`GET /view.php?id=123`，站内浏览计数 +1 后 302 跳到原图；`?beacon=1` 只计数不跳转（供 JS 灯箱调用）。外链直访原图地址不计数。
