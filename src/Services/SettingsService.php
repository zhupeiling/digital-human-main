<?php

declare(strict_types=1);

namespace App\Services;

use Exception;

/**
 * 系统设置服务
 * 
 * 从数据库读取和写入系统配置
 */
class SettingsService
{
    private \mysqli $db;
    private array $cache = [];
    private string $encryptionKey;
    
    public function __construct()
    {
        $config = require ROOT_PATH . '/config.php';
        
        $this->db = new \mysqli(
            $config['database']['host'],
            $config['database']['username'],
            $config['database']['password'],
            $config['database']['dbname'],
            $config['database']['port'] ?? 3306
        );
        
        if ($this->db->connect_error) {
            throw new Exception('数据库连接失败: ' . $this->db->connect_error);
        }
        
        $this->db->set_charset('utf8mb4');
        $this->encryptionKey = $config['app']['secret_key'] ?? '';
    }
    
    /**
     * 获取单个配置值
     */
    public function get(string $key, mixed $default = null): mixed
    {
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }
        
        $stmt = $this->db->prepare(
            "SELECT key_value, is_encrypted FROM system_settings WHERE key_name = ?"
        );
        $stmt->bind_param('s', $key);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            $value = $row['key_value'];
            
            // 解密加密字段
            if ($row['is_encrypted'] && $value && $this->encryptionKey) {
                $value = $this->decrypt($value);
            }
            
            $this->cache[$key] = $value;
            return $value;
        }
        
        return $default;
    }
    
    /**
     * 设置配置值
     */
    public function set(string $key, mixed $value): bool
    {
        // 检查是否需要加密
        $stmt = $this->db->prepare(
            "SELECT is_encrypted FROM system_settings WHERE key_name = ?"
        );
        $stmt->bind_param('s', $key);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        
        $isEncrypted = $row['is_encrypted'] ?? false;
        
        // 加密敏感字段
        if ($isEncrypted && $value && $this->encryptionKey) {
            $value = $this->encrypt($value);
        }
        
        // 更新或插入
        $stmt = $this->db->prepare(
            "INSERT INTO system_settings (key_name, key_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE key_value = VALUES(key_value), updated_at = NOW()"
        );
        $stmt->bind_param('ss', $key, $value);
        $success = $stmt->execute();
        
        if ($success) {
            // 更新缓存
            $this->cache[$key] = $isEncrypted ? $this->decrypt($value) : $value;
        }
        
        return $success;
    }
    
    /**
     * 批量获取配置
     */
    public function getMultiple(array $keys): array
    {
        $placeholders = implode(',', array_fill(0, count($keys), '?'));
        $types = str_repeat('s', count($keys));
        
        $stmt = $this->db->prepare(
            "SELECT key_name, key_value, is_encrypted FROM system_settings WHERE key_name IN ($placeholders)"
        );
        $stmt->bind_param($types, ...$keys);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $settings = [];
        while ($row = $result->fetch_assoc()) {
            $value = $row['key_value'];
            if ($row['is_encrypted'] && $value && $this->encryptionKey) {
                $value = $this->decrypt($value);
            }
            $settings[$row['key_name']] = $value;
            $this->cache[$row['key_name']] = $value;
        }
        
        return $settings;
    }
    
    /**
     * 按分组获取配置
     */
    public function getByGroup(string $group): array
    {
        $stmt = $this->db->prepare(
            "SELECT key_name, key_value, is_encrypted FROM system_settings WHERE group_name = ? ORDER BY sort_order"
        );
        $stmt->bind_param('s', $group);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $settings = [];
        while ($row = $result->fetch_assoc()) {
            $value = $row['key_value'];
            if ($row['is_encrypted'] && $value && $this->encryptionKey) {
                $value = $this->decrypt($value);
            }
            $settings[$row['key_name']] = $value;
            $this->cache[$row['key_name']] = $value;
        }
        
        return $settings;
    }
    
    /**
     * 获取所有配置 (按分组组织)
     */
    public function getAllGrouped(): array
    {
        $result = $this->db->query(
            "SELECT key_name, key_value, group_name, display_name, description, 
                    field_type, field_options, is_encrypted, sort_order 
             FROM system_settings 
             ORDER BY group_name, sort_order"
        );
        
        $grouped = [];
        while ($row = $result->fetch_assoc()) {
            $group = $row['group_name'];
            $value = $row['key_value'];
            
            if ($row['is_encrypted'] && $value && $this->encryptionKey) {
                $value = $this->decrypt($value);
                // 对于密码类型，只返回是否已设置
                $row['has_value'] = !empty($value);
                $value = $value ? '********' : '';
            }
            
            $row['key_value'] = $value;
            $row['field_options'] = $row['field_options'] ? json_decode($row['field_options'], true) : null;
            
            if (!isset($grouped[$group])) {
                $grouped[$group] = [
                    'name' => $this->getGroupDisplayName($group),
                    'items' => [],
                ];
            }
            
            $grouped[$group]['items'][] = $row;
            $this->cache[$row['key_name']] = $value;
        }
        
        return $grouped;
    }
    
    /**
     * 获取分组元数据
     */
    public function getGroupMetadata(string $group): array
    {
        $stmt = $this->db->prepare(
            "SELECT key_name, display_name, description, field_type, field_options, is_encrypted, sort_order 
             FROM system_settings WHERE group_name = ? ORDER BY sort_order"
        );
        $stmt->bind_param('s', $group);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $metadata = [];
        while ($row = $result->fetch_assoc()) {
            $row['field_options'] = $row['field_options'] ? json_decode($row['field_options'], true) : null;
            $metadata[$row['key_name']] = $row;
        }
        
        return $metadata;
    }
    
    /**
     * 获取分组显示名称
     */
    private function getGroupDisplayName(string $group): string
    {
        return match ($group) {
            'voice' => '语音服务设置',
            'llm' => 'LLM 大语言模型',
            'avatar' => '数字人形象',
            'websocket' => 'WebSocket 服务',
            'general' => '通用设置',
            default => $group,
        };
    }
    
    /**
     * 加密
     */
    private function encrypt(string $value): string
    {
        $iv = random_bytes(16);
        $encrypted = openssl_encrypt($value, 'AES-256-CBC', $this->encryptionKey, 0, $iv);
        return base64_encode($iv . $encrypted);
    }
    
    /**
     * 解密
     */
    private function decrypt(string $value): string
    {
        $data = base64_decode($value);
        if ($data === false || strlen($data) < 16) {
            return $value; // 未加密的旧数据
        }
        
        $iv = substr($data, 0, 16);
        $encrypted = substr($data, 16);
        $decrypted = openssl_decrypt($encrypted, 'AES-256-CBC', $this->encryptionKey, 0, $iv);
        
        return $decrypted !== false ? $decrypted : $value;
    }
    
    /**
     * 清除缓存
     */
    public function clearCache(): void
    {
        $this->cache = [];
    }
    
    public function __destruct()
    {
        $this->db->close();
    }
}
