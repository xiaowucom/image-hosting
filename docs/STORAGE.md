# 对象存储说明（v1.1）

## 支持情况

| 存储 | 实现 | 依赖 |
|---|---|---|
| 本地 `local`（默认） | `config/storage_local.php` | 无 |
| 阿里云 OSS `oss` | `config/storage_oss.php`，Signature V1 原生签名直传 | 无，不用 SDK / Composer |
| 腾讯云 COS `cos` | `config/storage_cos.php`，q-sign sha1 原生签名直传 | 无，不用 SDK / Composer |

缩略图也走同一套存储：原图存 `年/月/随机名`，缩略图存 `thumbs/年/月/随机名`。

## 配置

`config/config.php` 里改 `storage` 并填好对应一节：

- OSS：`endpoint`（如 `oss-cn-hangzhou.aliyuncs.com`）、`bucket`、`access_key_id`、`access_key_secret`，可选 `custom_domain`
- COS：`region`（如 `ap-guangzhou`）、`bucket`（格式 `桶名-APPID`，如 `example-1250000000`）、`secret_id`、`secret_key`，可选 `custom_domain`

换存储后新上传走新存储，旧图片仍在原位置可正常访问；删除时会同时删原图和缩略图。

## 实测记录（2026-12-06，用户服务器 120.26.243.219，PHP 8.2）

- 网络：`oss-cn-hangzhou.aliyuncs.com` 0.125s、`cos.ap-guangzhou.myqcloud.com` 0.258s，均返回 403（未鉴权的正常响应），Packagist 也通
- 假 Bucket + 假密钥签名直传：OSS 与 COS 均返回 `NoSuchBucket`（404）；不带 Bucket 的 ListBuckets 请求返回 `InvalidAccessKeyId`（403）
- 结论：请求已到达云端、签名请求格式被接受，报错只在“Bucket / 密钥是假的、不存在”；**完整上传成功（HTTP 200）仍需真实 Bucket + 真实密钥才能验证**，下面是验证方法

## 用真实密钥验证（买家自测，3 步）

1. 在阿里云 / 腾讯云控制台建一个 Bucket（建议私有读写，公开读），记下上面的配置项
2. `config.php` 里填好并把 `storage` 改成 `oss` 或 `cos`，上传一张图
3. 检查：上传接口返回 200 且 `url` 能打开；进 Bucket 控制台能看到 `年/月/` 和 `thumbs/年/月/` 两个文件；后台删除后 Bucket 里两个文件都消失

常见报错对照：

- `NoSuchBucket`：Bucket 名或 endpoint / region 填错
- `InvalidAccessKeyId`：AccessKey / SecretId 不存在或填错
- `SignatureDoesNotMatch`：Secret / SecretKey 填错（或服务器时间偏差超过 15 分钟，校准服务器时间）
- `AccessDenied`：密钥没有该 Bucket 的读写权限，去控制台给 RAM / CAM 授权
