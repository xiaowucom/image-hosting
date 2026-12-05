# 轻量图床 v1.1

> 正在持续更新中

一个给新手开发者准备的轻量图床系统：**PHP + SQLite，无需 MySQL，上传到服务器就能跑**。

上传一张图片，立刻得到直链 / Markdown / HTML / BBCode 四种格式，粘贴到博客、论坛、文档里就能用。

## 功能

- **上传方式**：点击选择、拖拽上传、多图批量（一次最多 10 张）、Ctrl+V 粘贴上传、远程图片地址拉取
- **上传进度条**：大文件上传实时显示进度
- **一键复制外链**：直链、Markdown、HTML、BBCode 四种格式，点一下就复制
- **图片预览**：上传后立即显示缩略图、尺寸与大小
- **管理后台**：图片列表、按原文件名搜索、按时间/大小排序、分页、一键复制链接、删除（同时删文件与数据库记录）；统计卡片（总数、总占用、今日上传、近 7 天上传）；多选批量删除、批量复制直链 / Markdown
- **缩略图与压缩（v1.1）**：上传时自动生成 320px 缩略图（WebP 优先），后台列表只加载缩略图；JPG / PNG 自动转 WebP 压缩（GIF 不转，保动画；转完更大时保留原格式），GD 不可用时自动跳过、不阻塞上传
- **API Token 与 PicGo / Typora（v1.1）**：后台可生成 API Token，外部工具带 `api=1` 调用上传接口时必须带 Token（`Authorization: Bearer` / `X-API-Token` / `token` 字段）；上传接口支持 `?format=picgo`（`{success:true, result:[url]}`）与 `?format=typora`（`{success:1, url}`）两种兼容格式，详见 `docs/API.md`
- **存储**：默认本地存储，可选对接阿里云 OSS / 腾讯云 COS（v1.1 已真正接通：原生签名直传，零 SDK、零 Composer 依赖，见下方）
- **安全**：只允许 JPG / PNG / GIF / WebP，三重校验（扩展名 + 真实 MIME + 图片头）；文件名全部随机化；防目录遍历；上传目录禁止执行脚本；管理员密码哈希存储，代码里无任何默认密码、无后门、无远程遥测

## 环境要求

| 项目 | 要求 |
|---|---|
| PHP | 7.4 或以上（推荐 8.0+） |
| 扩展 | pdo_sqlite（必须）、fileinfo（必须）、gd（建议）、curl（远程上传用）、mbstring（建议） |
| 数据库 | 无需 MySQL，SQLite 文件数据库，自动创建在 `data/images.db` |
| 磁盘 | 按图片量准备，`uploads/` 与 `data/` 目录须可写 |

## 安装步骤（3 步）

1. **上传源码**：把本目录下所有文件上传到服务器（虚拟主机、宝塔、VPS 都可以），放到网站根目录或子目录，例如 `public_html/` 或 `www/img/`。
2. **打开安装页**：浏览器访问 `http://你的域名/install.php`，按页面提示检查环境，设置管理员密码，点「完成安装」。数据库会自动创建。
3. **开始使用**：访问首页上传图片；进 `admin.php` 管理图片。安装完成后建议删除或改名 `install.php`。

> 虚拟主机用户：一般不需要改任何配置，上传 → 打开 install.php → 设置密码即可。

## 怎么改域名

打开 `config/config.php`，把 `base_url` 改成你的域名，例如：

```php
'base_url' => 'https://img.example.com',
```

留空则自动按当前访问地址推断。换域名后旧图片链接会跟着变，**建议一开始就填好固定域名**，否则换域名后以前发出去的链接会失效。

## 怎么改上传大小

`config/config.php` 里改 `max_size`（单位：字节），例如改成 10MB：

```php
'max_size' => 10 * 1024 * 1024,
```

同时注意 PHP 自身的限制：`php.ini` 里的 `upload_max_filesize` 与 `post_max_size` 也要大于这个值，否则大文件传不上来。

## 怎么换存储（OSS / COS）

默认是本地存储（`'storage' => 'local'`），文件存在 `uploads/年/月/`。

- **阿里云 OSS**：在 `config/config.php` 里把 `storage` 改成 `'oss'`，填好 `oss` 一节（endpoint / bucket / AccessKey）。v1.1 起用 OSS Signature V1 原生签名直传，**不用装 SDK、不用 Composer**。
- **腾讯云 COS**：把 `storage` 改成 `'cos'`，填好 `cos` 一节（region / bucket / SecretId / SecretKey）。v1.1 起用 COS q-sign sha1 原生签名直传，**不用装 SDK、不用 Composer**。

换存储后新上传的图片走新存储，旧图片仍在原位置可正常访问。实测方法与注意事项见 `docs/STORAGE.md`：服务器到两家对象存储网络均通，用假 Bucket / 假密钥测试时云端返回 `NoSuchBucket` / `InvalidAccessKeyId`（说明请求已到达云端、格式被接受）；完整上传成功仍需真实 Bucket + 真实密钥验证。

