<?php
/**
 * 数字人 SaaS 系统 - 安装向导
 */

session_start();
define('ROOT_PATH', __DIR__);

// 如果已安装,跳转到首页
if (file_exists(ROOT_PATH . '/config.php')) {
    header('Location: index.php');
    exit;
}

$step = isset($_GET['step']) ? (int)$_GET['step'] : 1;
$error = '';
$success = '';

// 处理表单提交
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // 步骤2: 环境检查
    if ($step === 2) {
        // 执行检查后跳转
        header('Location: install.php?step=3');
        exit;
    }
    
    // 步骤3: 数据库配置
    if ($step === 3) {
        $dbHost = trim($_POST['db_host'] ?? 'localhost');
        $dbPort = (int)($_POST['db_port'] ?? 3306);
        $dbUser = trim($_POST['db_user'] ?? '');
        $dbPass = $_POST['db_pass'] ?? '';
        $dbName = trim($_POST['db_name'] ?? '');
        
        // 测试数据库连接
        $mysqli = new mysqli($dbHost, $dbUser, $dbPass, '', $dbPort);
        
        if ($mysqli->connect_error) {
            $error = '数据库连接失败: ' . $mysqli->connect_error;
        } else {
            // 创建数据库
            $mysqli->query("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $mysqli->select_db($dbName);
            
            if ($mysqli->error) {
                $error = '创建数据库失败: ' . $mysqli->error;
            } else {
                // 直接创建必要的表，不依赖外部 SQL 文件
                $createTables = [
                    // 管理员表
                    "DROP TABLE IF EXISTS `admins`",
                    "CREATE TABLE `admins` (
                        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                        `username` VARCHAR(50) NOT NULL,
                        `password` VARCHAR(255) NOT NULL,
                        `email` VARCHAR(100) DEFAULT NULL,
                        `role` VARCHAR(20) DEFAULT 'admin',
                        `status` TINYINT(1) DEFAULT 1,
                        `last_login_at` DATETIME DEFAULT NULL,
                        `created_at` DATETIME DEFAULT NULL,
                        `updated_at` DATETIME DEFAULT NULL,
                        PRIMARY KEY (`id`),
                        UNIQUE KEY `idx_username` (`username`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                    
                    // 系统配置表
                    "DROP TABLE IF EXISTS `system_settings`",
                    "CREATE TABLE `system_settings` (
                        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                        `key_name` VARCHAR(100) NOT NULL,
                        `key_value` TEXT DEFAULT NULL,
                        `group_name` VARCHAR(50) DEFAULT 'general',
                        `display_name` VARCHAR(100) DEFAULT NULL,
                        `description` TEXT DEFAULT NULL,
                        `field_type` VARCHAR(30) DEFAULT 'text',
                        `field_options` TEXT DEFAULT NULL,
                        `is_encrypted` TINYINT(1) DEFAULT 0,
                        `sort_order` INT DEFAULT 0,
                        `created_at` DATETIME DEFAULT NULL,
                        `updated_at` DATETIME DEFAULT NULL,
                        PRIMARY KEY (`id`),
                        UNIQUE KEY `idx_key_name` (`key_name`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                    
                    // 对话历史表
                    "DROP TABLE IF EXISTS `conversations`",
                    "CREATE TABLE `conversations` (
                        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                        `session_id` VARCHAR(64) NOT NULL,
                        `role` VARCHAR(20) NOT NULL,
                        `content` TEXT NOT NULL,
                        `audio_url` VARCHAR(255) DEFAULT NULL,
                        `created_at` DATETIME DEFAULT NULL,
                        PRIMARY KEY (`id`),
                        KEY `idx_session` (`session_id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
                ];
                
                $importError = '';
                foreach ($createTables as $sql) {
                    if (!$mysqli->query($sql)) {
                        $importError = '创建表失败: ' . $mysqli->error;
                        break;
                    }
                }
                
                // 插入默认配置
                if (empty($importError)) {
                    $defaultSettings = [
                        ['voice_provider', 'aliyun', 'voice', '语音服务商'],
                        ['aliyun_access_key_id', '', 'voice', 'AccessKey ID'],
                        ['aliyun_access_key_secret', '', 'voice', 'AccessKey Secret'],
                        ['aliyun_app_key', '', 'voice', 'AppKey'],
                        ['aliyun_tts_voice', 'zhiyan_emo', 'voice', 'TTS发音人'],
                        ['llm_provider', 'deepseek', 'llm', 'LLM服务商'],
                        ['deepseek_api_key', '', 'llm', 'DeepSeek API Key'],
                        ['deepseek_model', 'deepseek-chat', 'llm', 'DeepSeek模型'],
                        ['deepseek_base_url', 'https://api.deepseek.com', 'llm', 'API地址'],
                        ['llm_system_prompt', '你是一个友好的AI数字人助理。', 'llm', '系统提示词'],
                        ['llm_max_tokens', '2048', 'llm', '最大Token'],
                        ['llm_temperature', '0.7', 'llm', '温度参数'],
                        ['avatar_model_url', 'assets/live2d/default/model.json', 'avatar', 'Live2D模型'],
                        ['avatar_scale', '1.0', 'avatar', '缩放比例'],
                        ['ws_host', '0.0.0.0', 'websocket', '监听地址'],
                        ['ws_port', '8282', 'websocket', '监听端口'],
                        ['ws_worker_count', '4', 'websocket', 'Worker进程数'],
                        ['site_name', '数字人 AI 助理', 'general', '站点名称'],
                    ];
                    
                    $stmt = $mysqli->prepare("INSERT INTO system_settings (key_name, key_value, group_name, display_name) VALUES (?, ?, ?, ?)");
                    if ($stmt) {
                        foreach ($defaultSettings as $setting) {
                            $stmt->bind_param('ssss', $setting[0], $setting[1], $setting[2], $setting[3]);
                            $stmt->execute();
                        }
                        $stmt->close();
                    }
                }
                
                if (!empty($importError)) {
                    $error = $importError;
                } else {
                    // 验证表是否创建成功
                    $tableCheck = $mysqli->query("SHOW TABLES LIKE 'admins'");
                    if ($tableCheck && $tableCheck->num_rows > 0) {
                        // 保存到 session
                        $_SESSION['install'] = [
                            'db_host' => $dbHost,
                            'db_port' => $dbPort,
                            'db_user' => $dbUser,
                            'db_pass' => $dbPass,
                            'db_name' => $dbName
                        ];
                        
                        $mysqli->close();
                        header('Location: install.php?step=4');
                        exit;
                    } else {
                        $error = '数据表创建失败，请检查数据库权限';
                    }
                }
            }
        }
    }
    
    // 步骤4: 管理员账号
    if ($step === 4) {
        $adminUser = trim($_POST['admin_user'] ?? '');
        $adminPass = $_POST['admin_pass'] ?? '';
        $adminPass2 = $_POST['admin_pass2'] ?? '';
        
        if (strlen($adminUser) < 3) {
            $error = '用户名至少3个字符';
        } elseif (strlen($adminPass) < 6) {
            $error = '密码至少6个字符';
        } elseif ($adminPass !== $adminPass2) {
            $error = '两次密码输入不一致';
        } else {
            $install = $_SESSION['install'] ?? [];
            
            if (empty($install['db_host'])) {
                $error = '安装信息丢失，请重新开始安装';
            } else {
                $mysqli = new mysqli(
                    $install['db_host'], 
                    $install['db_user'], 
                    $install['db_pass'], 
                    $install['db_name'],
                    $install['db_port']
                );
                
                if ($mysqli->connect_error) {
                    $error = '数据库连接失败: ' . $mysqli->connect_error;
                } else {
                    // 检查表是否存在
                    $tableCheck = $mysqli->query("SHOW TABLES LIKE 'admins'");
                    if ($tableCheck->num_rows === 0) {
                        $error = '数据表不存在，请返回上一步重新导入数据库';
                    } else {
                        // 创建管理员
                        $hashedPass = password_hash($adminPass, PASSWORD_DEFAULT);
                        $stmt = $mysqli->prepare("INSERT INTO admins (username, password, created_at, updated_at) VALUES (?, ?, NOW(), NOW())");
                        
                        if ($stmt === false) {
                            $error = '准备 SQL 语句失败: ' . $mysqli->error;
                        } else {
                            $stmt->bind_param('ss', $adminUser, $hashedPass);
                            
                            if ($stmt->execute()) {
                                $_SESSION['install']['admin_user'] = $adminUser;
                                $stmt->close();
                                $mysqli->close();
                                header('Location: install.php?step=5');
                                exit;
                            } else {
                                $error = '创建管理员失败: ' . $stmt->error;
                            }
                            $stmt->close();
                        }
                    }
                    $mysqli->close();
                }
            }
        }
    }
    
    // 步骤5: 完成安装
    if ($step === 5) {
        $install = $_SESSION['install'] ?? [];
        
        // 生成配置文件
        $configContent = "<?php
/**
 * 数字人 SaaS 系统配置文件
 * 生成时间: " . date('Y-m-d H:i:s') . "
 */

return [
    'database' => [
        'host' => '{$install['db_host']}',
        'port' => {$install['db_port']},
        'username' => '{$install['db_user']}',
        'password' => '{$install['db_pass']}',
        'dbname' => '{$install['db_name']}',
        'charset' => 'utf8mb4'
    ],
    
    'app' => [
        'name' => '数字人 AI 助理',
        'debug' => false,
        'timezone' => 'Asia/Shanghai',
        'secret_key' => '" . bin2hex(random_bytes(32)) . "'
    ],
    
    'paths' => [
        'storage' => __DIR__ . '/storage',
        'audio' => __DIR__ . '/storage/audio',
        'logs' => __DIR__ . '/storage/logs'
    ]
];
";
        
        if (file_put_contents(ROOT_PATH . '/config.php', $configContent)) {
            // 创建必要目录
            @mkdir(ROOT_PATH . '/storage/audio', 0755, true);
            @mkdir(ROOT_PATH . '/storage/logs', 0755, true);
            
            // 清除安装 session
            unset($_SESSION['install']);
            
            $success = '安装成功！';
        } else {
            $error = '配置文件写入失败，请检查目录权限';
        }
    }
}

// 环境检查函数
function checkEnvironment() {
    $checks = [];
    
    $checks['php_version'] = [
        'name' => 'PHP 版本 >= 8.0',
        'pass' => version_compare(PHP_VERSION, '8.0.0', '>='),
        'value' => PHP_VERSION
    ];
    
    $extensions = ['mysqli', 'curl', 'json', 'mbstring', 'openssl'];
    foreach ($extensions as $ext) {
        $checks["ext_{$ext}"] = [
            'name' => "PHP 扩展: {$ext}",
            'pass' => extension_loaded($ext),
            'value' => extension_loaded($ext) ? '已安装' : '未安装'
        ];
    }
    
    $checks['storage_writable'] = [
        'name' => 'storage 目录可写',
        'pass' => is_writable(ROOT_PATH) || @mkdir(ROOT_PATH . '/storage', 0755),
        'value' => is_writable(ROOT_PATH) ? '可写' : '不可写'
    ];
    
    return $checks;
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>安装向导 - 数字人 SaaS 系统</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'PingFang SC', 'Hiragino Sans GB', 'Microsoft YaHei', sans-serif;
            background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }
        .wizard {
            background: white;
            border-radius: 20px;
            box-shadow: 0 25px 80px rgba(0,0,0,0.25);
            width: 100%;
            max-width: 640px;
            overflow: hidden;
        }
        .wizard-header {
            background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
            color: white;
            padding: 40px 30px;
            text-align: center;
        }
        .wizard-header .logo-icon {
            width: 70px;
            height: 70px;
            margin: 0 auto 20px;
            background: rgba(255,255,255,0.15);
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 32px;
        }
        .wizard-header h1 { font-size: 26px; font-weight: 600; margin-bottom: 8px; }
        .wizard-header p { opacity: 0.85; font-size: 15px; }
        
        .steps {
            display: flex;
            justify-content: center;
            padding: 24px 20px;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            gap: 8px;
            flex-wrap: wrap;
        }
        .step-item {
            display: flex;
            align-items: center;
            padding: 8px 16px;
            font-size: 13px;
            color: #94a3b8;
            background: white;
            border-radius: 30px;
            border: 1px solid #e2e8f0;
        }
        .step-item.active { color: #6366f1; font-weight: 600; border-color: #6366f1; background: #eef2ff; }
        .step-item.done { color: #10b981; border-color: #10b981; background: #ecfdf5; }
        .step-num {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            background: #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 8px;
            font-size: 12px;
            font-weight: 600;
        }
        .step-item.active .step-num { background: #6366f1; color: white; }
        .step-item.done .step-num { background: #10b981; color: white; }
        
        .wizard-body { padding: 36px; }
        
        .alert {
            padding: 14px 18px;
            border-radius: 10px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 14px;
        }
        .alert-error { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; }
        .alert-success { background: #ecfdf5; color: #059669; border: 1px solid #a7f3d0; }
        
        .form-group { margin-bottom: 22px; }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #1e293b;
            font-size: 14px;
        }
        .form-group input {
            width: 100%;
            padding: 14px 16px;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            font-size: 15px;
            transition: all 0.2s;
            background: #f8fafc;
        }
        .form-group input:focus {
            outline: none;
            border-color: #6366f1;
            background: white;
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
        }
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }
        
        .check-list { list-style: none; }
        .check-list li {
            padding: 14px 16px;
            margin-bottom: 8px;
            background: #f8fafc;
            border-radius: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 14px;
        }
        .check-pass { color: #10b981; font-weight: 500; }
        .check-fail { color: #ef4444; font-weight: 500; }
        
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 14px 28px;
            border: none;
            border-radius: 10px;
            font-size: 15px;
            font-weight: 500;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.2s;
        }
        .btn-primary {
            background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
            color: white;
            box-shadow: 0 4px 14px rgba(99, 102, 241, 0.3);
        }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(99, 102, 241, 0.4); }
        .btn-primary:disabled { opacity: 0.5; cursor: not-allowed; transform: none; }
        .btn-secondary { background: #f1f5f9; color: #475569; }
        .btn-secondary:hover { background: #e2e8f0; }
        
        .wizard-footer {
            padding: 20px 36px;
            background: #f8fafc;
            display: flex;
            justify-content: space-between;
            border-top: 1px solid #e2e8f0;
        }
        
        .welcome-icon { font-size: 64px; margin-bottom: 24px; }
        .success-box { text-align: center; padding: 50px 20px; }
        .success-icon { 
            width: 90px; height: 90px; 
            background: #ecfdf5; 
            border-radius: 50%; 
            display: flex; 
            align-items: center; 
            justify-content: center;
            margin: 0 auto 24px;
            font-size: 40px;
            color: #10b981;
        }
    </style>
</head>
<body>
    <div class="wizard">
        <div class="wizard-header">
            <div class="logo-icon"><i class="fa-solid fa-robot"></i></div>
            <h1>数字人 SaaS 系统</h1>
            <p>安装向导</p>
        </div>
        
        <div class="steps">
            <div class="step-item <?= $step === 1 ? 'active' : ($step > 1 ? 'done' : '') ?>">
                <span class="step-num"><?= $step > 1 ? '<i class="fa-solid fa-check"></i>' : '1' ?></span> 欢迎
            </div>
            <div class="step-item <?= $step === 2 ? 'active' : ($step > 2 ? 'done' : '') ?>">
                <span class="step-num"><?= $step > 2 ? '<i class="fa-solid fa-check"></i>' : '2' ?></span> 环境
            </div>
            <div class="step-item <?= $step === 3 ? 'active' : ($step > 3 ? 'done' : '') ?>">
                <span class="step-num"><?= $step > 3 ? '<i class="fa-solid fa-check"></i>' : '3' ?></span> 数据库
            </div>
            <div class="step-item <?= $step === 4 ? 'active' : ($step > 4 ? 'done' : '') ?>">
                <span class="step-num"><?= $step > 4 ? '<i class="fa-solid fa-check"></i>' : '4' ?></span> 管理员
            </div>
            <div class="step-item <?= $step === 5 ? 'active' : '' ?>">
                <span class="step-num">5</span> 完成
            </div>
        </div>
        
        <div class="wizard-body">
            <?php if ($error): ?>
                <div class="alert alert-error"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            
            <!-- 步骤1: 欢迎 -->
            <?php if ($step === 1): ?>
                <div style="text-align:center;">
                    <div class="welcome-icon"><i class="fa-solid fa-wand-magic-sparkles" style="color:#6366f1;"></i></div>
                    <h2>欢迎使用数字人 SaaS 系统</h2>
                    <p style="margin:20px 0; color:#64748b; line-height:1.8;">
                        这是一个可私有化部署的数字人交互系统，<br>
                        支持语音识别、AI对话、语音合成和 Live2D 数字人形象。
                    </p>
                    <div style="background:#f8fafc; padding:24px; border-radius:12px; text-align:left; margin:24px 0; border:1px solid #e2e8f0;">
                        <strong style="color:#1e293b;"><i class="fa-solid fa-star" style="color:#6366f1;"></i> 主要功能：</strong>
                        <ul style="margin:14px 0 0 0; line-height:2.2; list-style:none;">
                            <li><i class="fa-solid fa-microphone" style="color:#6366f1; width:20px;"></i> 语音交互（阿里云/火山引擎/OpenAI）</li>
                            <li><i class="fa-solid fa-brain" style="color:#8b5cf6; width:20px;"></i> AI 对话（DeepSeek/GPT）</li>
                            <li><i class="fa-solid fa-user-astronaut" style="color:#6366f1; width:20px;"></i> Live2D 数字人形象</li>
                            <li><i class="fa-solid fa-bolt" style="color:#8b5cf6; width:20px;"></i> WebSocket 实时通信</li>
                        </ul>
                    </div>
                </div>
                <div class="wizard-footer">
                    <span></span>
                    <a href="install.php?step=2" class="btn btn-primary"><i class="fa-solid fa-arrow-right"></i> 开始安装</a>
                </div>
            <?php endif; ?>
            
            <!-- 步骤2: 环境检查 -->
            <?php if ($step === 2): 
                $checks = checkEnvironment();
                $allPass = !in_array(false, array_column($checks, 'pass'));
            ?>
                <h2 style="margin-bottom:20px;"><i class="fa-solid fa-magnifying-glass" style="color:#6366f1;"></i> 环境检查</h2>
                <ul class="check-list">
                    <?php foreach ($checks as $check): ?>
                        <li>
                            <span><?= $check['name'] ?></span>
                            <span class="<?= $check['pass'] ? 'check-pass' : 'check-fail' ?>">
                                <i class="fa-solid <?= $check['pass'] ? 'fa-circle-check' : 'fa-circle-xmark' ?>"></i> <?= $check['value'] ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <form method="post">
                    <div class="wizard-footer">
                        <a href="install.php?step=1" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> 上一步</a>
                        <button type="submit" class="btn btn-primary" <?= $allPass ? '' : 'disabled' ?>>
                            下一步 <i class="fa-solid fa-arrow-right"></i>
                        </button>
                    </div>
                </form>
            <?php endif; ?>
            
            <!-- 步骤3: 数据库配置 -->
            <?php if ($step === 3): ?>
                <h2 style="margin-bottom:20px;"><i class="fa-solid fa-database" style="color:#6366f1;"></i> 数据库配置</h2>
                <form method="post">
                    <div class="form-row">
                        <div class="form-group">
                            <label>数据库主机</label>
                            <input type="text" name="db_host" value="localhost" required>
                        </div>
                        <div class="form-group">
                            <label>端口</label>
                            <input type="number" name="db_port" value="3306" required>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>用户名</label>
                            <input type="text" name="db_user" value="root" required>
                        </div>
                        <div class="form-group">
                            <label>密码</label>
                            <input type="password" name="db_pass">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>数据库名</label>
                        <input type="text" name="db_name" value="digital_human" required>
                        <small style="color:#94a3b8;">如不存在将自动创建</small>
                    </div>
                    <div class="wizard-footer">
                        <a href="install.php?step=2" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> 上一步</a>
                        <button type="submit" class="btn btn-primary">下一步 <i class="fa-solid fa-arrow-right"></i></button>
                    </div>
                </form>
            <?php endif; ?>
            
            <!-- 步骤4: 管理员账号 -->
            <?php if ($step === 4): ?>
                <h2 style="margin-bottom:20px;"><i class="fa-solid fa-user-shield" style="color:#6366f1;"></i> 创建管理员</h2>
                <form method="post">
                    <div class="form-group">
                        <label>管理员用户名</label>
                        <input type="text" name="admin_user" value="admin" required minlength="3">
                    </div>
                    <div class="form-group">
                        <label>密码</label>
                        <input type="password" name="admin_pass" required minlength="6">
                    </div>
                    <div class="form-group">
                        <label>确认密码</label>
                        <input type="password" name="admin_pass2" required minlength="6">
                    </div>
                    <div class="wizard-footer">
                        <a href="install.php?step=3" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> 上一步</a>
                        <button type="submit" class="btn btn-primary">下一步 <i class="fa-solid fa-arrow-right"></i></button>
                    </div>
                </form>
            <?php endif; ?>
            
            <!-- 步骤5: 完成 -->
            <?php if ($step === 5): ?>
                <?php if ($success): ?>
                    <div class="success-box">
                        <div class="success-icon"><i class="fa-solid fa-circle-check"></i></div>
                        <h2 style="margin:20px 0; color:#1e293b;">安装完成！</h2>
                        <p style="color:#64748b; margin-bottom:30px;">
                            系统已成功安装，请进入后台配置语音服务后开始使用。
                        </p>
                        <div style="display:flex; justify-content:center; gap:16px;">
                            <a href="index.php" class="btn btn-secondary"><i class="fa-solid fa-home"></i> 进入前台</a>
                            <a href="admin.php" class="btn btn-primary"><i class="fa-solid fa-cog"></i> 进入后台</a>
                        </div>
                        <p style="margin-top:30px; color:#94a3b8; font-size:14px;">
                            启动 WebSocket 服务: <code style="background:#f1f5f9; padding:4px 10px; border-radius:6px; color:#6366f1;">php server.php start</code>
                        </p>
                    </div>
                <?php else: ?>
                    <h2 style="margin-bottom:20px;"><i class="fa-solid fa-gear" style="color:#6366f1;"></i> 生成配置</h2>
                    <p style="margin-bottom:20px; color:#64748b;">点击完成安装按钮生成配置文件。</p>
                    <form method="post">
                        <div class="wizard-footer">
                            <a href="install.php?step=4" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> 上一步</a>
                            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> 完成安装</button>
                        </div>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
