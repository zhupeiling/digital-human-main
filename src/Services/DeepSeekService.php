<?php

declare(strict_types=1);

namespace App\Services;

use Exception;

/**
 * DeepSeek 大语言模型服务
 */
class DeepSeekService
{
    private string $apiKey;
    private string $baseUrl;
    private string $model;
    private string $systemPrompt;
    private int $maxTokens;
    private float $temperature;
    
    public function __construct()
    {
        // 默认值，实际使用时从 setConfig 注入
        $this->apiKey = '';
        $this->baseUrl = 'https://api.deepseek.com';
        $this->model = 'deepseek-chat';
        $this->systemPrompt = '你是一个友好、专业的AI数字人助理。请用简洁、自然的语言回答用户的问题。';
        $this->maxTokens = 2048;
        $this->temperature = 0.7;
    }
    
    /**
     * 设置配置
     */
    public function setConfig(array $config): self
    {
        $this->apiKey = $config['deepseek_api_key'] ?? '';
        $this->baseUrl = $config['deepseek_base_url'] ?? 'https://api.deepseek.com';
        $this->model = $config['deepseek_model'] ?? 'deepseek-chat';
        $this->systemPrompt = $config['llm_system_prompt'] ?? $this->systemPrompt;
        $this->maxTokens = (int)($config['llm_max_tokens'] ?? 2048);
        $this->temperature = (float)($config['llm_temperature'] ?? 0.7);
        
        return $this;
    }
    
    /**
     * 聊天补全
     * 
     * @param array $messages 消息历史 [['role' => 'user', 'content' => '...'], ...]
     * @return array ['content' => string, 'tokens' => int]
     */
    public function chat(array $messages): array
    {
        if (empty($this->apiKey)) {
            throw new Exception('DeepSeek API Key 未配置');
        }
        
        // 添加系统提示词
        array_unshift($messages, [
            'role' => 'system',
            'content' => $this->systemPrompt,
        ]);
        
        $payload = [
            'model' => $this->model,
            'messages' => $messages,
            'max_tokens' => $this->maxTokens,
            'temperature' => $this->temperature,
            'stream' => false,
        ];
        
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $this->baseUrl . '/chat/completions',
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->apiKey,
            ],
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            throw new Exception("DeepSeek 请求失败: $error");
        }
        
        $result = json_decode($response, true);
        
        if ($httpCode !== 200) {
            $errorMsg = $result['error']['message'] ?? '未知错误';
            throw new Exception("DeepSeek 错误: $errorMsg");
        }
        
        return [
            'content' => $result['choices'][0]['message']['content'] ?? '',
            'tokens' => $result['usage']['total_tokens'] ?? 0,
        ];
    }
    
    /**
     * 流式聊天 (返回生成器)
     */
    public function chatStream(array $messages): \Generator
    {
        if (empty($this->apiKey)) {
            throw new Exception('DeepSeek API Key 未配置');
        }
        
        array_unshift($messages, [
            'role' => 'system',
            'content' => $this->systemPrompt,
        ]);
        
        $payload = [
            'model' => $this->model,
            'messages' => $messages,
            'max_tokens' => $this->maxTokens,
            'temperature' => $this->temperature,
            'stream' => true,
        ];
        
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $this->baseUrl . '/chat/completions',
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->apiKey,
                'Accept: text/event-stream',
            ],
            CURLOPT_WRITEFUNCTION => function ($ch, $data) use (&$buffer) {
                $buffer .= $data;
                return strlen($data);
            },
        ]);
        
        $buffer = '';
        curl_exec($ch);
        curl_close($ch);
        
        // 解析 SSE 数据
        $lines = explode("\n", $buffer);
        foreach ($lines as $line) {
            if (str_starts_with($line, 'data: ')) {
                $json = substr($line, 6);
                if ($json === '[DONE]') {
                    break;
                }
                $data = json_decode($json, true);
                if (isset($data['choices'][0]['delta']['content'])) {
                    yield $data['choices'][0]['delta']['content'];
                }
            }
        }
    }
}
