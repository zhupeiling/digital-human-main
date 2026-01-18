<?php
/**
 * 数字人 SaaS 系统 - 管理后台
 */

session_start();
define('ROOT_PATH', __DIR__);

// 检查是否已安装
if (!file_exists(ROOT_PATH . '/config.php')) {
    header('Location: install.php');
    exit;
}

$config = require ROOT_PATH . '/config.php';

// 简单的登录检查 (生产环境应加强)
$isLoggedIn = isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;

// 处理登录
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'login') {
        $username = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';
        
        // 连接数据库验证
        $db = new mysqli(
            $config['database']['host'],
            $config['database']['username'],
            $config['database']['password'],
            $config['database']['dbname'],
            $config['database']['port'] ?? 3306
        );
        
        if (!$db->connect_error) {
            $stmt = $db->prepare("SELECT id, password FROM admins WHERE username = ? AND status = 1");
            $stmt->bind_param('s', $username);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($row = $result->fetch_assoc()) {
                if (password_verify($password, $row['password'])) {
                    $_SESSION['admin_logged_in'] = true;
                    $_SESSION['admin_id'] = $row['id'];
                    $_SESSION['admin_username'] = $username;
                    $isLoggedIn = true;
                }
            }
            $db->close();
        }
        
        if (!$isLoggedIn) {
            $loginError = '用户名或密码错误';
        }
    }
    
    if ($_POST['action'] === 'logout') {
        session_destroy();
        header('Location: admin.php');
        exit;
    }
}

// 未登录显示登录页
if (!$isLoggedIn):
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>管理员登录 - 数字人系统</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="assets/css/admin.css">
</head>
<body class="login-page">
    <div class="login-box">
        <div class="login-icon"><i class="fa-solid fa-shield-halved"></i></div>
        <h1>管理员登录</h1>
        <p class="login-desc">登录以管理您的数字人系统</p>
        <?php if (!empty($loginError)): ?>
            <div class="alert alert-error"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($loginError) ?></div>
        <?php endif; ?>
        <form method="post">
            <input type="hidden" name="action" value="login">
            <div class="form-group">
                <label>用户名</label>
                <input type="text" name="username" required autofocus>
            </div>
            <div class="form-group">
                <label>密码</label>
                <input type="password" name="password" required>
            </div>
            <button type="submit" class="btn btn-primary">登 录</button>
        </form>
        <p class="back-link"><a href="index.php">← 返回前台</a></p>
    </div>
</body>
</html>
<?php
exit;
endif;

// ==================== 已登录，显示后台 ====================

// 加载设置服务
require_once ROOT_PATH . '/src/Services/SettingsService.php';
require_once ROOT_PATH . '/src/Services/AudioService.php';

use App\Services\SettingsService;
use App\Services\AudioService;

$settingsService = new SettingsService();
$message = '';
$messageType = '';

// 处理表单提交
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'save_settings') {
        try {
            foreach ($_POST as $key => $value) {
                if ($key !== 'action' && !str_starts_with($key, '_')) {
                    $settingsService->set($key, $value);
                }
            }
            $message = '设置保存成功';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = '保存失败: ' . $e->getMessage();
            $messageType = 'error';
        }
    }
    
    if (isset($_POST['action']) && $_POST['action'] === 'test_voice') {
        try {
            // 先保存当前设置
            foreach ($_POST as $key => $value) {
                if ($key !== 'action' && !str_starts_with($key, '_')) {
                    $settingsService->set($key, $value);
                }
            }
            
            $voiceConfig = $settingsService->getByGroup('voice');
            $audioService = new AudioService(ROOT_PATH . '/storage/audio');
            $audioService->setConfig($voiceConfig);
            
            $result = $audioService->testConnection();
            
            if ($result['success']) {
                $message = '语音测试成功！';
                $messageType = 'success';
                $testAudioUrl = $result['audio_url'] ?? '';
            } else {
                $message = '测试失败: ' . $result['message'];
                $messageType = 'error';
            }
        } catch (Exception $e) {
            $message = '测试失败: ' . $e->getMessage();
            $messageType = 'error';
        }
    }
}

