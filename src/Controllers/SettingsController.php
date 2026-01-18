<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AudioService;
use App\Services\SettingsService;
use Exception;

/**
 * 系统设置控制器
 * 
 * 处理后台设置页面的读取和保存
 */
class SettingsController
{
    private SettingsService $settingsService;
    private AudioService $audioService;
    
    public function __construct()
    {
        $this->settingsService = new SettingsService();
        $this->audioService = new AudioService();
    }
    
    /**
     * 获取所有设置 (按分组)
     * 
     * GET /api/admin/settings
     */
    public function index(): array
    {
        try {
            $settings = $this->settingsService->getAllGrouped();
            
            return [
                'success' => true,
                'data' => $settings,
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => '获取设置失败: ' . $e->getMessage(),
            ];
        }
    }
    
    /**
     * 获取指定分组的设置
     * 
     * GET /api/admin/settings/{group}
     */
    public function getByGroup(string $group): array
    {
        try {
            $settings = $this->settingsService->getByGroup($group);
            $metadata = $this->settingsService->getGroupMetadata($group);
            
            return [
                'success' => true,
                'data' => [
                    'settings' => $settings,
                    'metadata' => $metadata,
                ],
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => '获取设置失败: ' . $e->getMessage(),
            ];
        }
    }
    
    /**
     * 保存设置
     * 
     * POST /api/admin/settings
     * Body: { "settings": { "key_name": "value", ... } }
     */
    public function save(array $data): array
    {
        try {
            $settings = $data['settings'] ?? [];
            
            if (empty($settings)) {
                return [
                    'success' => false,
                    'message' => '没有要保存的设置',
                ];
            }
            
            $saved = 0;
            foreach ($settings as $key => $value) {
                $this->settingsService->set($key, $value);
                $saved++;
            }
            
            return [
                'success' => true,
                'message' => "成功保存 $saved 项设置",
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => '保存设置失败: ' . $e->getMessage(),
            ];
        }
    }
    
