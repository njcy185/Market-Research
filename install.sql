-- ============================================
-- 市场调研 / 问卷系统 数据库安装脚本 (合并版)
-- ============================================

CREATE DATABASE IF NOT EXISTS `market_survey` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `market_survey`;

-- ============================================
-- 1. 调研字段配置表
-- ============================================
CREATE TABLE IF NOT EXISTS `survey_fields` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `field_name` VARCHAR(100) NOT NULL UNIQUE,
    `label` VARCHAR(255) NOT NULL,
    `field_type` ENUM('text','textarea','select','radio','checkbox','file','date','agreement') NOT NULL DEFAULT 'text',
    `options` TEXT DEFAULT NULL COMMENT '选项，竖线分隔，格式：标签:值|标签:值',
    `required` TINYINT(1) NOT NULL DEFAULT 0,
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `sort_order` INT NOT NULL DEFAULT 0,
    KEY `idx_active_order` (`active`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 2. 问卷表
-- ============================================
CREATE TABLE IF NOT EXISTS `questionnaires` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(255) NOT NULL COMMENT '问卷标题',
    `description` TEXT COMMENT '问卷说明',
    `is_active` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '是否当前启用的问卷',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 3. 问卷题目表（含完整题型ENUM、logic_config）
-- ============================================
CREATE TABLE IF NOT EXISTS `questionnaire_questions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `questionnaire_id` INT NOT NULL COMMENT '所属问卷ID',
    `question_title` VARCHAR(500) NOT NULL COMMENT '题目标题',
    `question_type` ENUM('text','textarea','number','select','radio','checkbox','date','file','agreement','signature','agreement_sign','rating','matrix','sort','section','pagebreak') NOT NULL DEFAULT 'text' COMMENT '题型',
    `options` TEXT COMMENT '选项，竖线分隔，格式：标签:值|标签:值',
    `required` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '是否必填',
    `sort_order` INT NOT NULL DEFAULT 0 COMMENT '排序',
    `placeholder` VARCHAR(255) DEFAULT '' COMMENT '输入提示',
    `logic_config` TEXT NULL COMMENT '逻辑配置(JSON)：条件显示、评分等',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_qid_order` (`questionnaire_id`, `sort_order`),
    CONSTRAINT `fk_qq_questionnaire` FOREIGN KEY (`questionnaire_id`) REFERENCES `questionnaires`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 4. 调研提交记录表（含状态、问卷关联、更新时间）
-- ============================================
CREATE TABLE IF NOT EXISTS `survey_responses` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `questionnaire_id` INT DEFAULT NULL COMMENT '关联问卷ID',
    `assignment_id` INT DEFAULT NULL COMMENT '关联分配记录ID',
    `name` VARCHAR(100) NOT NULL DEFAULT '',
    `phone` VARCHAR(30) NOT NULL DEFAULT '',
    `email` VARCHAR(100) NOT NULL DEFAULT '',
    `company` VARCHAR(200) NOT NULL DEFAULT '',
    `industry` VARCHAR(100) NOT NULL DEFAULT '',
    `budget` VARCHAR(50) NOT NULL DEFAULT '',
    `need` TEXT DEFAULT NULL,
    `rating` VARCHAR(100) NOT NULL DEFAULT '',
    `source` VARCHAR(200) NOT NULL DEFAULT '',
    `extra_data` TEXT DEFAULT NULL COMMENT '动态字段数据 JSON',
    `status` ENUM('draft','incomplete','submitted','reviewing','approved','returned') NOT NULL DEFAULT 'submitted' COMMENT '回答状态',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
    KEY `idx_created_at` (`created_at`),
    KEY `idx_questionnaire_id` (`questionnaire_id`),
    KEY `idx_assignment_id` (`assignment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 5. 附件表
-- ============================================
CREATE TABLE IF NOT EXISTS `survey_attachments` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `response_id` INT NOT NULL,
    `field_name` VARCHAR(100) NOT NULL,
    `original_name` VARCHAR(255) NOT NULL,
    `stored_name` VARCHAR(255) NOT NULL,
    `file_path` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_response_id` (`response_id`),
    CONSTRAINT `fk_att_response` FOREIGN KEY (`response_id`) REFERENCES `survey_responses`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 6. 网站设置表
-- ============================================
CREATE TABLE IF NOT EXISTS `site_settings` (
    `id` TINYINT PRIMARY KEY,
    `site_title` VARCHAR(255) NOT NULL DEFAULT '市场调研系统',
    `site_description` VARCHAR(500) NOT NULL DEFAULT '' COMMENT 'SEO网站描述',
    `footer_record` VARCHAR(255) NOT NULL DEFAULT '',
    `copyright` VARCHAR(255) NOT NULL DEFAULT '',
    `closed_message` TEXT DEFAULT NULL COMMENT '问卷关闭提示语',
    `site_logo` VARCHAR(500) NOT NULL DEFAULT '' COMMENT '网站Logo图片路径',
    `site_icon` VARCHAR(500) NOT NULL DEFAULT '' COMMENT '网站Favicon图标路径'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `site_settings` (`id`, `site_title`, `site_description`, `footer_record`, `copyright`)
VALUES (1, '市场调研系统', '', '京ICP备00000000号', '© 2026 版权所有');

-- ============================================
-- 7. 前台用户表
-- ============================================
CREATE TABLE IF NOT EXISTS `site_users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(100) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- 8. 管理员表
-- ============================================
CREATE TABLE IF NOT EXISTS `admin_users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(100) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 管理员账号请导入后访问 /admin/fix_password.php 自动创建 (admin / admin123)
-- 创建完成后请立即删除 fix_password.php

-- ============================================
-- 9. 问卷分配表
-- ============================================
CREATE TABLE IF NOT EXISTS `questionnaire_assignments` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `questionnaire_id` INT NOT NULL COMMENT '问卷ID',
    `user_id` INT NOT NULL COMMENT '前台用户ID',
    `status` ENUM('pending','completed') NOT NULL DEFAULT 'pending' COMMENT '状态',
    `assigned_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT '分配时间',
    `completed_at` TIMESTAMP NULL DEFAULT NULL COMMENT '完成时间',
    UNIQUE KEY `uq_user_questionnaire` (`user_id`, `questionnaire_id`),
    INDEX `idx_questionnaire_id` (`questionnaire_id`),
    INDEX `idx_user_id` (`user_id`),
    CONSTRAINT `fk_qa_questionnaire` FOREIGN KEY (`questionnaire_id`) REFERENCES `questionnaires`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_qa_user` FOREIGN KEY (`user_id`) REFERENCES `site_users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='问卷分配记录';

-- ============================================
-- 10. 默认调研字段
-- ============================================
INSERT IGNORE INTO `survey_fields` (`field_name`, `label`, `field_type`, `options`, `required`, `active`, `sort_order`) VALUES
('name', '姓名', 'text', NULL, 1, 1, 1),
('phone', '手机号', 'text', NULL, 1, 1, 2),
('email', '邮箱', 'text', NULL, 0, 1, 3),
('company', '公司名称', 'text', NULL, 0, 1, 4),
('industry', '所属行业', 'text', NULL, 0, 1, 5),
('budget', '预算范围', 'select', '小于1万:<10k|1万-5万:10k-50k|5万-10万:50k-100k|大于10万:>100k', 0, 1, 6),
('need', '具体需求', 'textarea', NULL, 0, 1, 7),
('rating', '关注重点', 'radio', '服务和体验:5|价格与预算:4|技术实现:3|交付时效:2|品牌口碑:1', 0, 1, 8),
('source', '了解渠道', 'text', NULL, 0, 1, 9);

-- ============================================
-- 11. 将现有 survey_fields 导入为默认问卷
-- ============================================
INSERT INTO `questionnaires` (`id`, `title`, `description`, `is_active`)
SELECT 1, '默认调研问卷', '系统自动生成的默认问卷（基于原有字段配置）', 1
FROM `survey_fields`
WHERE (SELECT COUNT(*) FROM `questionnaires`) = 0
LIMIT 1;

INSERT INTO `questionnaire_questions` (`questionnaire_id`, `question_title`, `question_type`, `options`, `required`, `sort_order`)
SELECT 1, `label`, IF(`field_type`='rating','radio',`field_type`), `options`, `required`, `sort_order`
FROM `survey_fields`
WHERE `questionnaire_id` IS NULL
  AND (SELECT COUNT(*) FROM `questionnaire_questions`) = 0
  AND EXISTS (SELECT 1 FROM `questionnaires` WHERE `id` = 1);
