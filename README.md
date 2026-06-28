# 问卷管理系统

基于 PHP + MySQL 的 H5 问卷管理与填报系统，支持多问卷、题目动态配置、用户分配、审核流程、草稿保存及数据导出。

## 环境要求

- PHP 7.4+
- MySQL 5.7+ / MariaDB 10.3+
- 启用 PHP 扩展：`session`、`pdo_mysql`、`zip`、`mbstring`、`gd`

## 快速安装

### 1. 部署项目文件

将项目目录放置到 Web 服务器根目录下（如 `htdocs/njcy`）。

### 2. 导入数据库

```bash
mysql -u root -p < install.sql
```

脚本会自动创建 `market_survey` 数据库及所有表结构，并插入初始数据（默认字段、默认问卷）。

### 3. 配置数据库连接

编辑 `admin/config.php`：

```php
$DB_HOST = '127.0.0.1';
$DB_NAME = 'market_survey';
$DB_USER = 'root';
$DB_PASS = 'your_password';
```

### 4. 创建管理员账号

导入数据库后，在 `admin_users` 表中手动插入管理员账号：

```sql
INSERT INTO admin_users (username, password_hash)
VALUES ('admin', '$2y$10$...');
```

密码使用 `password_hash()` 生成（推荐使用 PHP 交互模式生成：

```bash
php -r "echo password_hash('admin123', PASSWORD_BCRYPT);"
```

> ⚠️ 原有 `admin/fix_password.php` 已移除，请使用上述方式创建管理员。

### 5. 确保目录可写

```bash
chmod 755 uploads/
```

## 目录结构

```
njcy/
├── index.php                       # 入口（转发）
├── config.php                      # 根配置代理（引用 admin/config.php）
├── login.php                       # 前台用户登录页
├── logout.php                      # 前台退出
├── save_draft.php                  # 草稿保存接口（AJAX）
├── submit.php                      # 问卷提交接口
├── view_attachment.php             # 附件查看/下载（需登录）
├── style.css                       # 全局样式
├── script.js                       # 前端脚本
├── install.sql                     # 数据库安装脚本
├── uploads/                        # 文件上传目录
│
├── admin/                          # 管理后台
│   ├── config.php                  # 核心配置（数据库、全局函数、CSRF 等）
│   ├── index.php                   # 管理首页 — 提交记录列表
│   ├── admin_login.php             # 管理员登录
│   ├── admin_logout.php            # 管理员退出
│   ├── admin_analysis.php          # 数据分析
│   ├── admin_charts.php            # 图表统计（Chart.js）
│   ├── admin_edit.php              # 编辑提交记录
│   ├── admin_excel.php             # Excel 导出
│   ├── admin_export.php            # CSV 导出
│   ├── admin_export_attachments.php# 附件打包导出（ZIP）
│   ├── admin_response_detail.php   # 提交详情与审核操作
│   ├── admin_site_settings.php     # 网站设置（标题、备案号、版权）
│   ├── admin_users.php             # 前台用户管理
│   ├── questionnaires.php          # 问卷管理（创建/启用/停用/导入/导出）
│   ├── questionnaire_assign.php    # 问卷分配（分配给前台用户）
│   ├── questionnaire_attachments.php # 问卷附件管理
│   ├── questionnaire_edit.php      # 问卷题目编辑器
│   ├── sidebar.php                 # 侧边栏导航
│   └── sidebar_close.php           # 侧边栏状态控制
│
├── user/                           # 前台用户端
│   ├── index.php                   # 用户首页（已分配问卷列表）
│   ├── login.php                   # 用户登录
│   └── logout.php                  # 用户退出
│
└── lib/
    └── SimplePDF.php               # PDF 生成辅助类
```

## 默认账号

| 角色 | 用户名 | 密码 |
|------|--------|------|
| 管理员 | admin | admin123（需自行用 password_hash 生成后插入） |

前台用户通过管理员在后台 `admin_users.php` 中创建。

## 功能说明

### 前台用户端

- 用户登录后查看已分配的问卷列表
- 问卷按启用状态展示：启用中的可填写，已关闭的显示「已关闭」
- 支持草稿自动/手动保存（`save_draft.php`）
- 文件上传（图片、文档等附件）
- 用户协议签署
- 同一用户同一问卷只显示一条记录（去重）
- 已审核通过的记录不可修改

### 管理后台

#### 问卷管理
- 创建/编辑/删除问卷
- 启用/停用问卷（停用后用户端显示为「已关闭」）
- 批量导入问卷题目（JSON 格式）
- 导出问卷及回答数据（CSV）
- 问卷分配给指定前台用户

#### 题目编辑器
- 支持 17 种题型：文本、多行文本、数字、下拉选择、单选、多选、日期、文件上传、协议、签名、评分、矩阵、排序、章节标题、分页符等
- 拖拽排序、条件逻辑（`logic_config`）
- 必填/可选设置
- 选项自定义

#### 提交记录
- 列表查看（分页、筛选、搜索）
- 详情查看与编辑（已审核通过的记录锁定）
- 审核流程：已提交 → 待审核 → 审核通过 / 回退
- 批量操作

#### 数据导出
- CSV 导出（带公式注入防护）
- Excel 导出
- 附件打包下载（ZIP）

#### 统计分析
- 图表统计（Chart.js）
- 数据分析面板

#### 系统设置
- 网站标题、备案号、版权信息
- 前台用户管理（增删改查）
- 管理员账号管理

## 审核流程

```
填写中 (draft/incomplete)
    ↓ 用户提交
已提交 (submitted)
    ↓ 管理员标记
待审核 (reviewing)
    ↓ 管理员审核通过
审核通过 (approved) ← 锁定，不可修改
    ↓ 管理员回退
已回退 (returned) → 用户可重新修改并提交
```

## 题目类型

| 类型 | 说明 |
|------|------|
| `text` | 单行文本 |
| `textarea` | 多行文本 |
| `number` | 数字输入 |
| `select` | 下拉选择 |
| `radio` | 单选按钮 |
| `checkbox` | 多选按钮 |
| `date` | 日期选择 |
| `file` | 文件上传 |
| `agreement` | 用户协议 |
| `agreement_sign` | 协议签署 |
| `signature` | 手写签名 |
| `rating` | 评分 |
| `matrix` | 矩阵题 |
| `sort` | 排序题 |
| `section` | 章节标题 |
| `pagebreak` | 分页符 |

## 安全特性

- 所有 SQL 查询使用 PDO 参数绑定，防止 SQL 注入
- XSS 防护：输出均经过 `htmlspecialchars()` 转义
- CSRF 防护：所有后台 POST 表单均包含 CSRF Token 校验
- Session 防护：登录后自动重新生成 Session ID
- 文件访问控制：附件查看需登录认证
- CSV 导出公式注入防护
- 密码使用 `password_hash()` / `password_verify()` 处理
- 已审核通过记录锁定，防止绕过前端修改

## 技术栈

- **后端**：PHP（原生，无框架）
- **数据库**：MySQL / MariaDB
- **前端**：原生 HTML5 + CSS3 + JavaScript
- **图表**：Chart.js
- **PDF**：自建 SimplePDF 类
