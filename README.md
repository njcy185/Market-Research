# 问卷管理系统

基于 PHP + MySQL 的 H5 问卷管理与填报系统，支持多问卷、17 种题型动态配置、用户分配、审核流程、手写签名/协议签署 PDF 生成、草稿保存及多格式数据导出。

## 环境要求

- PHP 7.4+（兼容 PHP 8.x）
- MySQL 5.7+ / MariaDB 10.3+
- Web 服务器：Apache（推荐，需 `mod_rewrite`）或 IIS
- 启用 PHP 扩展：
  - **必须**：`pdo_mysql`、`session`、`mbstring`、`gd`、`fileinfo`
  - **推荐**：`zip`（附件打包导出）、`exif`（图片方向修正）
- GD 需支持 FreeType（用于中文 PDF 签名渲染）
- 中文字体（Windows 已内置，Linux 需安装 `wqy-zenhei` 或 `noto-cjk`）

## 快速安装

### 1. 部署项目文件

将项目目录放置到 Web 服务器根目录下（如 `htdocs/njcy`）。

### 2. 导入数据库

```bash
mysql -u root -p < install.sql
```

脚本会自动创建 `market_survey` 数据库及所有表结构，并插入初始数据（默认问卷、默认字段）。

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

```bash
# 生成密码哈希
php -r "echo password_hash('admin123', PASSWORD_BCRYPT);"

# 插入数据库
mysql -u root -p market_survey -e "
INSERT INTO admin_users (username, password_hash)
VALUES ('admin', '上面输出的哈希值');
"
```

### 5. 确保目录可写

```bash
mkdir -p uploads/logs
chmod -R 755 uploads/
```

> IIS 用户需为 `IIS_IUSRS` 或应用池账户赋予 `uploads/` 目录写入权限。

### 6. URL 重写（可选）

- **Apache**：`.htaccess` 已内置伪静态规则，确保 `AllowOverride All`
- **IIS**：可导入 `.htaccess` 规则或直接使用 `.php` 路径访问

## 默认账号

| 角色 | 用户名 | 密码 |
|------|--------|------|
| 管理员 | admin | admin123（需自行用 `password_hash` 生成后插入） |

前台用户通过管理员在后台 `用户管理` 中创建。

## 目录结构

```
njcy/
├── index.php                    # 前台问卷填写主页面
├── config.php                   # 根配置代理（引用 admin/config.php）
├── login.php                    # 前台登录重定向
├── logout.php                   # 前台登出
├── submit.php                   # 问卷提交处理接口
├── save_draft.php               # 草稿保存接口（AJAX JSON）
├── view_attachment.php          # 附件查看/下载（含签名图片及PDF预览）
├── style.css                    # 全局样式
├── script.js                    # 前端交互脚本（签名板、分页、拖拽等）
├── install.sql                  # 数据库安装脚本
├── uploads/                     # 文件上传目录（按问卷ID分目录）
│   ├── {questionnaire_id}/      # 各问卷上传文件
│   │   ├── signatures/          # 签名图片及协议PDF
│   │   └── tmp/                 # PDF生成临时目录
│   └── logs/                    # 错误日志
│
├── admin/                       # 管理后台
│   ├── config.php               # 核心配置（数据库、全局函数、路由、CSRF）
│   ├── index.php                # 仪表盘（统计卡片 + 提交列表 + 导出入口）
│   ├── admin_login.php          # 管理员登录
│   ├── admin_logout.php         # 管理员登出
│   ├── admin_analysis.php       # 问卷审核（状态流转、趋势图、统计概览）
│   ├── admin_charts.php         # 数据分析（柱状图、饼图、汇总表）
│   ├── admin_edit.php           # 编辑提交记录
│   ├── admin_excel.php          # Excel (.xlsx) 导出
│   ├── admin_export.php         # 多格式导出（CSV/JSON/Excel/HTML预览）
│   ├── admin_export_attachments.php # 批量打包附件为 ZIP
│   ├── admin_response_detail.php    # 回答详情与审核操作
│   ├── admin_site_settings.php  # 网站设置（标题/Logo/Favicon/版权/关闭提示）
│   ├── admin_users.php          # 前台用户管理
│   ├── questionnaires.php       # 问卷管理（增删改查/复制/激活/导入导出）
│   ├── questionnaire_assign.php     # 问卷用户分配
│   ├── questionnaire_attachments.php # 问卷附件管理
│   ├── questionnaire_edit.php   # 题目编辑器（17种题型/排序/逻辑配置）
│   ├── sidebar.php              # 侧边栏导航
│   └── sidebar_close.php        # 侧边栏闭合
│
├── user/                        # 前台用户端
│   ├── index.php                # 用户中心（已分配问卷列表/状态总览）
│   ├── login.php                # 用户登录
│   └── logout.php               # 用户登出
│
└── lib/
    └── SimplePDF.php            # 轻量级 PDF 生成类（GD 渲染中文 + 签名合成）
```