## 文件结构

```
image-hosting/
├── index.php            首页（上传前台）
├── admin.php            管理后台（登录 + 列表 + 搜索 + 删除）
├── install.php          安装检查页（环境检查 + 设置管理员密码）
├── config/
│   ├── config.php       主配置：改域名、改大小、换存储都在这里
│   ├── storage_local.php  本地存储实现
│   ├── storage_oss.php    阿里云 OSS（v1.1 原生签名直传，无 SDK）
│   └── storage_cos.php    腾讯云 COS（v1.1 原生签名直传，无 SDK）
├── lib/
│   ├── helpers.php      工具函数（转义、JSON、随机文件名等）
│   ├── db.php           SQLite 操作（建表、写入、列表、删除、统计、排序）
│   ├── upload.php       上传校验与保存、远程拉取（含 SSRF 基础防护）
│   ├── image.php        v1.1 缩略图 + 压缩 / 转 WebP（GD）
│   ├── api_token.php    v1.1 API Token 生成 / 校验（PicGo / Typora 用）
│   ├── auth.php         管理员登录、密码哈希、CSRF token
│   └── storage.php      存储接口与工厂（换存储不用改上传逻辑）
├── api/
│   ├── upload.php       上传接口（单图 / 多图 / 粘贴上传，兼容 PicGo / Typora 格式）
│   ├── fetch_url.php    远程 URL 拉取接口
│   ├── list.php         后台列表接口（需登录，支持排序）
│   ├── stats.php        v1.1 后台统计接口（需登录）
│   ├── batch_delete.php v1.1 批量删除接口（需登录 + CSRF）
│   ├── token.php        v1.1 API Token 管理接口（需登录 + CSRF）
│   └── delete.php       删除接口（需登录 + CSRF）
├── assets/
│   ├── css/style.css    动漫贴纸风样式（橙色主色、半调圆点、硬阴影）
│   └── js/app.js        前台交互（拖拽、粘贴、进度、复制外链）
├── uploads/             图片保存目录（自动按年/月分目录，禁止执行脚本）
├── data/                SQLite 数据库与管理员密码哈希（禁止外部访问）
├── docs/
│   ├── DEPLOY.md        部署说明（宝塔 / 虚拟主机 / Nginx 注意点）
│   ├── API.md           API 文档（PicGo / Typora 接入、Token、统计与批量接口）
│   └── demo.md          演示说明（怎么给买家看演示才安全）
├── screenshots/         演示截图
└── LICENSE              MIT 开源协议
```

## v1.1 更新日志

- 缩略图：上传自动生成 320px 缩略图（`thumbs/年/月/`），后台与前台预览都走缩略图，原图链接不变；老图没有缩略图时自动回退到原图
- 压缩：JPG / PNG 自动转 WebP（质量 82，可在 `config.php` 里改 `compress_quality` / `convert_webp` 关闭）；GIF 不转
- 统计：后台顶部新增总数、总占用、今日上传、近 7 天上传
- 批量：后台多选批量删除、批量复制直链、批量复制 Markdown；列表支持按时间 / 大小排序
- API Token：后台生成 / 撤销 Token，PicGo、Typora 接入见 `docs/API.md`
- 对象存储真正接通：OSS / COS 改用原生签名直传（零 SDK），不再是 TODO 占位；服务器实测网络通，假密钥测试云端返回 `NoSuchBucket` / `InvalidAccessKeyId`，完整上传需真实 Bucket + 密钥验证，见 `docs/STORAGE.md`

## 常见问题

**Q：打开页面是空白 / 500 错误？**
A：先打开 `install.php` 看环境检查哪一项没通过。最常见的是没开 `pdo_sqlite` 或 `fileinfo`，虚拟主机在控制面板里开启即可；宝塔在「软件商店 → PHP → 设置 → 安装扩展」里开启。

**Q：上传提示“文件超过大小限制”？**
A：先看 `config.php` 的 `max_size`，再看 `php.ini` 的 `upload_max_filesize` 和 `post_max_size`，三个值都要大于你的文件。

**Q：图片传上去了但打不开（404）？**
A：检查 `config.php` 的 `base_url` 是否填对；子目录部署时确认访问地址与上传目录一致；再检查 `uploads/` 目录权限是否为 755。

**Q：忘记管理员密码怎么办？**
A：删除 `data/.admin.json`，重新打开 `install.php` 设置新密码即可，图片数据不受影响。

**Q：能商用吗？能二次开发吗？**
A：可以。本项目采用 MIT 协议，可商用、可修改、可二次开发，但须保留 LICENSE 文件与版权声明，详见 LICENSE。

**Q：演示站怎么给别人看才不会被扒源码？**
A：只给买家看前台首页（上传页），不要把整套源码文件放在公开访问的演示服务器上；演示服务器与发货用的源码包分开。详见 `docs/demo.md`。

## 协议

MIT License，详见 LICENSE 文件。本项目为原创开发，设计思路参考了开源图床的常见功能形态，未复制任何第三方的整套代码。
