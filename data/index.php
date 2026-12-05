<?php
// data 目录禁止直接访问：数据库与管理员密码哈希都在这里。
// Apache 下由 .htaccess 拦截；Nginx 下请按 docs/DEPLOY.md 加 deny 规则。
http_response_code(403);
exit('Forbidden');