## 功能说明

### 前台用户端

#### 用户中心
- 登录后展示已分配的问卷列表
- 统计面板：全部问卷数、待填写、审核中、已通过数量
- 问卷状态标签：待填写 / 已提交 / 审核通过 / 已回退 / 已关闭
- 操作入口：去填写、查看、修改、重新填写

#### 问卷填写
- 多步骤分页导航（`pagebreak` 题型支持）
- 条件显示逻辑（根据前置题目答案动态显示/隐藏后续题目）
- 文件上传（可配置扩展名、数量、大小限制，自动生成缩略图）
- Canvas 手写签名（笔迹渲染，支持清除重签）
- 协议确认（勾选 + 手写签名组合）
- 草稿自动/手动保存（`save_draft.php`，AJAX 静默保存）
- 已审核通过的记录只读展示，回退后可重新修改提交

#### 协议签署
- `agreement`：纯协议确认（勾选复选框）
- `signature`：手写签名（Canvas → base64 → PNG → PDF）
- `agreement_sign`：协议文本 + 手写签名组合，提交后自动生成含协议内容和签名的 PDF

### 管理后台

#### 仪表盘
- 统计卡片：总提交数、今日新增、近 7 天新增、问卷总数
- 当前启用问卷提示
- 最近提交列表，支持筛选和分页
- 导出下拉菜单：HTML 预览 / CSV / Excel / JSON / 附件 ZIP

#### 问卷管理
- 创建、编辑、删除、复制问卷
- 启用/停用问卷（停用后用户端显示「已关闭」）
- 导出问卷结构为 JSON（含题目配置）
- 从 JSON 文件导入问卷（批量创建题目）

#### 题目编辑器
- 支持 17 种题型（详见下方题型列表）
- 拖拽排序
- 条件显示逻辑配置（`depends_on` / `depends_value` / `depends_op`）
- 必填/可选设置
- 选项自定义（支持 `标签:值` 格式）

#### 问卷分配
- 将问卷分配给指定前台用户
- 批量分配/取消分配
- 完成状态统计

#### 审核流程
- 回答状态流转：已提交 → 待审核 → 审核通过 / 回退
- 审核通过后记录锁定，用户不可修改
- 回退后用户可重新填写并提交
- 回答详情页展示完整题目回复、附件、签名图片及协议 PDF
- 协议签署题旁提供「下载签署协议」按钮，可直接下载签字 PDF

#### 数据分析
- 对 `select`、`radio`、`checkbox`、`rating`、`matrix`、`sort` 题型可视化分析
- Canvas 原生绘制柱状图和饼图
- 统计汇总表
- 近 30 天提交趋势图

#### 数据导出
- **CSV**：BOM UTF-8 编码，公式注入防护
- **Excel**：原生 PHP 生成 .xlsx（ZIP + OpenXML，无需第三方库）
- **JSON**：结构化导出
- **HTML**：在线预览
- **附件 ZIP**：全部附件按回答 ID 分目录打包下载

#### 系统设置
- 网站标题、描述（SEO）
- 页脚备案号和版权信息
- 问卷调查关闭时的提示语
- 网站 Logo 上传（支持 JPG/PNG/GIF/WebP/SVG，≤2MB）
- Favicon 图标上传（支持 ICO/PNG 等，≤1MB）
- 删除已上传文件

