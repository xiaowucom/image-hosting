# 部署说明

## 方式一：虚拟主机（最适合新手）

1. 把源码包解压，全部文件上传到主机的网站根目录（一般是 `public_html/`、`www/` 或 `htdocs/`）。
2. 浏览器打开 `http://你的域名/install.php`，按提示完成环境检查并设置管理员密码。
3. 安装完成后删除或改名 `install.php`。
4. 打开首页即可上传。

注意：虚拟主机一般自带 PHP + SQLite，无需自己装数据库。如果 `install.php` 提示某扩展未开启，去主机控制面板的「PHP 扩展」里开启 `pdo_sqlite`、`fileinfo` 即可。

## 方式二：宝塔面板

1. 宝塔 → 网站 → 添加站点，PHP 版本选 7.4 或以上。
2. 把源码上传到站点目录。
3. PHP 设置 → 安装扩展：勾选 `fileinfo`、`pdo_sqlite`（一般默认已装），重启 PHP。
4. 打开 `http://你的域名/install.php` 完成安装。
5. 如需伪静态：本程序是原生 PHP，无需伪静态规则，直接访问即可。

## 方式三：VPS / 云服务器（Ubuntu 为例）

```bash
# 安装 PHP 与必要扩展
apt install php php-cli php-sqlite3 php-gd php-curl php-mbstring

# 假设源码放在 /var/www/img，赋予写权限
# 注意：一键更新需要 Web 用户能写程序文件，只给 uploads/data 赋权不够；
# 若用 root 解压/上传源码，程序文件会是 root 所有，更新时会复制失败，
# 必须把整个目录都交给 Web 运行用户（Ubuntu 是 www-data，CentOS 是 apache）
chown -R www-data:www-data /var/www/img
chmod 755 /var/www/img/uploads /var/www/img/data

# 本地快速测试（不用于生产）
cd /var/www/img && php -S 0.0.0.0:8080
# 浏览器打开 http://服务器IP:8080/install.php
```

## Nginx 注意点

- 网站根目录指向源码根目录（`index.php` 所在目录）。
- `uploads/` 与 `data/` 目录需要写权限。
- 建议在 Nginx 配置里加一条，禁止直接访问 `data/`：
  ```nginx
  location ^~ /data/ { deny all; }
  location ^~ /config/ { deny all; }
  ```
  （Apache 用户无需处理，目录下已有 `.htaccess` 保护。）

## 子目录部署

例如把程序放在 `https://example.com/img/` 下，无需任何配置：`base_url` 留空会自动推断。
但建议在 `config/config.php` 里把 `base_url` 写死成完整地址，避免反向代理或 CDN 导致推断错误。

## 注意：`php -S` 内置服务器仅供本地测试

`php -S` 不读取 `.htaccess`，`data/` 目录在测试环境下可能被直接访问到。
生产环境请务必使用 Apache（自带 `.htaccess` 保护）或 Nginx（按上面加 deny 规则），
不要把 `php -S` 直接暴露到公网。

## 上线前检查清单

- [ ] `install.php` 已完成安装，管理员密码已设置
- [ ] `install.php` 已删除或改名
- [ ] `config.php` 的 `base_url` 已填固定域名
- [ ] 上传一张测试图，四种外链格式都能复制、都能打开
- [ ] 后台 `admin.php` 能登录、能搜索、能删除
- [ ] `data/` 目录外部无法直接访问（访问 `http://域名/data/images.db` 应返回 403）
