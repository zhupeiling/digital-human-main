<?php

declare(strict_types=1);

namespace App\Services;

use Exception;
use RuntimeException;

/**
 * 音频服务类 - 语音识别(ASR)和语音合成(TTS)
 * 
 * 支持服务商：
 * - 阿里云 (Aliyun NLS)
 * - 火山引擎 (Volcengine)
 * - OpenAI (Whisper/TTS)
 */
class AudioService
{
    private array $config = [];
    private string $provider = 'aliyun';
    private string $cacheDir;
    
    // 阿里云配置
    private string $aliyunAccessKeyId = '';
    private string $aliyunAccessKeySecret = '';
    private string $aliyunAppKey = '';
    private string $aliyunTtsVoice = 'zhiyan_emo';
    private string $aliyunTtsFormat = 'mp3';
    private int $aliyunTtsSampleRate = 16000;
    private int $aliyunTtsVolume = 50;
    private int $aliyunTtsSpeechRate = 0;
    private int $aliyunTtsPitchRate = 0;
    private string $aliyunNlsEndpoint = 'wss://nls-gateway-cn-shanghai.aliyuncs.com/ws/v1';
    private string $aliyunTtsRestUrl = 'https://nls-gateway-cn-shanghai.aliyuncs.com/stream/v1/tts';
    
    // 火山引擎配置
    private string $volcengineAccessKey = '';
    private string $volcengineSecretKey = '';
    private string $volcengineAppId = '';
    private string $volcenineTtsVoice = 'zh_female_shuangkuaisisi_moon_bigtts';
    
    // OpenAI 配置
    private string $openaiApiKey = '';
    private string $openaiTtsModel = 'tts-1';
    private string $openaiTtsVoice = 'alloy';
    private string $openaiWhisperModel = 'whisper-1';
    
    /**
     * 构造函数
     */
    public function __construct(string $cacheDir = '')
    {
        $this->cacheDir = $cacheDir ?: sys_get_temp_dir() . '/audio_cache';
        if (!is_dir($this->cacheDir)) {
            mkdir($this->cacheDir, 0755, true);
        }
    }
    
    /**
     * 从数据库配置数组设置配置
     * 
     * @param array $config 配置数组，键名对应 system_settings 表的 key_name
     */
    public function setConfig(array $config): self
    {
        $this->config = $config;
        
        // 解析服务商
        $this->provider = $config['voice_provider'] ?? 'aliyun';
        
        // 阿里云配置
        $this->aliyunAccessKeyId = $config['aliyun_access_key_id'] ?? '';
        $this->aliyunAccessKeySecret = $config['aliyun_access_key_secret'] ?? '';
        $this->aliyunAppKey = $config['aliyun_app_key'] ?? '';
        $this->aliyunTtsVoice = $config['aliyun_tts_voice'] ?? 'zhiyan_emo';
        $this->aliyunTtsFormat = $config['aliyun_tts_format'] ?? 'mp3';
        $this->aliyunTtsSampleRate = (int)($config['aliyun_tts_sample_rate'] ?? 16000);
        $this->aliyunTtsVolume = (int)($config['aliyun_tts_volume'] ?? 50);
        $this->aliyunTtsSpeechRate = (int)($config['aliyun_tts_speech_rate'] ?? 0);
        $this->aliyunTtsPitchRate = (int)($config['aliyun_tts_pitch_rate'] ?? 0);
        $this->aliyunNlsEndpoint = $config['aliyun_nls_endpoint'] ?? 'wss://nls-gateway-cn-shanghai.aliyuncs.com/ws/v1';
        $this->aliyunTtsRestUrl = $config['aliyun_tts_rest_url'] ?? 'https://nls-gateway-cn-shanghai.aliyuncs.com/stream/v1/tts';
        
        // 火山引擎配置
        $this->volcengineAccessKey = $config['volcengine_access_key'] ?? '';
        $this->volcengineSecretKey = $config['volcengine_secret_key'] ?? '';
        $this->volcengineAppId = $config['volcengine_app_id'] ?? '';
        $this->volcenineTtsVoice = $config['volcengine_tts_voice'] ?? 'zh_female_shuangkuaisisi_moon_bigtts';
        
        // OpenAI 配置
        $this->openaiApiKey = $config['openai_api_key'] ?? '';
        $this->openaiTtsModel = $config['openai_tts_model'] ?? 'tts-1';
        $this->openaiTtsVoice = $config['openai_tts_voice'] ?? 'alloy';
        $this->openaiWhisperModel = $config['openai_whisper_model'] ?? 'whisper-1';
        
        return $this;
    }
    