// 获取所有设置
$allSettings = $settingsService->getAllGrouped();

// 当前标签页
$activeTab = $_GET['tab'] ?? 'voice';
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>管理后台 - 数字人系统</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="assets/css/admin.css">
</head>
<body>
    <div class="admin-container">
        <!-- 侧边栏 -->
        <aside class="sidebar">
            <div class="sidebar-header">
                <div class="logo-icon"><i class="fa-solid fa-robot"></i></div>
                <h2>数字人管理</h2>
                <span class="admin-user"><i class="fa-solid fa-user"></i> <?= htmlspecialchars($_SESSION['admin_username']) ?></span>
            </div>
            
            <nav class="sidebar-nav">
                <a href="?tab=voice" class="nav-item <?= $activeTab === 'voice' ? 'active' : '' ?>">
                    <i class="fa-solid fa-microphone"></i> 语音服务
                </a>
                <a href="?tab=llm" class="nav-item <?= $activeTab === 'llm' ? 'active' : '' ?>">
                    <i class="fa-solid fa-brain"></i> LLM 模型
                </a>
                <a href="?tab=avatar" class="nav-item <?= $activeTab === 'avatar' ? 'active' : '' ?>">
                    <i class="fa-solid fa-user-astronaut"></i> 数字人形象
                </a>
                <a href="?tab=websocket" class="nav-item <?= $activeTab === 'websocket' ? 'active' : '' ?>">
                    <i class="fa-solid fa-plug"></i> WebSocket
                </a>
                <a href="?tab=general" class="nav-item <?= $activeTab === 'general' ? 'active' : '' ?>">
                    <i class="fa-solid fa-sliders"></i> 通用设置
                </a>
            </nav>
            
            <div class="sidebar-footer">
                <a href="index.php" class="nav-item"><i class="fa-solid fa-house"></i> 返回前台</a>
                <form method="post" style="margin:0;">
                    <input type="hidden" name="action" value="logout">
                    <button type="submit" class="nav-item logout-btn"><i class="fa-solid fa-right-from-bracket"></i> 退出登录</button>
                </form>
            </div>
        </aside>
        
        <!-- 主内容 -->
        <main class="main-content">
            <?php if ($message): ?>
                <div class="alert alert-<?= $messageType ?>"><?= $message ?></div>
            <?php endif; ?>
            
            <?php if (!empty($testAudioUrl)): ?>
                <div class="test-audio-box">
                    <p>🔊 测试音频:</p>
                    <audio controls autoplay src="<?= htmlspecialchars($testAudioUrl) ?>"></audio>
                </div>
            <?php endif; ?>
            
            <form method="post" class="settings-form">
                
                <!-- 语音服务设置 -->
                <?php if ($activeTab === 'voice'): ?>
                <div class="panel">
                    <div class="panel-header">
                        <h2><i class="fa-solid fa-microphone" style="color:#6366f1;"></i> 语音服务设置</h2>
                        <p>配置语音识别 (ASR) 和语音合成 (TTS) 服务</p>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">语音服务商 <span class="required">*</span></label>
                        <select name="voice_provider" id="voiceProvider" class="form-select" onchange="toggleProviderConfig()">
                            <option value="aliyun" <?= ($allSettings['voice']['items'][0]['key_value'] ?? '') === 'aliyun' ? 'selected' : '' ?>>阿里云 (Aliyun NLS)</option>
                            <option value="volcengine" <?= ($allSettings['voice']['items'][0]['key_value'] ?? '') === 'volcengine' ? 'selected' : '' ?>>火山引擎 (Volcengine)</option>
                            <option value="openai" <?= ($allSettings['voice']['items'][0]['key_value'] ?? '') === 'openai' ? 'selected' : '' ?>>OpenAI (Whisper/TTS)</option>
                        </select>
                    </div>
                    
                    <!-- 阿里云配置 -->
                    <div id="aliyunConfig" class="provider-config">
                        <h3>阿里云 NLS 配置</h3>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">AccessKey ID <span class="required">*</span></label>
                                <input type="text" name="aliyun_access_key_id" class="form-input" 
                                       value="<?= htmlspecialchars($settingsService->get('aliyun_access_key_id', '')) ?>"
                                       placeholder="请输入 AccessKey ID">
                                <p class="form-hint">在阿里云控制台 → AccessKey 管理中获取</p>
                            </div>
                            <div class="form-group">
                                <label class="form-label">AccessKey Secret <span class="required">*</span></label>
                                <input type="password" name="aliyun_access_key_secret" class="form-input"
                                       value="<?= htmlspecialchars($settingsService->get('aliyun_access_key_secret', '')) ?>"
                                       placeholder="请输入 AccessKey Secret">
                                <p class="form-hint">请妥善保管，不要泄露</p>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">AppKey (项目Key) <span class="required">*</span></label>
                            <input type="text" name="aliyun_app_key" class="form-input"
                                   value="<?= htmlspecialchars($settingsService->get('aliyun_app_key', '')) ?>"
                                   placeholder="请输入 NLS 项目 AppKey">
                            <p class="form-hint">在智能语音交互控制台创建项目后获取</p>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">TTS 发音人</label>
                                <input type="text" name="aliyun_tts_voice" class="form-input"
                                       value="<?= htmlspecialchars($settingsService->get('aliyun_tts_voice', 'zhiyan_emo')) ?>"
                                       placeholder="如: zhiyan_emo">
                                <p class="form-hint">情感发音人: zhiyan_emo(知燕), zhitian_emo(知甜), zhimi_emo(知蜜) 
                                    <a href="https://help.aliyun.com/document_detail/84435.html" target="_blank">查看全部</a>
                                </p>
                            </div>
                            <div class="form-group">
                                <label class="form-label">音频格式</label>
                                <select name="aliyun_tts_format" class="form-select">
                                    <?php $fmt = $settingsService->get('aliyun_tts_format', 'mp3'); ?>
                                    <option value="mp3" <?= $fmt === 'mp3' ? 'selected' : '' ?>>MP3</option>
                                    <option value="wav" <?= $fmt === 'wav' ? 'selected' : '' ?>>WAV</option>
                                    <option value="pcm" <?= $fmt === 'pcm' ? 'selected' : '' ?>>PCM</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">采样率</label>
                                <select name="aliyun_tts_sample_rate" class="form-select">
                                    <?php $sr = $settingsService->get('aliyun_tts_sample_rate', '16000'); ?>
                                    <option value="8000" <?= $sr === '8000' ? 'selected' : '' ?>>8000 Hz</option>
                                    <option value="16000" <?= $sr === '16000' ? 'selected' : '' ?>>16000 Hz</option>
                                    <option value="24000" <?= $sr === '24000' ? 'selected' : '' ?>>24000 Hz</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">音量 (<span id="volumeVal"><?= $settingsService->get('aliyun_tts_volume', '50') ?></span>)</label>
                                <input type="range" name="aliyun_tts_volume" class="form-range" min="0" max="100"
                                       value="<?= htmlspecialchars($settingsService->get('aliyun_tts_volume', '50')) ?>"
                                       oninput="document.getElementById('volumeVal').textContent=this.value">
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">语速 (<span id="speechVal"><?= $settingsService->get('aliyun_tts_speech_rate', '0') ?></span>)</label>
                                <input type="range" name="aliyun_tts_speech_rate" class="form-range" min="-500" max="500"
                                       value="<?= htmlspecialchars($settingsService->get('aliyun_tts_speech_rate', '0')) ?>"
                                       oninput="document.getElementById('speechVal').textContent=this.value">
                                <p class="form-hint">正值加快，负值减慢</p>
                            </div>
                            <div class="form-group">
                                <label class="form-label">语调 (<span id="pitchVal"><?= $settingsService->get('aliyun_tts_pitch_rate', '0') ?></span>)</label>
                                <input type="range" name="aliyun_tts_pitch_rate" class="form-range" min="-500" max="500"
                                       value="<?= htmlspecialchars($settingsService->get('aliyun_tts_pitch_rate', '0')) ?>"
                                       oninput="document.getElementById('pitchVal').textContent=this.value">
                                <p class="form-hint">正值升高，负值降低</p>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">NLS WebSocket 端点</label>
                            <input type="text" name="aliyun_nls_endpoint" class="form-input"
                                   value="<?= htmlspecialchars($settingsService->get('aliyun_nls_endpoint', 'wss://nls-gateway-cn-shanghai.aliyuncs.com/ws/v1')) ?>">
                            <p class="form-hint">一般无需修改</p>
                        </div>
                    </div>
                    
                    <!-- 火山引擎配置 -->
                    <div id="volcengineConfig" class="provider-config" style="display:none;">
                        <h3>火山引擎配置</h3>
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Access Key <span class="required">*</span></label>
                                <input type="text" name="volcengine_access_key" class="form-input"
                                       value="<?= htmlspecialchars($settingsService->get('volcengine_access_key', '')) ?>">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Secret Key <span class="required">*</span></label>
                                <input type="password" name="volcengine_secret_key" class="form-input"
                                       value="<?= htmlspecialchars($settingsService->get('volcengine_secret_key', '')) ?>">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">App ID <span class="required">*</span></label>
                                <input type="text" name="volcengine_app_id" class="form-input"
                                       value="<?= htmlspecialchars($settingsService->get('volcengine_app_id', '')) ?>">
                            </div>
                            <div class="form-group">
                                <label class="form-label">TTS 发音人</label>
                                <input type="text" name="volcengine_tts_voice" class="form-input"
                                       value="<?= htmlspecialchars($settingsService->get('volcengine_tts_voice', 'zh_female_shuangkuaisisi_moon_bigtts')) ?>">
                            </div>
                        </div>
                    </div>
                    
                    <!-- OpenAI 配置 -->
                    <div id="openaiConfig" class="provider-config" style="display:none;">
                        <h3>OpenAI 配置</h3>
                        <div class="form-group">
                            <label class="form-label">API Key <span class="required">*</span></label>
                            <input type="password" name="openai_api_key" class="form-input"
                                   value="<?= htmlspecialchars($settingsService->get('openai_api_key', '')) ?>"
                                   placeholder="sk-...">
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">TTS 模型</label>
                                <select name="openai_tts_model" class="form-select">
                                    <?php $m = $settingsService->get('openai_tts_model', 'tts-1'); ?>
                                    <option value="tts-1" <?= $m === 'tts-1' ? 'selected' : '' ?>>tts-1 (标准)</option>
                                    <option value="tts-1-hd" <?= $m === 'tts-1-hd' ? 'selected' : '' ?>>tts-1-hd (高清)</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">TTS 声音</label>
                                <select name="openai_tts_voice" class="form-select">
                                    <?php $v = $settingsService->get('openai_tts_voice', 'alloy'); ?>
                                    <option value="alloy" <?= $v === 'alloy' ? 'selected' : '' ?>>Alloy</option>
                                    <option value="echo" <?= $v === 'echo' ? 'selected' : '' ?>>Echo</option>
                                    <option value="fable" <?= $v === 'fable' ? 'selected' : '' ?>>Fable</option>
                                    <option value="onyx" <?= $v === 'onyx' ? 'selected' : '' ?>>Onyx</option>
                                    <option value="nova" <?= $v === 'nova' ? 'selected' : '' ?>>Nova</option>
                                    <option value="shimmer" <?= $v === 'shimmer' ? 'selected' : '' ?>>Shimmer</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" name="action" value="test_voice" class="btn btn-secondary">
                            🔊 测试语音合成
                        </button>
                        <button type="submit" name="action" value="save_settings" class="btn btn-primary">
                            <i class="fa-solid fa-floppy-disk"></i> 保存设置
                        </button>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- LLM 设置 -->
                <?php if ($activeTab === 'llm'): ?>
                <div class="panel">
                    <div class="panel-header">
                        <h2><i class="fa-solid fa-brain" style="color:#8b5cf6;"></i> LLM 大语言模型</h2>
                        <p>配置 AI 对话模型</p>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">LLM 服务商</label>
                        <select name="llm_provider" class="form-select">
                            <?php $p = $settingsService->get('llm_provider', 'deepseek'); ?>
                            <option value="deepseek" <?= $p === 'deepseek' ? 'selected' : '' ?>>DeepSeek</option>
                            <option value="openai" <?= $p === 'openai' ? 'selected' : '' ?>>OpenAI GPT</option>
                            <option value="zhipu" <?= $p === 'zhipu' ? 'selected' : '' ?>>智谱 AI (GLM)</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">DeepSeek API Key <span class="required">*</span></label>
                        <input type="password" name="deepseek_api_key" class="form-input"
                               value="<?= htmlspecialchars($settingsService->get('deepseek_api_key', '')) ?>">
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">模型</label>
                            <input type="text" name="deepseek_model" class="form-input"
                                   value="<?= htmlspecialchars($settingsService->get('deepseek_model', 'deepseek-chat')) ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">API 地址</label>
                            <input type="text" name="deepseek_base_url" class="form-input"
                                   value="<?= htmlspecialchars($settingsService->get('deepseek_base_url', 'https://api.deepseek.com')) ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">系统提示词</label>
                        <textarea name="llm_system_prompt" class="form-textarea" rows="4"><?= htmlspecialchars($settingsService->get('llm_system_prompt', '你是一个友好、专业的AI数字人助理。请用简洁、自然的语言回答用户的问题。')) ?></textarea>
                        <p class="form-hint">用于定义 AI 助手的角色、性格和回复风格</p>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">最大 Token 数</label>
                            <input type="number" name="llm_max_tokens" class="form-input" min="100" max="8192"
                                   value="<?= htmlspecialchars($settingsService->get('llm_max_tokens', '2048')) ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">温度参数 (<span id="tempVal"><?= $settingsService->get('llm_temperature', '0.7') ?></span>)</label>
                            <input type="range" name="llm_temperature" class="form-range" min="0" max="2" step="0.1"
                                   value="<?= htmlspecialchars($settingsService->get('llm_temperature', '0.7')) ?>"
                                   oninput="document.getElementById('tempVal').textContent=this.value">
                            <p class="form-hint">控制回复的随机性，值越高越随机</p>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" name="action" value="save_settings" class="btn btn-primary">
                            <i class="fa-solid fa-floppy-disk"></i> 保存设置
                        </button>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- 数字人形象 -->
                <?php if ($activeTab === 'avatar'): ?>
                <div class="panel">
                    <div class="panel-header">
                        <h2><i class="fa-solid fa-user-astronaut" style="color:#6366f1;"></i> 数字人形象</h2>
                        <p>配置 Live2D 模型和动画</p>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Live2D 模型路径</label>
                        <input type="text" name="avatar_model_url" class="form-input"
                               value="<?= htmlspecialchars($settingsService->get('avatar_model_url', 'assets/live2d/default/model.json')) ?>">
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">缩放比例 (<span id="scaleVal"><?= $settingsService->get('avatar_scale', '1.0') ?></span>)</label>
                            <input type="range" name="avatar_scale" class="form-range" min="0.1" max="3" step="0.1"
                                   value="<?= htmlspecialchars($settingsService->get('avatar_scale', '1.0')) ?>"
                                   oninput="document.getElementById('scaleVal').textContent=this.value">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">X 轴位置</label>
                            <input type="number" name="avatar_position_x" class="form-input"
                                   value="<?= htmlspecialchars($settingsService->get('avatar_position_x', '0')) ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Y 轴位置</label>
                            <input type="number" name="avatar_position_y" class="form-input"
                                   value="<?= htmlspecialchars($settingsService->get('avatar_position_y', '0')) ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">待机动作</label>
                        <input type="text" name="avatar_idle_motion" class="form-input"
                               value="<?= htmlspecialchars($settingsService->get('avatar_idle_motion', 'idle')) ?>">
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" name="action" value="save_settings" class="btn btn-primary">
                            <i class="fa-solid fa-floppy-disk"></i> 保存设置
                        </button>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- WebSocket -->
                <?php if ($activeTab === 'websocket'): ?>
                <div class="panel">
                    <div class="panel-header">
                        <h2><i class="fa-solid fa-bolt" style="color:#6366f1;"></i> WebSocket 服务</h2>
                        <p>配置实时通信服务</p>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">监听地址</label>
                            <input type="text" name="ws_host" class="form-input"
                                   value="<?= htmlspecialchars($settingsService->get('ws_host', '0.0.0.0')) ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">监听端口</label>
                            <input type="number" name="ws_port" class="form-input"
                                   value="<?= htmlspecialchars($settingsService->get('ws_port', '8282')) ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Worker 进程数</label>
                        <input type="number" name="ws_worker_count" class="form-input" min="1" max="32"
                               value="<?= htmlspecialchars($settingsService->get('ws_worker_count', '4')) ?>">
                    </div>
                    
                    <div class="info-box">
                        <h4><i class="fa-solid fa-terminal" style="color:#6366f1;"></i> 启动命令</h4>
                        <code>php server.php start</code> - 前台启动<br>
                        <code>php server.php start -d</code> - 后台启动<br>
                        <code>php server.php stop</code> - 停止服务<br>
                        <code>php server.php status</code> - 查看状态
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" name="action" value="save_settings" class="btn btn-primary">
                            <i class="fa-solid fa-floppy-disk"></i> 保存设置
                        </button>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- 通用设置 -->
                <?php if ($activeTab === 'general'): ?>
                <div class="panel">
                    <div class="panel-header">
                        <h2><i class="fa-solid fa-sliders" style="color:#8b5cf6;"></i> 通用设置</h2>
                        <p>系统基础配置</p>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">站点名称</label>
                        <input type="text" name="site_name" class="form-input"
                               value="<?= htmlspecialchars($settingsService->get('site_name', '数字人 AI 助理')) ?>">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">站点 Logo</label>
                        <input type="text" name="site_logo" class="form-input"
                               value="<?= htmlspecialchars($settingsService->get('site_logo', 'assets/images/logo.png')) ?>">
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">音频缓存目录</label>
                            <input type="text" name="audio_cache_dir" class="form-input"
                                   value="<?= htmlspecialchars($settingsService->get('audio_cache_dir', 'storage/audio')) ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">缓存保留时间(秒)</label>
                            <input type="number" name="audio_cache_ttl" class="form-input"
                                   value="<?= htmlspecialchars($settingsService->get('audio_cache_ttl', '3600')) ?>">
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" name="action" value="save_settings" class="btn btn-primary">
                            <i class="fa-solid fa-floppy-disk"></i> 保存设置
                        </button>
                    </div>
                </div>
                <?php endif; ?>
            </form>
        </main>
    </div>
    
    <script>
        function toggleProviderConfig() {
            const provider = document.getElementById('voiceProvider').value;
            document.getElementById('aliyunConfig').style.display = provider === 'aliyun' ? 'block' : 'none';
            document.getElementById('volcengineConfig').style.display = provider === 'volcengine' ? 'block' : 'none';
            document.getElementById('openaiConfig').style.display = provider === 'openai' ? 'block' : 'none';
        }
        
        // 初始化
        document.addEventListener('DOMContentLoaded', toggleProviderConfig);
    </script>
</body>
</html>