#### 用户管理
- 前台用户创建/删除/列表查看

### 审核流程

```
草稿 (draft)
    ↓ 用户提交
已提交 (submitted)
    ↓ 管理员标记为待审核
待审核 (reviewing)
    ↓ 审核通过          ↓ 回退
审核通过 (approved)    已回退 (returned)
    ↓ (锁定不可修改)      ↓ 用户重新填写
                        已提交 (submitted) → ...
```

## 题目类型

| 类型 | 说明 | 备注 |
|------|------|------|
| `text` | 单行文本 | |
| `textarea` | 多行文本 | |
| `number` | 数字输入 | |
| `select` | 下拉选择 | 支持 `标签:值` 选项格式 |
| `radio` | 单选按钮组 | |
| `checkbox` | 多选按钮组 | |
| `date` | 日期时间选择 | `datetime-local` 控件 |
| `file` | 文件上传 | 可配置扩展名/数量/大小限制，自动生成缩略图 |
| `agreement` | 协议确认 | 展示协议文本，用户勾选同意 |
| `agreement_sign` | 协议签署 | 协议文本 + 手写签名，自动生成签字 PDF |
| `signature` | 手写签名 | Canvas 手写 → PNG + PDF |
| `rating` | 星级评分 | 1-5 星 |
| `matrix` | 矩阵量表 | 行标签 × 列选项表格 |
| `sort` | 排序题 | 拖拽排序 |
| `section` | 章节标题 | 纯标题分隔，不参与分页和数据收集 |
| `pagebreak` | 分页符 | 多步骤表单导航 |

## PDF 签名生成

系统内置 `SimplePDF` 类（`lib/SimplePDF.php`），通过 GD 扩展将协议文本渲染为图片，再与用户手写签名合成一份 PDF 文档：

- 文本渲染：GD `imagettftext()` + 中文字体（自动检测系统可用字体）
- 签名合成：签名区域带边框和标注「签字人签名」「签署日期」
- 输出格式：PDF 1.4，JPEG 压缩，支持中文
- 降级方案：GD 不可用或字体缺失时，保存签名 PNG 作为替代输出
- 生成路径：`uploads/{问卷ID}/signatures/agreement_{回答ID}_{题目ID}_{时间}.pdf`

## 技术特性

### 路由与 URL
- Apache `mod_rewrite` 伪静态 URL（如 `/admin/questionnaire/5/assign`）
- IIS 兼容（代码中内置临时目录兼容处理）
- 回退支持 `.php` 直接访问

### 安全防护
- SQL 注入防护：全部使用 PDO 参数绑定
- XSS 防护：输出均经 `htmlspecialchars()` 转义
- CSRF 防护：后台 POST 表单均包含随机 32 字节 Token + `hash_equals()` 校验
- Session 防护：登录后自动重新生成 Session ID
- 文件访问控制：附件查看需登录认证，`admin/config.php` 禁止直接访问
- CSV 导出公式注入防护（`=`/`+`/`-`/`@` 前缀转义）
- 密码使用 `password_hash()` / `password_verify()` 处理
- 文件上传类型和大小服务端二次校验
- 已审核通过记录锁定，不可绕过前端修改

### 数据库
- 10 张表，InnoDB 引擎，utf8mb4 字符集
- 外键级联删除
- JSON 字段存储动态题目回答（`extra_data`）

### 前端
- 原生 JavaScript + Canvas API，无框架依赖
- 移动端响应式适配
- 签名板支持触摸和鼠标事件
- 多步骤分页导航动画

## 技术栈

| 层次 | 技术 |
|------|------|
| 后端 | PHP 7.4+（原生，面向过程） |
| 数据库 | MySQL / MariaDB（utf8mb4） |
| 前端 | HTML5 + CSS3 + JavaScript（ES6） |
| 图表 | Canvas API（原生绘制） |
| PDF | 自建 SimplePDF 类（GD + FreeType） |
| Excel | 原生 ZIP + OpenXML（无第三方依赖） |
| 鉴权 | Session + password_hash |
