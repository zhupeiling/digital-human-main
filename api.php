<?php
/**
 * 数字人 SaaS 系统 - API 入口
 * 处理所有 REST API 请求
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
session_start(); 

// CORS 预检
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

define('ROOT_PATH', __DIR__);

// 检查配置
if (!file_exists(ROOT_PATH . '/config.php')) {
    http_response_code(503);
    echo json_encode(['error' => true, 'message' => '系统未安装']);
    exit;
}

$config = require ROOT_PATH . '/config.php';

// 【新增】连接数据库 (AuthService 和 记录保存都需要)
try {
    $dbConf = $config['database']; // 假设 config.php 里有 database 数组
    $dsn = "mysql:host={$dbConf['host']};dbname={$dbConf['database']};charset=utf8mb4";
    $pdo = new PDO($dsn, $dbConf['username'], $dbConf['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => true, 'message' => '数据库连接失败']);
    exit;
}

// 自动加载
spl_autoload_register(function ($class) {
    $prefix = 'App\\';
    $baseDir = ROOT_PATH . '/src/';
    
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }
    
    $relativeClass = substr($class, $len);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';
    
    if (file_exists($file)) {
        require $file;
    }
});

use App\Services\SettingsService;
use App\Services\AudioService;
use App\Services\DeepSeekService;
use App\Services\AuthService; // 【新增】引用 AuthService

// 解析路由
$requestUri = $_SERVER['REQUEST_URI'];
$path = parse_url($requestUri, PHP_URL_PATH);
$path = str_replace('/api.php', '', $path);
$path = trim($path, '/');

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true) ?? [];

// 响应辅助函数
function jsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function errorResponse($message, $statusCode = 400) {
    jsonResponse(['error' => true, 'message' => $message], $statusCode);
}

// 【新增】辅助函数：保存对话记录到数据库
function saveConversationLog($pdo, $userId, $sessionId, $role, $content, $tokens = 0) {
    try {
        $stmt = $pdo->prepare("INSERT INTO conversations (session_id, user_id, role, content, tokens_used) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$sessionId, $userId, $role, $content, $tokens]);
    } catch (Exception $e) {
        error_log("保存聊天记录失败: " . $e->getMessage());
        // 不中断主流程
    }
}


// 路由处理
try {
    // 初始化服务
    $settingsService = new SettingsService();
    // 【新增】初始化 Auth 服务
    $authService = new AuthService($pdo);

    // ==========================================
    // 【新增】 用户认证路由模块
    // ==========================================
    
    if ($path === 'auth/register' && $method === 'POST') {
        $username = $input['username'] ?? '';
        $password = $input['password'] ?? '';
        if (!$username || !$password) errorResponse('请输入用户名和密码');
        
        $result = $authService->register($username, $password);
        jsonResponse($result, $result['success'] ? 200 : 400);
    }

    if ($path === 'auth/login' && $method === 'POST') {
        $username = $input['username'] ?? '';
        $password = $input['password'] ?? '';
        
        $result = $authService->login($username, $password);
        jsonResponse($result, $result['success'] ? 200 : 401);
    }

    if ($path === 'auth/logout' && ($method === 'POST' || $method === 'GET')) {
        jsonResponse($authService->logout());
    }

    if ($path === 'auth/check' && $method === 'GET') {
        $user = $authService->getCurrentUser();
        jsonResponse(['is_logged_in' => !empty($user), 'user' => $user]);
    }
    // 获取系统设置
    if ($path === 'settings' && $method === 'GET') {
        $settingsService = new SettingsService();
        
        // 公开的客户端设置（不含敏感信息）
        $publicSettings = [
            'site_name' => $settingsService->get('site_name', '数字人 AI 助理'),
            'site_logo' => $settingsService->get('site_logo', ''),
            'avatar_model_url' => $settingsService->get('avatar_model_url', 'assets/live2d/default/model.json'),
            'avatar_scale' => (float)$settingsService->get('avatar_scale', '1.0'),
            'avatar_position_x' => (int)$settingsService->get('avatar_position_x', '0'),
            'avatar_position_y' => (int)$settingsService->get('avatar_position_y', '0'),
            'avatar_idle_motion' => $settingsService->get('avatar_idle_motion', 'idle'),
            'ws_port' => $settingsService->get('ws_port', '8282'),
        ];
        
        jsonResponse(['success' => true, 'data' => $publicSettings]);
    }
    
    // 语音识别 (ASR)
    if ($path === 'speech-to-text' && $method === 'POST') {
        // 检查是否有音频文件
        if (!isset($_FILES['audio']) && empty($input['audio'])) {
            errorResponse('请提供音频数据');
        }
        
        $settingsService = new SettingsService();
        $voiceConfig = $settingsService->getByGroup('voice');
        
        $audioService = new AudioService(ROOT_PATH . '/storage/audio');
        $audioService->setConfig($voiceConfig);
        
        // 处理上传的音频
        if (isset($_FILES['audio'])) {
            $tempFile = $_FILES['audio']['tmp_name'];
        } else {
            // Base64 编码的音频，保存为临时文件
            $audioData = base64_decode($input['audio']);
            $format = $input['format'] ?? 'wav';
            $tempFile = sys_get_temp_dir() . '/asr_' . uniqid() . '.' . $format;
            file_put_contents($tempFile, $audioData);
        }
        
        $result = $audioService->speechToText($tempFile);
        
        // 清理临时文件
        if (!isset($_FILES['audio']) && file_exists($tempFile)) {
            @unlink($tempFile);
        }
        
        jsonResponse([
            'success' => true,
            'text' => $result
        ]);
    }
    
    // 语音合成 (TTS)
    if ($path === 'text-to-speech' && $method === 'POST') {
        $text = $input['text'] ?? '';
        
        if (empty($text)) {
            errorResponse('请提供文本内容');
        }
        
        $settingsService = new SettingsService();
        $voiceConfig = $settingsService->getByGroup('voice');
        
        $audioService = new AudioService(ROOT_PATH . '/storage/audio');
        $audioService->setConfig($voiceConfig);
        
        $result = $audioService->textToSpeech($text);
        
        if ($result['success']) {
            // 返回音频 URL
            $baseUrl = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
            $audioUrl = $baseUrl . '/' . $result['file_path'];
            
            jsonResponse([
                'success' => true,
                'audio_url' => $audioUrl,
                'format' => $result['format'] ?? 'mp3',
                'text' => $text
            ]);
        } else {
            errorResponse($result['error'], 500);
        }
    }
    
    // 【修改】LLM 聊天 - 增加鉴权和入库
    if ($path === 'chat' && $method === 'POST') {
        // 1. 检查登录
        $currentUser = $authService->getCurrentUser();
        if (!$currentUser) {
            errorResponse('请先登录', 401);
        }

        $message = $input['message'] ?? '';
        $history = $input['history'] ?? [];
        $sessionId = $input['session_id'] ?? session_id(); // 如果前端没传 session_id，就用 PHP Session ID
        
        if (empty($message)) errorResponse('请提供消息内容');

        // 2. 配置 LLM(换成openai)
        $llmConfig = [
            'deepseek_api_key' => $settingsService->get('deepseek_api_key'),
            'deepseek_model' => $settingsService->get('deepseek_model', 'deepseek-chat'),
            'deepseek_base_url' => $settingsService->get('deepseek_base_url', 'https://api.deepseek.com'),
            'llm_system_prompt' => $settingsService->get('llm_system_prompt', '你是一个友好的AI助手'),
            'llm_max_tokens' => (int)$settingsService->get('llm_max_tokens', '2048'),
            'llm_temperature' => (float)$settingsService->get('llm_temperature', '0.7'),
        ];
        
        $llmService = new DeepSeekService();
        $llmService->setConfig($llmConfig);
        
        
        $settingsService = new SettingsService();
        
        $llmConfig = [
            'deepseek_api_key' => $settingsService->get('deepseek_api_key'),
            'deepseek_model' => $settingsService->get('deepseek_model', 'deepseek-chat'),
            'deepseek_base_url' => $settingsService->get('deepseek_base_url', 'https://api.deepseek.com'),
            'llm_system_prompt' => $settingsService->get('llm_system_prompt', '你是一个友好的AI助手'),
            'llm_max_tokens' => (int)$settingsService->get('llm_max_tokens', '2048'),
            'llm_temperature' => (float)$settingsService->get('llm_temperature', '0.7'),
        ];
        
        $llmService = new DeepSeekService();
        $llmService->setConfig($llmConfig);
        
        // 3. 调用 LLM
        $messages = $history;
        $messages[] = ['role' => 'user', 'content' => $message];
        
        $result = $llmService->chat($messages);

        // 4. 【新增】保存对话记录到数据库
        // 保存用户提问
        saveConversationLog($pdo, $currentUser['id'], $sessionId, 'user', $message, 0);
        // 保存 AI 回复
        saveConversationLog($pdo, $currentUser['id'], $sessionId, 'assistant', $result['content'], $result['tokens']['total_tokens'] ?? 0);
        // 5. 返回结果
        
        jsonResponse([
            'success' => true,
            'reply' => $result['content'],
            'usage' => $result['tokens'] ?? null
        ]);
    }
    
     
    // 完整对话流程：语音输入 → LLM → 语音输出 - 增加鉴权和入库
    if ($path === 'conversation' && $method === 'POST') {
        // 1. 检查登录
        $currentUser = $authService->getCurrentUser();
        if (!$currentUser) {
            errorResponse('请先登录', 401);
        }
        $sessionId = $input['session_id'] ?? session_id();

        
        // 初始化语音服务
        $voiceConfig = $settingsService->getByGroup('voice');
        $audioService = new AudioService(ROOT_PATH . '/storage/audio');
        $audioService->setConfig($voiceConfig);
        
        // 初始化 LLM 服务
        $llmConfig = [
            'deepseek_api_key' => $settingsService->get('deepseek_api_key'),
            'deepseek_model' => $settingsService->get('deepseek_model', 'deepseek-chat'),
            'deepseek_base_url' => $settingsService->get('deepseek_base_url', 'https://api.deepseek.com'),
            'llm_system_prompt' => $settingsService->get('llm_system_prompt', '你是一个友好的AI助手'),
            'llm_max_tokens' => (int)$settingsService->get('llm_max_tokens', '2048'),
            'llm_temperature' => (float)$settingsService->get('llm_temperature', '0.7'),
        ];
        $llmService = new DeepSeekService();
        $llmService->setConfig($llmConfig);
        
        // 处理输入
        $userText = $input['text'] ?? '';
        $history = $input['history'] ?? [];
        
        // 如果是音频输入，先进行 ASR
        if (isset($_FILES['audio']) || !empty($input['audio'])) {
            if (isset($_FILES['audio'])) {
                $tempFile = $_FILES['audio']['tmp_name'];
            } else {
                $audioData = base64_decode($input['audio']);
                $format = $input['audio_format'] ?? 'wav';
                $tempFile = sys_get_temp_dir() . '/asr_' . uniqid() . '.' . $format;
                file_put_contents($tempFile, $audioData);
            }
            
            $userText = $audioService->speechToText($tempFile);
            
            // 清理临时文件
            if (!isset($_FILES['audio']) && file_exists($tempFile)) {
                @unlink($tempFile);
            }
        }
        
        if (empty($userText)) {
            errorResponse('请提供文本或音频输入');
        }
        
        // 构建消息数组并调用 LLM
        $messages = $history;
        $messages[] = ['role' => 'user', 'content' => $userText];
        $llmResult = $llmService->chat($messages);
        
        $replyText = $llmResult['content'];

        // 【新增】保存对话记录 (在生成语音前保存，防止 TTS 失败导致记录丢失)
        saveConversationLog($pdo, $currentUser['id'], $sessionId, 'user', $userText, 0);
        saveConversationLog($pdo, $currentUser['id'], $sessionId, 'assistant', $replyText, $llmResult['tokens']['total_tokens'] ?? 0);
        
        // 生成语音回复
        $ttsResult = $audioService->textToSpeech($replyText);
        
        $baseUrl = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
        
        jsonResponse([
            'success' => true,
            'user_text' => $userText,
            'reply_text' => $replyText,
            'audio_url' => isset($ttsResult['url']) ? $ttsResult['url'] : null,
            'usage' => $llmResult['tokens'] ?? null
        ]);
    }
    
    // 测试语音服务
    if ($path === 'test/voice' && $method === 'POST') {
        $settingsService = new SettingsService();
        $voiceConfig = $settingsService->getByGroup('voice');
        
        $audioService = new AudioService(ROOT_PATH . '/storage/audio');
        $audioService->setConfig($voiceConfig);
        
        $result = $audioService->testConnection();
        
        if ($result['success']) {
            jsonResponse([
                'success' => true,
                'message' => '语音服务测试成功',
                'audio_url' => $result['audio_url'] ?? null
            ]);
        } else {
            errorResponse($result['message'], 500);
        }
    }
    
    // 测试 LLM 服务
    if ($path === 'test/llm' && $method === 'POST') {
        $settingsService = new SettingsService();
        
        $llmConfig = [
            'deepseek_api_key' => $settingsService->get('deepseek_api_key'),
            'deepseek_model' => $settingsService->get('deepseek_model', 'deepseek-chat'),
            'deepseek_base_url' => $settingsService->get('deepseek_base_url', 'https://api.deepseek.com'),
            'llm_system_prompt' => '你是一个友好的AI助手',
            'llm_max_tokens' => 100,
            'llm_temperature' => 0.7,
        ];
        
        $llmService = new DeepSeekService();
        $llmService->setConfig($llmConfig);
        $result = $llmService->chat([['role' => 'user', 'content' => '请用一句话介绍你自己']]);
        
        jsonResponse([
            'success' => true,
            'message' => 'LLM服务测试成功',
            'reply' => $result['content']
        ]);
    }
    
    // 健康检查
    if ($path === 'health' && $method === 'GET') {
        jsonResponse([
            'status' => 'ok',
            'time' => date('Y-m-d H:i:s'),
            'php_version' => PHP_VERSION
        ]);
    }
    
    // 未找到路由
    errorResponse('API 端点不存在: ' . $path, 404);
    
} catch (Exception $e) {
    error_log('API Error: ' . $e->getMessage());
    errorResponse('服务器内部错误: ' . $e->getMessage(), 500);
}
