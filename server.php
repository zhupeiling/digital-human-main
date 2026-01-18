<?php
/**
 * 数字人 SaaS 系统 - WebSocket 服务器
 * 
 * 使用方法:
 *   php server.php start       前台启动
 *   php server.php start -d    后台启动
 *   php server.php stop        停止服务
 *   php server.php status      查看状态
 *   php server.php restart     重启服务
 */

require_once __DIR__ . '/vendor/autoload.php';

use Workerman\Worker;
use Workerman\Connection\TcpConnection;

define('ROOT_PATH', __DIR__);

// 检查配置
if (!file_exists(ROOT_PATH . '/config.php')) {
    echo "[ERROR] 系统未安装，请先运行安装向导\n";
    exit(1);
}

$config = require ROOT_PATH . '/config.php';

// 自动加载应用类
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

// 获取WebSocket配置
$settingsService = new SettingsService();
$wsHost = $settingsService->get('ws_host', '0.0.0.0');
$wsPort = $settingsService->get('ws_port', '8282');
$workerCount = (int)$settingsService->get('ws_worker_count', '4');

// 创建WebSocket服务
$wsWorker = new Worker("websocket://{$wsHost}:{$wsPort}");
$wsWorker->count = $workerCount;
$wsWorker->name = 'DigitalHumanWS';

// 存储客户端会话数据
$sessions = [];

/**
 * 客户端连接
 */
$wsWorker->onConnect = function (TcpConnection $connection) use (&$sessions) {
    $connection->id = uniqid('client_');
    $sessions[$connection->id] = [
        'history' => [],
        'connected_at' => time()
    ];
    
    echo "[+] 客户端连接: {$connection->id}\n";
    
    // 发送欢迎消息
    $connection->send(json_encode([
        'type' => 'connected',
        'client_id' => $connection->id,
        'message' => '连接成功'
    ]));
};

/**
 * 收到消息
 */
$wsWorker->onMessage = function (TcpConnection $connection, $data) use (&$sessions) {
    global $settingsService;
    
    $clientId = $connection->id;
    
    // 确保 session 存在
    if (!isset($sessions[$clientId])) {
        $sessions[$clientId] = ['history' => [], 'connected_at' => time()];
    }
    
    // 检查是否是二进制数据（音频）
    if (!isValidJson($data)) {
        // 处理音频数据
        handleAudioMessage($connection, $data, $sessions[$clientId]);
        return;
    }
    
    // JSON 消息
    $message = json_decode($data, true);
    
    if (!$message || !isset($message['type'])) {
        sendError($connection, '无效的消息格式');
        return;
    }
    
    switch ($message['type']) {
        case 'text':
            // 文本消息
            handleTextMessage($connection, $message, $sessions[$clientId]);
            break;
            
        case 'audio':
            // Base64 编码的音频
            if (!empty($message['data'])) {
                $audioData = base64_decode($message['data']);
                handleAudioMessage($connection, $audioData, $sessions[$clientId], $message['format'] ?? 'wav');
            }
            break;
            
        case 'ping':
            // 心跳
            $connection->send(json_encode(['type' => 'pong', 'time' => time()]));
            break;
            
        case 'history':
            // 设置对话历史
            if (isset($message['history'])) {
                $sessions[$clientId]['history'] = $message['history'];
            }
            break;
            
        case 'clear':
            // 清除对话历史
            $sessions[$clientId]['history'] = [];
            $connection->send(json_encode(['type' => 'cleared', 'message' => '对话已清除']));
            break;
            
        default:
            sendError($connection, '未知的消息类型: ' . $message['type']);
    }
};

/**
 * 连接断开
 */
$wsWorker->onClose = function (TcpConnection $connection) use (&$sessions) {
    echo "[-] 客户端断开: {$connection->id}\n";
    unset($sessions[$connection->id]);
};

/**
 * 处理文本消息
 */
