# 市场调研系统

基于 PHP + MySQL 的 H5 移动端市场调研程序，支持动态字段配置、数据导出与管理。

## 环境要求

- PHP 7.4+
- MySQL 5.7+ / MariaDB 10.3+
- 启用 `session`、`pdo_mysql`、`zip` 扩展

## 安装步骤

1. 将项目文件放置到 Web 服务器目录（如 `htdocs/njcy`）
2. 导入数据库：
   ```bash
   mysql -u root -p < install.sql
   ```
3. 修改 `config.php` 中的数据库连接信息：
   ```php
   $DB_HOST = '127.0.0.1';
   $DB_NAME = 'market_survey';
   $DB_USER = 'root';
   $DB_PASS = 'your_password';
   ```
4. 确保 `uploads/` 目录存在且可写

## 目录结构

```
njcy/
├── index.php                  # 首页 - 调研表单
├── submit.php                 # 表单提交处理
├── login.php                  # 前台用户登录
├── logout.php                 # 前台退出
├── view_attachment.php        # 附件查看/下载
├── config.php                 # 配置文件（数据库、公共函数）
├── style.css                  # 全局样式
├── script.js                  # 前端脚本
├── install.sql                # 数据库安装脚本
├── uploads/                   # 文件上传目录
├── admin/
│   ├── index.php              # 管理首页 - 调研结果列表
│   ├── admin_login.php        # 管理员登录
│   ├── admin_logout.php       # 管理员退出
│   ├── admin_fields.php       # 字段配置
│   ├── admin_edit.php         # 编辑记录
│   ├── admin_users.php        # 前台用户管理
│   ├── admin_site_settings.php# 网站设置
│   ├── admin_export.php       # CSV 导出
│   ├── admin_excel.php        # Excel 导出
│   ├── admin_export_attachments.php # 附件导出
│   ├── admin_charts.php       # 图表统计
│   └── admin_helpers.php      # 后台辅助函数
└── README.md
```

## 默认账号

| 角色 | 用户名 | 密码 |
|------|--------|------|
| 管理员 | admin | admin123 |

## 功能说明

### 前台
- 动态表单渲染，支持 8 种字段类型
- 表单校验与提交
- 文件上传
- 用户协议签署

### 后台
- 调研结果列表（分页、筛选）
- 记录编辑与删除
- 字段配置（新增/编辑/删除/启用/停用）
- 前台用户管理
- 网站设置（标题、备案号、版权）
- 数据导出（CSV / Excel / 附件打包）
- 图表统计（Chart.js）

### 字段类型
- `text` - 单行文本
- `textarea` - 多行文本
- `select` - 下拉选择
- `radio` - 单选按钮
- `checkbox` - 多选按钮
- `file` - 文件上传
- `date` - 日期选择
- `agreement` - 用户协议
