# 数字人 SaaS 系统

<div align="center">
  <img src="https://img.shields.io/badge/PHP-8.0+-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP">
  <img src="https://img.shields.io/badge/MySQL-5.7+-4479A1?style=flat-square&logo=mysql&logoColor=white" alt="MySQL">
  <img src="https://img.shields.io/badge/Workerman-WebSocket-green?style=flat-square" alt="Workerman">
  <img src="https://img.shields.io/badge/Live2D-Cubism%204-ff69b4?style=flat-square" alt="Live2D">
</div>

<br>

基于 **PHP 8 + MySQL + Workerman** 的可私有化部署数字人交互系统。支持语音识别、AI 对话、语音合成和 Live2D 数字人形象。

## ✨ 功能特性

| 功能 | 描述 |
|------|------|
| 🎙️ 语音交互 | 支持阿里云 NLS、火山引擎、OpenAI Whisper 语音服务 |
| 🧠 AI 对话 | 集成 DeepSeek、ChatGPT 等大语言模型 |
| 👤 Live2D 数字人 | 带口型同步的虚拟形象，支持自定义模型 |
| 🔊 语音合成 | TTS 文本转语音，支持多种音色 |
| 🔌 实时通信 | 基于 Workerman 的 WebSocket 双工通信 |
| ⚙️ 可视化配置 | 完整的后台管理界面，无需修改代码 |

## 📦 系统要求

- **PHP** >= 8.0
- **MySQL** >= 5.7
- **PHP 扩展**: mysqli, curl, json, mbstring, openssl, pcntl, posix

## 🚀 快速开始

### 1. 下载项目

```bash
git clone https://github.com/zju-hhj/digital-human
cd digital-human
```

### 2. 安装 PHP 依赖

```bash
composer install
```

### 3. 运行安装向导

```bash
# 启动 PHP 内置服务器
php -S localhost:8080

# 浏览器访问安装向导
open http://localhost:8080/install.php
```

安装向导将引导你完成:
- ✅ 环境检测
- ✅ 数据库配置
- ✅ 管理员账号创建
- ✅ 自动生成配置文件

### 4. 启动 WebSocket 服务

```bash
# 前台运行（调试模式）
php server.php start

# 后台守护进程
php server.php start -d

# 停止服务
php server.php stop

# 重启服务
php server.php restart
```

### 5. 配置服务

访问后台管理 `http://localhost:8080/admin.php`，配置以下服务：

#### 语音服务配置

| 服务商 | 配置项 |
|--------|--------|
| 阿里云 NLS | App Key, Access Key ID, Access Key Secret |
| 火山引擎 | App ID, Access Token |
| OpenAI Whisper | API Key |

#### AI 对话配置

| 模型 | 配置项 |
|------|--------|
| DeepSeek | API Key, 模型名称, 系统提示词 |
| ChatGPT | API Key, 模型名称 |

## 📁 项目结构

```
digital-human/
├── index.php          # 前端入口（含 Live2D 和聊天界面）
├── admin.php          # 后台管理
├── api.php            # API 接口
├── install.php        # 安装向导
├── server.php         # WebSocket 服务器
├── config.php         # 配置文件（安装后生成）
├── composer.json      # PHP 依赖
├── assets/
│   ├── css/
│   │   ├── style.css      # 前端样式
│   │   └── admin.css      # 后台样式
│   └── live2d/
│       └── default/       # Live2D 模型目录
│           └── model.json
├── database/
│   └── schema.sql     # 数据库结构
├── src/
│   └── Services/
│       ├── AudioService.php     # 语音服务
│       ├── DeepSeekService.php  # AI 对话服务
│       └── SettingsService.php  # 配置管理
└── storage/
    ├── audio/         # 音频文件存储
    └── logs/          # 日志目录
```

## 🎨 界面预览

### 前台聊天界面
- 深色主题现代 UI 设计
- Live2D 数字人形象展示
- 支持语音和文字输入
- 实时字幕显示

### 后台管理界面
- 语音服务配置（ASR/TTS）
- AI 模型配置
- 数字人形象配置
- WebSocket 服务管理

## 🔧 CDN 资源

本项目使用可靠的国际 CDN：

| 资源 | CDN |
|------|-----|
| Font Awesome 6.5 | cdnjs.cloudflare.com |
| Pixi.js 7.x | staticfile.org (七牛云) |
| Live2D Cubism Core | cubism.live2d.com |
| pixi-live2d-display | cdn.jsdelivr.net |

## 📖 API 接口

### WebSocket 消息格式

**发送文本消息：**
```json
{
    "type": "text",
    "text": "你好"
}
```

**发送语音数据：**
直接发送 ArrayBuffer 二进制数据

**服务端响应：**
```json
{
    "type": "audio_reply",
    "text": "AI 回复内容",
    "audio_url": "/storage/audio/xxx.mp3"
}
```

### REST API

```
POST /api.php?action=settings  # 获取/更新设置
POST /api.php?action=test      # 测试连接
```

## 🐛 常见问题

### Q: WebSocket 连接失败？
A: 确保已启动 WebSocket 服务 `php server.php start`，检查防火墙是否开放 8282 端口。

### Q: 语音识别无反应？
A: 检查后台语音服务配置是否正确，确保浏览器已授权麦克风权限。

### Q: Live2D 模型不显示？
A: 将 Live2D 模型文件放入 `assets/live2d/default/` 目录，确保包含 `model.json` 文件。

## 📄 License

MIT License

## 🙏 致谢

- [Workerman](https://www.workerman.net/) - 高性能 PHP Socket 框架
- [pixi-live2d-display](https://github.com/guansss/pixi-live2d-display) - Live2D Web 渲染库
- [Font Awesome](https://fontawesome.com/) - 图标库
