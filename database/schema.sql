-- ===========================================
-- 数字人 SaaS 系统 - 数据库架构
-- Version: 1.0.0
-- ===========================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- -------------------------------------------
-- 管理员表
-- -------------------------------------------
DROP TABLE IF EXISTS `admins`;
CREATE TABLE `admins` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `email` VARCHAR(100) DEFAULT NULL,
    `role` ENUM('super_admin', 'admin', 'operator') DEFAULT 'admin',
    `status` TINYINT(1) DEFAULT 1 COMMENT '1=启用, 0=禁用',
    `last_login_at` DATETIME DEFAULT NULL,
    `last_login_ip` VARCHAR(45) DEFAULT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_username` (`username`),
    INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='管理员表';

-- -------------------------------------------
-- 系统配置表 (核心配置存储)
-- -------------------------------------------
DROP TABLE IF EXISTS `system_settings`;
CREATE TABLE `system_settings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `key_name` VARCHAR(100) NOT NULL UNIQUE COMMENT '配置键名',
    `key_value` TEXT DEFAULT NULL COMMENT '配置值',
    `group_name` VARCHAR(50) NOT NULL DEFAULT 'general' COMMENT '配置分组',
    `display_name` VARCHAR(100) DEFAULT NULL COMMENT '显示名称',
    `description` TEXT DEFAULT NULL COMMENT '配置说明',
    `field_type` VARCHAR(30) DEFAULT 'text' COMMENT 'text/textarea/select/password/number',
    `field_options` JSON DEFAULT NULL COMMENT '下拉选项等',
    `is_encrypted` TINYINT(1) DEFAULT 0 COMMENT '是否加密存储',
    `sort_order` INT DEFAULT 0 COMMENT '排序',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE INDEX `idx_key_name` (`key_name`),
    INDEX `idx_group_name` (`group_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='系统配置表';

-- -------------------------------------------
-- 预插入默认配置项
-- -------------------------------------------

-- 语音服务配置 (voice 组)
INSERT INTO `system_settings` (`key_name`, `key_value`, `group_name`, `display_name`, `description`, `field_type`, `field_options`, `is_encrypted`, `sort_order`) VALUES
-- 服务商选择
('voice_provider', 'aliyun', 'voice', '语音服务商', '选择语音识别和合成服务提供商', 'select', '{"options": [{"value": "aliyun", "label": "阿里云 (Aliyun NLS)"}, {"value": "volcengine", "label": "火山引擎 (Volcengine)"}, {"value": "openai", "label": "OpenAI (Whisper/TTS)"}]}', 0, 1),

-- 阿里云配置
('aliyun_access_key_id', '', 'voice', 'AccessKey ID', '阿里云 AccessKey ID，在阿里云控制台获取', 'text', NULL, 0, 10),
('aliyun_access_key_secret', '', 'voice', 'AccessKey Secret', '阿里云 AccessKey Secret，请妥善保管', 'password', NULL, 1, 11),
('aliyun_app_key', '', 'voice', 'AppKey (项目Key)', '智能语音交互项目的 AppKey，在 NLS 控制台创建项目后获取', 'text', NULL, 0, 12),
('aliyun_tts_voice', 'zhiyan_emo', 'voice', 'TTS 发音人', '语音合成发音人代码，如: zhiyan_emo(知燕情感), zhitian_emo(知甜情感), zhimi_emo(知蜜情感)', 'text', NULL, 0, 13),
('aliyun_tts_format', 'mp3', 'voice', 'TTS 音频格式', '合成音频的输出格式', 'select', '{"options": [{"value": "mp3", "label": "MP3"}, {"value": "wav", "label": "WAV"}, {"value": "pcm", "label": "PCM"}]}', 0, 14),
('aliyun_tts_sample_rate', '16000', 'voice', 'TTS 采样率', '音频采样率 (Hz)', 'select', '{"options": [{"value": "8000", "label": "8000 Hz"}, {"value": "16000", "label": "16000 Hz"}, {"value": "24000", "label": "24000 Hz"}]}', 0, 15),
('aliyun_tts_volume', '50', 'voice', 'TTS 音量', '音量大小 (0-100)', 'number', '{"min": 0, "max": 100}', 0, 16),
('aliyun_tts_speech_rate', '0', 'voice', 'TTS 语速', '语速 (-500 到 500)', 'number', '{"min": -500, "max": 500}', 0, 17),
('aliyun_tts_pitch_rate', '0', 'voice', 'TTS 语调', '语调 (-500 到 500)', 'number', '{"min": -500, "max": 500}', 0, 18),
('aliyun_nls_endpoint', 'wss://nls-gateway-cn-shanghai.aliyuncs.com/ws/v1', 'voice', 'NLS WebSocket 端点', '阿里云 NLS 实时语音 WebSocket 地址', 'text', NULL, 0, 19),
('aliyun_tts_rest_url', 'https://nls-gateway-cn-shanghai.aliyuncs.com/stream/v1/tts', 'voice', 'TTS REST API 地址', '阿里云语音合成 REST API 地址', 'text', NULL, 0, 20),

-- 火山引擎配置
('volcengine_access_key', '', 'voice', '火山引擎 Access Key', '火山引擎 Access Key', 'text', NULL, 0, 30),
('volcengine_secret_key', '', 'voice', '火山引擎 Secret Key', '火山引擎 Secret Key', 'password', NULL, 1, 31),
('volcengine_app_id', '', 'voice', '火山引擎 App ID', '火山引擎应用 ID', 'text', NULL, 0, 32),
('volcengine_tts_voice', 'zh_female_shuangkuaisisi_moon_bigtts', 'voice', '火山引擎 TTS 发音人', '火山引擎语音合成发音人', 'text', NULL, 0, 33),

-- OpenAI 配置
('openai_api_key', '', 'voice', 'OpenAI API Key', 'OpenAI API 密钥', 'password', NULL, 1, 40),
('openai_tts_model', 'tts-1', 'voice', 'OpenAI TTS 模型', 'tts-1 (快速) 或 tts-1-hd (高质量)', 'select', '{"options": [{"value": "tts-1", "label": "tts-1 (标准)"}, {"value": "tts-1-hd", "label": "tts-1-hd (高清)"}]}', 0, 41),
('openai_tts_voice', 'alloy', 'voice', 'OpenAI TTS 声音', 'OpenAI 声音选项', 'select', '{"options": [{"value": "alloy", "label": "Alloy"}, {"value": "echo", "label": "Echo"}, {"value": "fable", "label": "Fable"}, {"value": "onyx", "label": "Onyx"}, {"value": "nova", "label": "Nova"}, {"value": "shimmer", "label": "Shimmer"}]}', 0, 42),
('openai_whisper_model', 'whisper-1', 'voice', 'OpenAI ASR 模型', 'Whisper 语音识别模型', 'text', NULL, 0, 43),

-- LLM 大语言模型配置 (llm 组)
('llm_provider', 'deepseek', 'llm', 'LLM 服务商', '选择大语言模型服务商', 'select', '{"options": [{"value": "deepseek", "label": "DeepSeek"}, {"value": "openai", "label": "OpenAI GPT"}, {"value": "zhipu", "label": "智谱 AI (GLM)"}]}', 0, 1),
('deepseek_api_key', '', 'llm', 'DeepSeek API Key', 'DeepSeek API 密钥', 'password', NULL, 1, 10),
('deepseek_model', 'deepseek-chat', 'llm', 'DeepSeek 模型', '使用的模型名称', 'text', NULL, 0, 11),
('deepseek_base_url', 'https://api.deepseek.com', 'llm', 'DeepSeek API 地址', 'DeepSeek API 基础地址', 'text', NULL, 0, 12),
('llm_system_prompt', '你是一个友好、专业的AI数字人助理。请用简洁、自然的语言回答用户的问题。', 'llm', '系统提示词', 'AI 助手的系统提示词，用于定义角色和行为', 'textarea', NULL, 0, 20),
('llm_max_tokens', '2048', 'llm', '最大 Token 数', 'AI 回复的最大长度', 'number', '{"min": 100, "max": 8192}', 0, 21),
('llm_temperature', '0.7', 'llm', '温度参数', '控制回复的随机性 (0-2)', 'number', '{"min": 0, "max": 2, "step": 0.1}', 0, 22),

-- 数字人形象配置 (avatar 组)
('avatar_model_url', '/assets/live2d/default/model.json', 'avatar', 'Live2D 模型路径', 'Live2D 模型 JSON 文件路径', 'text', NULL, 0, 1),
('avatar_scale', '1.0', 'avatar', '模型缩放', '模型显示缩放比例', 'number', '{"min": 0.1, "max": 3, "step": 0.1}', 0, 2),
('avatar_position_x', '0', 'avatar', 'X 轴位置', '模型水平位置偏移', 'number', NULL, 0, 3),
('avatar_position_y', '0', 'avatar', 'Y 轴位置', '模型垂直位置偏移', 'number', NULL, 0, 4),
('avatar_idle_motion', 'idle', 'avatar', '待机动作', '待机时播放的动作组名称', 'text', NULL, 0, 5),

-- WebSocket 服务配置 (websocket 组)
('ws_host', '0.0.0.0', 'websocket', '监听地址', 'WebSocket 服务监听 IP', 'text', NULL, 0, 1),
('ws_port', '8282', 'websocket', '监听端口', 'WebSocket 服务监听端口', 'number', NULL, 0, 2),
('ws_worker_count', '4', 'websocket', 'Worker 进程数', 'Workerman Worker 进程数量', 'number', '{"min": 1, "max": 32}', 0, 3),

-- 通用配置 (general 组)
('site_name', '数字人 AI 助理', 'general', '站点名称', '系统显示名称', 'text', NULL, 0, 1),
('site_logo', '/assets/images/logo.png', 'general', '站点 Logo', 'Logo 图片路径', 'text', NULL, 0, 2),
('audio_cache_dir', '/storage/audio', 'general', '音频缓存目录', '合成音频文件存储目录', 'text', NULL, 0, 10),
('audio_cache_ttl', '3600', 'general', '音频缓存时间', '缓存保留时间(秒)', 'number', NULL, 0, 11);

-- -------------------------------------------
-- 用户表
-- -------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(50) NOT NULL COMMENT '用户名',
    `password` VARCHAR(255) NOT NULL COMMENT '加密后的密码',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `unique_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='用户表';

-- -------------------------------------------
-- 会话记录表
-- -------------------------------------------
DROP TABLE IF EXISTS `conversations`;
CREATE TABLE `conversations` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `session_id` VARCHAR(64) NOT NULL COMMENT '会话 ID',
    `user_id` VARCHAR(64) DEFAULT NULL COMMENT '用户标识',
    `role` ENUM('user', 'assistant', 'system') NOT NULL,
    `content` TEXT NOT NULL COMMENT '消息内容',
    `audio_url` VARCHAR(500) DEFAULT NULL COMMENT '音频文件 URL',
    `tokens_used` INT DEFAULT 0 COMMENT '消耗的 Token 数',
    `response_time` INT DEFAULT 0 COMMENT '响应时间(ms)',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_session_id` (`session_id`),
    INDEX `idx_user_id` (`user_id`),
    INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='会话记录表';

-- -------------------------------------------
-- 音频缓存表
-- -------------------------------------------
DROP TABLE IF EXISTS `audio_cache`;
CREATE TABLE `audio_cache` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `text_hash` VARCHAR(64) NOT NULL COMMENT '文本 MD5 哈希',
    `text_content` TEXT NOT NULL COMMENT '原始文本',
    `voice_id` VARCHAR(50) NOT NULL COMMENT '发音人 ID',
    `audio_path` VARCHAR(500) NOT NULL COMMENT '音频文件路径',
    `audio_duration` INT DEFAULT 0 COMMENT '音频时长(ms)',
    `file_size` INT DEFAULT 0 COMMENT '文件大小(bytes)',
    `hit_count` INT DEFAULT 0 COMMENT '命中次数',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `expires_at` DATETIME DEFAULT NULL COMMENT '过期时间',
    PRIMARY KEY (`id`),
    UNIQUE INDEX `idx_text_voice` (`text_hash`, `voice_id`),
    INDEX `idx_expires_at` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='音频缓存表';

-- -------------------------------------------
-- 操作日志表
-- -------------------------------------------
DROP TABLE IF EXISTS `operation_logs`;
CREATE TABLE `operation_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `admin_id` INT UNSIGNED DEFAULT NULL,
    `action` VARCHAR(100) NOT NULL COMMENT '操作类型',
    `target_type` VARCHAR(50) DEFAULT NULL COMMENT '操作对象类型',
    `target_id` VARCHAR(50) DEFAULT NULL COMMENT '操作对象 ID',
    `details` JSON DEFAULT NULL COMMENT '操作详情',
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `user_agent` VARCHAR(500) DEFAULT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_admin_id` (`admin_id`),
    INDEX `idx_action` (`action`),
    INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='操作日志表';

SET FOREIGN_KEY_CHECKS = 1;