    /**
     * 获取当前服务商
     */
    public function getProvider(): string
    {
        return $this->provider;
    }
    
    /**
     * 语音识别 (ASR) - 将音频转为文本
     * 
     * @param string $audioFilePath 音频文件路径
     * @return string 识别出的文本
     * @throws Exception
     */
    public function speechToText(string $audioFilePath): string
    {
        if (!file_exists($audioFilePath)) {
            throw new RuntimeException("音频文件不存在: $audioFilePath");
        }
        
        return match ($this->provider) {
            'aliyun' => $this->aliyunASR($audioFilePath),
            'volcengine' => $this->volcengineASR($audioFilePath),
            'openai' => $this->openaiASR($audioFilePath),
            default => throw new RuntimeException("不支持的语音服务商: {$this->provider}"),
        };
    }
    
    /**
     * 语音合成 (TTS) - 将文本转为音频
     * 
     * @param string $text 要合成的文本
     * @param string $emotion 情感 (neutral, happy, sad, angry 等)
     * @return array ['path' => 文件路径, 'url' => 访问URL, 'duration' => 时长ms]
     * @throws Exception
     */
    public function textToSpeech(string $text, string $emotion = 'neutral'): array
    {
        if (empty(trim($text))) {
            throw new RuntimeException("合成文本不能为空");
        }
        
        // 检查缓存
        $cacheKey = $this->generateCacheKey($text, $emotion);
        $cachedFile = $this->getCachedAudio($cacheKey);
        if ($cachedFile) {
            return $cachedFile;
        }
        
        // 根据服务商调用对应的 TTS
        $result = match ($this->provider) {
            'aliyun' => $this->aliyunTTS($text, $emotion),
            'volcengine' => $this->volcenineTTS($text, $emotion),
            'openai' => $this->openaiTTS($text),
            default => throw new RuntimeException("不支持的语音服务商: {$this->provider}"),
        };
        
        // 保存缓存
        $this->cacheAudio($cacheKey, $result);
        
        return $result;
    }
    
    /**
     * 测试配置是否有效
     * 
     * @return array ['success' => bool, 'message' => string, 'audio_url' => string|null]
     */
    public function testConnection(): array
    {
        $testText = '你好，我是你的数字助理，很高兴为你服务。';
        
        try {
            $result = $this->textToSpeech($testText);
            return [
                'success' => true,
                'message' => '语音合成测试成功',
                'audio_url' => $result['url'] ?? null,
                'audio_path' => $result['path'] ?? null,
                'provider' => $this->provider,
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => '语音合成测试失败: ' . $e->getMessage(),
                'audio_url' => null,
                'provider' => $this->provider,
            ];
        }
    }
    
    // ==================== 阿里云 NLS 实现 ====================
    