function handleTextMessage(TcpConnection $connection, array $message, array &$session) {
    $text = trim($message['text'] ?? '');
    
    if (empty($text)) {
        sendError($connection, '消息内容不能为空');
        return;
    }
    
    try {
        // 发送处理中状态
        $connection->send(json_encode([
            'type' => 'processing',
            'stage' => 'llm',
            'message' => '正在思考...'
        ]));
        
        // 初始化服务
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
        
        // 获取对话历史
        $history = $session['history'] ?? [];
        
        // 构建消息数组
        $messages = $history;
        $messages[] = ['role' => 'user', 'content' => $text];
        
        // 调用 LLM
        $llmResult = $llmService->chat($messages);
        
        $replyText = $llmResult['content'];
        
        // 更新对话历史
        $session['history'][] = ['role' => 'user', 'content' => $text];
        $session['history'][] = ['role' => 'assistant', 'content' => $replyText];
        
        // 保持历史长度
        if (count($session['history']) > 20) {
            $session['history'] = array_slice($session['history'], -20);
        }
        
        // 发送 TTS 处理状态
        $connection->send(json_encode([
            'type' => 'processing',
            'stage' => 'tts',
            'message' => '正在合成语音...',
            'reply_text' => $replyText
        ]));
        
        // 语音合成
        $voiceConfig = $settingsService->getByGroup('voice');
        $audioService = new AudioService(ROOT_PATH . '/storage/audio');
        $audioService->setConfig($voiceConfig);
        
        $ttsResult = $audioService->textToSpeech($replyText);
        
        // 发送完整回复
        $response = [
            'type' => 'reply',
            'user_text' => $text,
            'reply_text' => $replyText,
            'audio_url' => $ttsResult['url'] ?? null,
            'audio_data' => null,
            'usage' => $llmResult['usage'] ?? null
        ];
        
        // 如果有音频，读取并以 Base64 发送
        if (isset($ttsResult['path']) && file_exists($ttsResult['path'])) {
            $audioContent = file_get_contents($ttsResult['path']);
            $response['audio_data'] = base64_encode($audioContent);
            $response['audio_format'] = $ttsResult['format'] ?? 'mp3';
        }
        
        $connection->send(json_encode($response));
        
    } catch (Exception $e) {
        sendError($connection, '处理失败: ' . $e->getMessage());
    }
}

/**
 * 处理音频消息
 */
function handleAudioMessage(TcpConnection $connection, string $audioData, array &$session, string $format = 'wav') {
    try {
        // 发送处理中状态
        $connection->send(json_encode([
            'type' => 'processing',
            'stage' => 'asr',
            'message' => '正在识别语音...'
        ]));
        
        // 自动检测音频格式
        $detectedFormat = detectAudioFormat($audioData);
        if ($detectedFormat) {
            $format = $detectedFormat;
        }
        
        // 初始化服务
        $settingsService = new SettingsService();
        $voiceConfig = $settingsService->getByGroup('voice');
        
        $audioService = new AudioService(ROOT_PATH . '/storage/audio');
        $audioService->setConfig($voiceConfig);
        
        // 保存音频为临时文件
        $tempFile = sys_get_temp_dir() . '/asr_' . uniqid() . '.' . $format;
        file_put_contents($tempFile, $audioData);
        
        echo "[ASR] 收到音频: " . strlen($audioData) . " 字节, 格式: {$format}\n";
        
        // 语音识别
        $userText = $audioService->speechToText($tempFile);
        
        // 清理临时文件
        @unlink($tempFile);
        
        if (empty(trim($userText))) {
            $connection->send(json_encode([
                'type' => 'error',
                'message' => '未识别到语音内容，请重新录音'
            ]));
            return;
        }
        
        echo "[ASR] 识别结果: {$userText}\n";
        
        // 发送识别结果
        $connection->send(json_encode([
            'type' => 'asr_result',
            'text' => $userText
        ]));
        
        // 继续处理文本消息
        handleTextMessage($connection, ['text' => $userText], $session);
        
    } catch (Exception $e) {
        echo "[ASR] 错误: " . $e->getMessage() . "\n";
        sendError($connection, '语音识别失败: ' . $e->getMessage());
    }
}

/**
 * 检测音频格式
 */
function detectAudioFormat(string $data): ?string {
    if (strlen($data) < 12) {
        return null;
    }
    
    // WAV: RIFF....WAVE
    if (substr($data, 0, 4) === 'RIFF' && substr($data, 8, 4) === 'WAVE') {
        return 'wav';
    }
    
    // MP3: ID3 or 0xFF 0xFB/0xFA/0xF3/0xF2
    if (substr($data, 0, 3) === 'ID3' || 
        (ord($data[0]) === 0xFF && (ord($data[1]) & 0xE0) === 0xE0)) {
        return 'mp3';
    }
    
    // OGG/Opus: OggS
    if (substr($data, 0, 4) === 'OggS') {
        return 'opus';
    }
    
    // WebM: 0x1A 0x45 0xDF 0xA3 (EBML header)
    if (ord($data[0]) === 0x1A && ord($data[1]) === 0x45 && ord($data[2]) === 0xDF && ord($data[3]) === 0xA3) {
        return 'webm';
    }
    
    return null;
}

/**
 * 发送错误消息
 */
function sendError(TcpConnection $connection, string $message) {
    $connection->send(json_encode([
        'type' => 'error',
        'message' => $message
    ]));
}

/**
 * 检查是否是有效的 JSON
 */
function isValidJson($string) {
    if (!is_string($string)) {
        return false;
    }
    json_decode($string);
    return json_last_error() === JSON_ERROR_NONE;
}

// 启动服务
echo "🤖 数字人 WebSocket 服务器\n";
echo "📡 监听地址: ws://{$wsHost}:{$wsPort}\n";
echo "👷 工作进程: {$workerCount}\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";

Worker::runAll();