    /**
     * 测试语音服务
     * 
     * POST /api/admin/settings/test-voice
     */
    public function testVoice(): array
    {
        try {
            // 从数据库获取语音配置
            $voiceConfig = $this->settingsService->getByGroup('voice');
            
            // 配置 AudioService
            $this->audioService->setConfig($voiceConfig);
            
            // 执行测试
            $result = $this->audioService->testConnection();
            
            return $result;
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => '测试失败: ' . $e->getMessage(),
            ];
        }
    }
    
    /**
     * 测试 LLM 服务
     * 
     * POST /api/admin/settings/test-llm
     */
    public function testLLM(): array
    {
        try {
            $llmConfig = $this->settingsService->getByGroup('llm');
            
            $provider = $llmConfig['llm_provider'] ?? 'deepseek';
            
            // 根据服务商测试
            if ($provider === 'deepseek') {
                $apiKey = $llmConfig['deepseek_api_key'] ?? '';
                $baseUrl = $llmConfig['deepseek_base_url'] ?? 'https://api.deepseek.com';
                
                if (empty($apiKey)) {
                    return [
                        'success' => false,
                        'message' => 'DeepSeek API Key 未配置',
                    ];
                }
                
                // 发送测试请求
                $ch = curl_init();
                curl_setopt_array($ch, [
                    CURLOPT_URL => $baseUrl . '/chat/completions',
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => json_encode([
                        'model' => $llmConfig['deepseek_model'] ?? 'deepseek-chat',
                        'messages' => [
                            ['role' => 'user', 'content' => '你好，请用一句话回复']
                        ],
                        'max_tokens' => 50,
                    ]),
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT => 30,
                    CURLOPT_HTTPHEADER => [
                        'Content-Type: application/json',
                        'Authorization: Bearer ' . $apiKey,
                    ],
                ]);
                
                $response = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $error = curl_error($ch);
                curl_close($ch);
                
                if ($error) {
                    return [
                        'success' => false,
                        'message' => '连接失败: ' . $error,
                    ];
                }
                
                $result = json_decode($response, true);
                
                if ($httpCode === 200 && isset($result['choices'][0]['message']['content'])) {
                    return [
                        'success' => true,
                        'message' => 'LLM 连接测试成功',
                        'response' => $result['choices'][0]['message']['content'],
                    ];
                }
                
                $errorMsg = $result['error']['message'] ?? '未知错误';
                return [
                    'success' => false,
                    'message' => 'LLM 测试失败: ' . $errorMsg,
                ];
            }
            
            return [
                'success' => false,
                'message' => "不支持的 LLM 服务商: $provider",
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'LLM 测试失败: ' . $e->getMessage(),
            ];
        }
    }
    
    /**
     * 获取语音服务配置表单元数据
     */
    public function getVoiceFormSchema(): array
    {
        return [
            'success' => true,
            'data' => [
                'providers' => [
                    ['value' => 'aliyun', 'label' => '阿里云 (Aliyun NLS)'],
                    ['value' => 'volcengine', 'label' => '火山引擎 (Volcengine)'],
                    ['value' => 'openai', 'label' => 'OpenAI (Whisper/TTS)'],
                ],
                'fields' => [
                    'aliyun' => [
                        [
                            'key' => 'aliyun_access_key_id',
                            'label' => 'AccessKey ID',
                            'type' => 'text',
                            'required' => true,
                            'placeholder' => '请输入阿里云 AccessKey ID',
                            'help' => '在阿里云控制台 -> AccessKey 管理中获取',
                        ],
                        [
                            'key' => 'aliyun_access_key_secret',
                            'label' => 'AccessKey Secret',
                            'type' => 'password',
                            'required' => true,
                            'placeholder' => '请输入阿里云 AccessKey Secret',
                            'help' => '请妥善保管，不要泄露',
                        ],
                        [
                            'key' => 'aliyun_app_key',
                            'label' => 'AppKey (项目Key)',
                            'type' => 'text',
                            'required' => true,
                            'placeholder' => '请输入 NLS 项目 AppKey',
                            'help' => '在智能语音交互控制台创建项目后获取',
                        ],
                        [
                            'key' => 'aliyun_tts_voice',
                            'label' => 'TTS 发音人',
                            'type' => 'text',
                            'required' => false,
                            'default' => 'zhiyan_emo',
                            'placeholder' => '如: zhiyan_emo',
                            'help' => '情感发音人: zhiyan_emo(知燕), zhitian_emo(知甜), zhimi_emo(知蜜)。更多发音人请参考阿里云文档。',
                        ],
                        [
                            'key' => 'aliyun_tts_format',
                            'label' => '音频格式',
                            'type' => 'select',
                            'options' => [
                                ['value' => 'mp3', 'label' => 'MP3'],
                                ['value' => 'wav', 'label' => 'WAV'],
                                ['value' => 'pcm', 'label' => 'PCM'],
                            ],
                            'default' => 'mp3',
                        ],
                        [
                            'key' => 'aliyun_tts_sample_rate',
                            'label' => '采样率',
                            'type' => 'select',
                            'options' => [
                                ['value' => '8000', 'label' => '8000 Hz'],
                                ['value' => '16000', 'label' => '16000 Hz'],
                                ['value' => '24000', 'label' => '24000 Hz'],
                            ],
                            'default' => '16000',
                        ],
                        [
                            'key' => 'aliyun_tts_volume',
                            'label' => '音量',
                            'type' => 'slider',
                            'min' => 0,
                            'max' => 100,
                            'default' => 50,
                        ],
                        [
                            'key' => 'aliyun_tts_speech_rate',
                            'label' => '语速',
                            'type' => 'slider',
                            'min' => -500,
                            'max' => 500,
                            'default' => 0,
                            'help' => '正值加快，负值减慢',
                        ],
                        [
                            'key' => 'aliyun_tts_pitch_rate',
                            'label' => '语调',
                            'type' => 'slider',
                            'min' => -500,
                            'max' => 500,
                            'default' => 0,
                            'help' => '正值升高，负值降低',
                        ],
                        [
                            'key' => 'aliyun_nls_endpoint',
                            'label' => 'NLS WebSocket 端点',
                            'type' => 'text',
                            'default' => 'wss://nls-gateway-cn-shanghai.aliyuncs.com/ws/v1',
                            'help' => '一般无需修改',
                        ],
                    ],
                    'volcengine' => [
                        [
                            'key' => 'volcengine_access_key',
                            'label' => 'Access Key',
                            'type' => 'text',
                            'required' => true,
                        ],
                        [
                            'key' => 'volcengine_secret_key',
                            'label' => 'Secret Key',
                            'type' => 'password',
                            'required' => true,
                        ],
                        [
                            'key' => 'volcengine_app_id',
                            'label' => 'App ID',
                            'type' => 'text',
                            'required' => true,
                        ],
                        [
                            'key' => 'volcengine_tts_voice',
                            'label' => 'TTS 发音人',
                            'type' => 'text',
                            'default' => 'zh_female_shuangkuaisisi_moon_bigtts',
                        ],
                    ],
                    'openai' => [
                        [
                            'key' => 'openai_api_key',
                            'label' => 'API Key',
                            'type' => 'password',
                            'required' => true,
                            'placeholder' => 'sk-...',
                        ],
                        [
                            'key' => 'openai_tts_model',
                            'label' => 'TTS 模型',
                            'type' => 'select',
                            'options' => [
                                ['value' => 'tts-1', 'label' => 'tts-1 (标准)'],
                                ['value' => 'tts-1-hd', 'label' => 'tts-1-hd (高清)'],
                            ],
                            'default' => 'tts-1',
                        ],
                        [
                            'key' => 'openai_tts_voice',
                            'label' => 'TTS 声音',
                            'type' => 'select',
                            'options' => [
                                ['value' => 'alloy', 'label' => 'Alloy'],
                                ['value' => 'echo', 'label' => 'Echo'],
                                ['value' => 'fable', 'label' => 'Fable'],
                                ['value' => 'onyx', 'label' => 'Onyx'],
                                ['value' => 'nova', 'label' => 'Nova'],
                                ['value' => 'shimmer', 'label' => 'Shimmer'],
                            ],
                            'default' => 'alloy',
                        ],
                    ],
                ],
            ],
        ];
    }
}