    /**
     * 阿里云语音合成 (TTS) - REST API 方式
     * 
     * 文档: https://help.aliyun.com/document_detail/84435.html
     */
    private function aliyunTTS(string $text, string $emotion = 'neutral'): array
    {
        // 验证配置
        if (empty($this->aliyunAccessKeyId) || empty($this->aliyunAccessKeySecret) || empty($this->aliyunAppKey)) {
            throw new RuntimeException('阿里云配置不完整，请在后台填写 AccessKey 和 AppKey');
        }
        
        // 获取 Token
        $token = $this->getAliyunToken();
        
        // 构建请求参数
        $params = [
            'appkey' => $this->aliyunAppKey,
            'token' => $token,
            'text' => $text,
            'format' => $this->aliyunTtsFormat,
            'sample_rate' => $this->aliyunTtsSampleRate,
            'voice' => $this->aliyunTtsVoice,
            'volume' => $this->aliyunTtsVolume,
            'speech_rate' => $this->aliyunTtsSpeechRate,
            'pitch_rate' => $this->aliyunTtsPitchRate,
        ];
        
        // 如果发音人支持情感，添加情感参数
        if (str_contains($this->aliyunTtsVoice, '_emo')) {
            $emotionMap = [
                'neutral' => 'neutral',
                'happy' => 'happy',
                'sad' => 'sad',
                'angry' => 'angry',
                'fear' => 'fear',
                'hate' => 'hate',
                'surprise' => 'surprise',
            ];
            $params['emotion'] = $emotionMap[$emotion] ?? 'neutral';
        }
        
        // 发送 POST 请求
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $this->aliyunTtsRestUrl,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($params),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
            ],
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            throw new RuntimeException("阿里云 TTS 请求失败: $error");
        }
        
        // 检查响应类型
        if (str_contains($contentType, 'audio')) {
            // 返回的是音频二进制数据
            $filename = uniqid('tts_') . '.' . $this->aliyunTtsFormat;
            $filepath = $this->cacheDir . '/' . $filename;
            file_put_contents($filepath, $response);
            
            return [
                'path' => $filepath,
                'url' => '/storage/audio/' . $filename,
                'format' => $this->aliyunTtsFormat,
                'duration' => $this->estimateAudioDuration(strlen($response), $this->aliyunTtsSampleRate),
            ];
        } else {
            // 返回的是 JSON 错误信息
            $result = json_decode($response, true);
            $errorMsg = $result['message'] ?? $result['error_message'] ?? '未知错误';
            throw new RuntimeException("阿里云 TTS 失败: $errorMsg");
        }
    }
    
    /**
     * 获取阿里云 NLS Token
     * 
     * 文档: https://help.aliyun.com/document_detail/450514.html
     */
    private function getAliyunToken(): string
    {
        // 检查缓存的 Token
        $tokenFile = $this->cacheDir . '/aliyun_token.json';
        if (file_exists($tokenFile)) {
            $tokenData = json_decode(file_get_contents($tokenFile), true);
            // Token 有效期 24 小时，提前 1 小时刷新
            if (isset($tokenData['expire_time']) && $tokenData['expire_time'] > time() + 3600) {
                return $tokenData['token'];
            }
        }
        
        // 请求新 Token
        $url = 'https://nls-meta.cn-shanghai.aliyuncs.com/';
        $params = [
            'Action' => 'CreateToken',
            'Version' => '2019-02-28',
            'Format' => 'JSON',
            'RegionId' => 'cn-shanghai',
            'Timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
            'SignatureMethod' => 'HMAC-SHA1',
            'SignatureVersion' => '1.0',
            'SignatureNonce' => uniqid(),
            'AccessKeyId' => $this->aliyunAccessKeyId,
        ];
        
        // 计算签名
        ksort($params);
        $queryString = http_build_query($params);
        $stringToSign = 'GET&' . rawurlencode('/') . '&' . rawurlencode($queryString);
        $signature = base64_encode(hash_hmac('sha1', $stringToSign, $this->aliyunAccessKeySecret . '&', true));
        $params['Signature'] = $signature;
        
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url . '?' . http_build_query($params),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
        ]);
        
        $response = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            throw new RuntimeException("获取阿里云 Token 失败: $error");
        }
        
        $result = json_decode($response, true);
        if (!isset($result['Token']['Id'])) {
            $errorMsg = $result['Message'] ?? '未知错误';
            throw new RuntimeException("获取阿里云 Token 失败: $errorMsg");
        }
        
        $token = $result['Token']['Id'];
        $expireTime = $result['Token']['ExpireTime'] ?? (time() + 86400);
        
        // 缓存 Token
        file_put_contents($tokenFile, json_encode([
            'token' => $token,
            'expire_time' => $expireTime,
        ]));
        
        return $token;
    }
    
    /**
     * 阿里云语音识别 (ASR) - 一句话识别
     */
    private function aliyunASR(string $audioFilePath): string
    {
        if (empty($this->aliyunAccessKeyId) || empty($this->aliyunAccessKeySecret) || empty($this->aliyunAppKey)) {
            throw new RuntimeException('阿里云配置不完整，请在后台填写 AccessKey 和 AppKey');
        }
        
        $token = $this->getAliyunToken();
        $audioData = file_get_contents($audioFilePath);
        
        if ($audioData === false || strlen($audioData) < 100) {
            throw new RuntimeException('音频数据无效或为空');
        }
        
        // 检测音频格式
        $format = pathinfo($audioFilePath, PATHINFO_EXTENSION);
        $format = strtolower($format);
        
        // 验证支持的格式
        $supportedFormats = ['pcm', 'wav', 'mp3', 'opus'];
        if (!in_array($format, $supportedFormats)) {
            // 尝试通过文件头检测
            $format = $this->detectAudioFormatByHeader($audioData);
        }
        
        if (!in_array($format, $supportedFormats)) {
            throw new RuntimeException("不支持的音频格式: {$format}，支持: " . implode(', ', $supportedFormats));
        }
        
        // 采样率：WAV 文件从头部读取，其他使用默认值
        $sampleRate = 16000;
        if ($format === 'wav' && strlen($audioData) > 44) {
            // 从 WAV 头部读取采样率（偏移 24-27 字节）
            $sampleRate = unpack('V', substr($audioData, 24, 4))[1];
        }
        
        $url = 'https://nls-gateway-cn-shanghai.aliyuncs.com/stream/v1/asr';
        $params = http_build_query([
            'appkey' => $this->aliyunAppKey,
            'format' => $format,
            'sample_rate' => $sampleRate,
            'enable_punctuation_prediction' => 'true',
            'enable_inverse_text_normalization' => 'true',
        ]);
        
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url . '?' . $params,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $audioData,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => [
                'X-NLS-Token: ' . $token,
                'Content-Type: application/octet-stream',
                'Content-Length: ' . strlen($audioData),
            ],
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            throw new RuntimeException("阿里云 ASR 请求失败: $error");
        }
        
        $result = json_decode($response, true);
        
        // 检查状态码
        if (isset($result['status']) && $result['status'] != 20000000) {
            $errorMsg = $result['message'] ?? ('状态码: ' . $result['status']);
            throw new RuntimeException("阿里云 ASR 失败: $errorMsg");
        }
        
        if (isset($result['result'])) {
            return $result['result'];
        }
        
        // 可能是空结果
        if ($httpCode === 200) {
            return ''; // 返回空字符串，由调用方处理
        }
        
        $errorMsg = $result['message'] ?? '识别失败，未返回结果';
        throw new RuntimeException("阿里云 ASR 失败: $errorMsg");
    }
    
    /**
     * 通过文件头检测音频格式
     */
    private function detectAudioFormatByHeader(string $data): string
    {
        if (strlen($data) < 12) {
            return 'pcm';
        }
        
        // WAV: RIFF....WAVE
        if (substr($data, 0, 4) === 'RIFF' && substr($data, 8, 4) === 'WAVE') {
            return 'wav';
        }
        
        // MP3: ID3 or sync bytes
        if (substr($data, 0, 3) === 'ID3' || 
            (ord($data[0]) === 0xFF && (ord($data[1]) & 0xE0) === 0xE0)) {
            return 'mp3';
        }
        
        // OGG/Opus: OggS
        if (substr($data, 0, 4) === 'OggS') {
            return 'opus';
        }
        
        return 'pcm';
    }
    
    // ==================== 火山引擎实现 ====================
    
    /**
     * 火山引擎语音合成
     * 
     * 文档: https://www.volcengine.com/docs/6561/79820
     */
    private function volcenineTTS(string $text, string $emotion = 'neutral'): array
    {
        if (empty($this->volcengineAccessKey) || empty($this->volcengineSecretKey) || empty($this->volcengineAppId)) {
            throw new RuntimeException('火山引擎配置不完整');
        }
        
        $url = 'https://open.volcengineapi.com';
        $action = 'SubmitTTSJob';
        $service = 'sami';
        $version = '2024-11-07';
        $region = 'cn-north-1';
        
        $payload = [
            'app' => [
                'appid' => $this->volcengineAppId,
                'cluster' => 'volcano_tts',
            ],
            'user' => [
                'uid' => 'test_user',
            ],
            'audio' => [
                'voice_type' => $this->volcenineTtsVoice,
                'encoding' => 'mp3',
                'speed_ratio' => 1.0,
                'volume_ratio' => 1.0,
                'pitch_ratio' => 1.0,
            ],
            'request' => [
                'reqid' => uniqid(),
                'text' => $text,
                'operation' => 'query',
            ],
        ];
        
        // 构建签名 (火山引擎使用 AWS 签名 V4)
        $timestamp = gmdate('Ymd\THis\Z');
        $date = gmdate('Ymd');
        
        $headers = [
            'Content-Type' => 'application/json',
            'Host' => 'open.volcengineapi.com',
            'X-Date' => $timestamp,
        ];
        
        $body = json_encode($payload);
        $payloadHash = hash('sha256', $body);
        
        // 规范请求
        $canonicalUri = '/';
        $canonicalQueryString = "Action=$action&Version=$version";
        $canonicalHeaders = "content-type:application/json\nhost:open.volcengineapi.com\nx-date:$timestamp\n";
        $signedHeaders = 'content-type;host;x-date';
        $canonicalRequest = "POST\n$canonicalUri\n$canonicalQueryString\n$canonicalHeaders\n$signedHeaders\n$payloadHash";
        
        // 待签名字符串
        $algorithm = 'HMAC-SHA256';
        $credentialScope = "$date/$region/$service/request";
        $stringToSign = "$algorithm\n$timestamp\n$credentialScope\n" . hash('sha256', $canonicalRequest);
        
        // 计算签名
        $kDate = hash_hmac('sha256', $date, $this->volcengineSecretKey, true);
        $kRegion = hash_hmac('sha256', $region, $kDate, true);
        $kService = hash_hmac('sha256', $service, $kRegion, true);
        $kSigning = hash_hmac('sha256', 'request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);
        
        $authorization = "$algorithm Credential={$this->volcengineAccessKey}/$credentialScope, SignedHeaders=$signedHeaders, Signature=$signature";
        
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url . "/?$canonicalQueryString",
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'X-Date: ' . $timestamp,
                'Authorization: ' . $authorization,
            ],
        ]);
        
        $response = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            throw new RuntimeException("火山引擎 TTS 请求失败: $error");
        }
        
        $result = json_decode($response, true);
        if (isset($result['audio'])) {
            $audioData = base64_decode($result['audio']);
            $filename = uniqid('tts_') . '.mp3';
            $filepath = $this->cacheDir . '/' . $filename;
            file_put_contents($filepath, $audioData);
            
            return [
                'path' => $filepath,
                'url' => '/storage/audio/' . $filename,
                'format' => 'mp3',
                'duration' => $this->estimateAudioDuration(strlen($audioData), 24000),
            ];
        }
        
        $errorMsg = $result['message'] ?? $result['error'] ?? '未知错误';
        throw new RuntimeException("火山引擎 TTS 失败: $errorMsg");
    }
    
    /**
     * 火山引擎语音识别
     */
    private function volcengineASR(string $audioFilePath): string
    {
        // 火山引擎 ASR 实现
        throw new RuntimeException('火山引擎 ASR 功能开发中');
    }
    
    // ==================== OpenAI 实现 ====================
    
    /**
     * OpenAI TTS
     */
    private function openaiTTS(string $text): array
    {
        if (empty($this->openaiApiKey)) {
            throw new RuntimeException('OpenAI API Key 未配置');
        }
        
        $url = 'https://api.openai.com/v1/audio/speech';
        
        $payload = [
            'model' => $this->openaiTtsModel,
            'input' => $text,
            'voice' => $this->openaiTtsVoice,
            'response_format' => 'mp3',
        ];
        
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->openaiApiKey,
            ],
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            throw new RuntimeException("OpenAI TTS 请求失败: $error");
        }
        
        if ($httpCode !== 200) {
            $result = json_decode($response, true);
            $errorMsg = $result['error']['message'] ?? '未知错误';
            throw new RuntimeException("OpenAI TTS 失败: $errorMsg");
        }
        
        $filename = uniqid('tts_') . '.mp3';
        $filepath = $this->cacheDir . '/' . $filename;
        file_put_contents($filepath, $response);
        
        return [
            'path' => $filepath,
            'url' => '/storage/audio/' . $filename,
            'format' => 'mp3',
            'duration' => $this->estimateAudioDuration(strlen($response), 24000),
        ];
    }
    
    /**
     * OpenAI Whisper ASR
     */
    private function openaiASR(string $audioFilePath): string
    {
        if (empty($this->openaiApiKey)) {
            throw new RuntimeException('OpenAI API Key 未配置');
        }
        
        $url = 'https://api.openai.com/v1/audio/transcriptions';
        
        $cfile = new \CURLFile($audioFilePath);
        
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => [
                'model' => $this->openaiWhisperModel,
                'file' => $cfile,
                'language' => 'zh',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->openaiApiKey,
            ],
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            throw new RuntimeException("OpenAI ASR 请求失败: $error");
        }
        
        $result = json_decode($response, true);
        
        if ($httpCode !== 200) {
            $errorMsg = $result['error']['message'] ?? '未知错误';
            throw new RuntimeException("OpenAI ASR 失败: $errorMsg");
        }
        
        return $result['text'] ?? '';
    }
    
    // ==================== 辅助方法 ====================
    
    /**
     * 生成缓存键
     */
    private function generateCacheKey(string $text, string $emotion): string
    {
        $voice = match ($this->provider) {
            'aliyun' => $this->aliyunTtsVoice,
            'volcengine' => $this->volcenineTtsVoice,
            'openai' => $this->openaiTtsVoice,
            default => 'default',
        };
        
        return md5($text . $voice . $emotion . $this->provider);
    }
    
    /**
     * 获取缓存的音频
     */
    private function getCachedAudio(string $cacheKey): ?array
    {
        $cacheFile = $this->cacheDir . '/' . $cacheKey . '.json';
        if (file_exists($cacheFile)) {
            $data = json_decode(file_get_contents($cacheFile), true);
            if (isset($data['path']) && file_exists($data['path'])) {
                return $data;
            }
        }
        return null;
    }
    
    /**
     * 缓存音频
     */
    private function cacheAudio(string $cacheKey, array $data): void
    {
        $cacheFile = $this->cacheDir . '/' . $cacheKey . '.json';
        file_put_contents($cacheFile, json_encode($data));
    }
    
    /**
     * 估算音频时长 (毫秒)
     */
    private function estimateAudioDuration(int $fileSize, int $sampleRate): int
    {
        // MP3 大约 128kbps = 16KB/s
        $bytesPerSecond = 16000;
        return (int)(($fileSize / $bytesPerSecond) * 1000);
    }
    
    /**
     * 清理过期缓存
     */
    public function cleanExpiredCache(int $maxAge = 3600): int
    {
        $count = 0;
        $files = glob($this->cacheDir . '/*');
        $now = time();
        
        foreach ($files as $file) {
            if (is_file($file) && ($now - filemtime($file)) > $maxAge) {
                unlink($file);
                $count++;
            }
        }
        
        return $count;
    }
}
