<?php
/**
 * 数字人 SaaS 系统 - 主入口
 */

define('ROOT_PATH', __DIR__);

// 检查是否已安装
if (!file_exists(ROOT_PATH . '/config.php')) {
    header('Location: install.php');
    exit;
}

$config = require ROOT_PATH . '/config.php';
$siteName = $config['app']['name'] ?? '数字人 AI 助理';
$wsPort = $config['websocket']['port'] ?? 8282;
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($siteName) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <!-- 字体图标 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <!-- Live2D 依赖 (国内CDN) -->
    <script src="https://cdn.staticfile.org/pixi.js/7.2.4/pixi.min.js"></script>
    <script src="https://cubism.live2d.com/sdk-web/cubismcore/live2dcubismcore.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/pixi-live2d-display@0.4.0/dist/index.min.js"></script>
</head>
<body>
    <div class="app-wrapper">
        <div class="live-chat-container">
            <!-- 数字人形象区域 -->
            <div class="avatar-section">
                <div class="avatar-background"></div>
                <canvas id="live2dCanvas" class="live2d-canvas" style="display:none;"></canvas>
                <canvas id="avatarCanvas" class="avatar-canvas"></canvas>
                
                <!-- 状态指示器 -->
                <div class="status-indicator" id="statusIndicator">
                    <span class="status-dot"></span>
                    <span class="status-text">连接中...</span>
                </div>
                
                <!-- 字幕显示 -->
                <div class="subtitle-overlay" id="subtitle" style="display: none;"></div>
            </div>
            
            <!-- 对话区域 -->
            <div class="chat-section">
                <div class="chat-header">
                    <div class="header-left">
                        <div class="avatar-small"><i class="fa-solid fa-robot"></i></div>
                        <div class="header-info">
                            <h2><?= htmlspecialchars($siteName) ?></h2>
                            <span class="header-status">在线</span>
                        </div>
                    </div>
                    <div class="header-actions">
                        <button class="action-btn" onclick="clearHistory()" title="清除对话"><i class="fa-solid fa-trash-can"></i></button>
                        <a href="admin.php" class="action-btn" title="设置"><i class="fa-solid fa-gear"></i></a>
                    </div>
                </div>
                
                <div class="chat-messages" id="messagesContainer">
                    <div class="welcome-message">
                        <div class="welcome-icon"><i class="fa-solid fa-comments"></i></div>
                        <h3>欢迎使用 AI 数字人助理</h3>
                        <p>你可以通过文字或语音与我交流</p>
                        <div class="welcome-tips">
                            <span><i class="fa-solid fa-keyboard"></i> 输入文字发送</span>
                            <span><i class="fa-solid fa-microphone"></i> 按住麦克风说话</span>
                        </div>
                    </div>
                </div>
            
            <!-- 输入区域 -->
            <div class="chat-input-area">
                <div class="input-tips" id="inputTips">
                    <i class="fa-solid fa-circle-info"></i> 按住麦克风按钮说话，或直接输入文字
                </div>
                <div class="input-wrapper">
                    <button
                        class="voice-btn"
                        id="voiceBtn"
                        onmousedown="startRecording()"
                        onmouseup="stopRecording()"
                        ontouchstart="startRecording(); event.preventDefault();"
                        ontouchend="stopRecording(); event.preventDefault();"
                        title="按住说话"
                    >
                        <i class="fa-solid fa-microphone mic-icon"></i>
                        <div class="recording-wave" style="display: none;">
                            <span></span><span></span><span></span><span></span><span></span>
                        </div>
                    </button>
                    
                    <input
                        type="text"
                        id="messageInput"
                        placeholder="输入您想说的话..."
                        onkeyup="if(event.key==='Enter') sendTextMessage()"
                    />
                    
                    <button class="send-btn" onclick="sendTextMessage()" title="发送">
                        <i class="fa-solid fa-paper-plane"></i>
                    </button>
                </div>
            <!-- 登录/注册 弹窗 -->
            <div id="auth-modal" style="position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.7); display:flex; justify-content:center; align-items:center; z-index:9999;">
                <div style="background:white; padding:20px; border-radius:10px; width:300px; text-align:center;">
                    <h2 id="modal-title">请登录</h2>
                    <input type="text" id="username" placeholder="用户名" style="width:100%; margin-bottom:10px; padding:8px;">
                    <input type="password" id="password" placeholder="密码" style="width:100%; margin-bottom:10px; padding:8px;">
        
                    <button onclick="handleAuth()" id="auth-btn" style="width:100%; padding:10px; background:#007bff; color:white; border:none; cursor:pointer;">登录</button>
        
                    <p style="margin-top:10px; font-size:12px;">
                        <span id="toggle-text">没有账号？</span> 
                        <a href="#" onclick="toggleMode()" id="toggle-link">去注册</a>
                    </p>
                </div>
            </div>

            <!-- 用户信息展示 (放在原本的聊天界面角落) -->
            <div id="user-info" style="position:absolute; top:10px; right:10px; color:white; display:none; z-index:100;">
                当前用户: <span id="current-username"></span> 
                <button onclick="logout()" style="font-size:12px;">退出</button>
            </div>
            </div>
        </div>
    </div>
    </div>

    <script>
        // ==================== 配置 ====================
        // 根据当前协议自动选择 ws 或 wss
        const wsProtocol = window.location.protocol === 'https:' ? 'wss:' : 'ws:';
        // 如果是 HTTPS，使用 /wss 路径通过 Nginx 代理；否则直接连接端口
        const WS_URL = window.location.protocol === 'https:' 
            ? 'wss://' + window.location.host + '/wss'
            : 'ws://' + window.location.hostname + ':<?= $wsPort ?>';
        
        console.log('[WebSocket] 连接地址:', WS_URL);
        
        // ==================== 状态变量 ====================
        let ws = null;
        let isConnected = false;
        let isRecording = false;
        let isProcessing = false;
        let mediaRecorder = null;
        let audioChunks = [];
        let audioContext = null;        // 用于播放音频
        let recordingContext = null;    // 用于录音
        let live2dModel = null;
        //新增登录状态变量
        let isLoginMode = true; 
        let currentUser = null; 
        
        // 动态头像状态
        let avatarState = {
            isSpeaking: false,
            mouthOpen: 0,
            eyeOpen: 1,
            headTilt: 0,
            breathPhase: 0,
            blinkTimer: 0,
            expression: 'normal' // normal, happy, thinking
        };
        
        // ==================== DOM 元素 ====================
        const statusIndicator = document.getElementById('statusIndicator');
        const messagesContainer = document.getElementById('messagesContainer');
        const messageInput = document.getElementById('messageInput');
        const voiceBtn = document.getElementById('voiceBtn');
        const subtitle = document.getElementById('subtitle');
        const inputTips = document.getElementById('inputTips');
        
        //==================== 用户认证逻辑【新增】====================
        
        // 切换 登录/注册 模式
        function toggleMode() {
            isLoginMode = !isLoginMode;
            document.getElementById('modal-title').innerText = isLoginMode ? "请登录" : "用户注册";
            document.getElementById('auth-btn').innerText = isLoginMode ? "登录" : "注册";
            document.getElementById('toggle-text').innerText = isLoginMode ? "没有账号？" : "已有账号？";
            document.getElementById('toggle-link').innerText = isLoginMode ? "去注册" : "去登录";
        }

        // 处理登录/注册提交
        async function handleAuth() {
            const usernameInput = document.getElementById('username');
            const passwordInput = document.getElementById('password');
            const username = usernameInput.value.trim();
            const password = passwordInput.value.trim();
            
            // 注意：这里 URL 用的是 api.php/auth/... 路径风格，对应你的 PHP 路由逻辑
            const route = isLoginMode ? 'api.php/auth/login' : 'api.php/auth/register';

            if(!username || !password) return alert('请输入完整信息');

            try {
                const res = await fetch(route, {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({username, password})
                });
                const data = await res.json();

                if (data.success) {
                    if (!isLoginMode) { // 注册成功
                        alert('注册成功，请登录');
                        toggleMode(); // 切回登录界面
                        usernameInput.value = username; // 自动填入用户名
                        passwordInput.value = '';
                    } else {
                        // 登录成功
                        showUser(data.user);
                        // 【重要】登录成功后，才连接 WebSocket
                        if(!ws || ws.readyState !== WebSocket.OPEN) {
                            connectWebSocket(); 
                        }
                    }
                } else {
                    alert(data.message || '操作失败');
                }
            } catch (e) {
                console.error(e);
                alert('请求错误');
            }
        }

        // 显示用户界面，隐藏登录框
        function showUser(user) {
            currentUser = user;
            document.getElementById('auth-modal').style.display = 'none';
            document.getElementById('user-info').style.display = 'block';
            document.getElementById('current-username').innerText = user.username;
        }

        // 退出登录
        async function logout() {
            await fetch('api.php/auth/logout');
            location.reload(); 
        }

        // ==================== WebSocket 连接 ====================
        function connectWebSocket() {
            updateStatus('connecting', '连接中...');
            
            ws = new WebSocket(WS_URL);
            
            ws.onopen = () => {
                console.log('[WebSocket] 已连接');
                isConnected = true;
                updateStatus('connected', '已就绪');
            };
            
            ws.onmessage = (event) => {
                handleMessage(JSON.parse(event.data));
            };
            
            ws.onclose = () => {
                console.log('[WebSocket] 连接关闭');
                isConnected = false;
                updateStatus('disconnected', '未连接');
                // 3秒后重连
                setTimeout(connectWebSocket, 3000);
            };
            
            ws.onerror = (error) => {
                console.error('[WebSocket] 错误:', error);
                updateStatus('disconnected', '连接失败');
            };
        }
        
        function handleMessage(data) {
            console.log('[消息]', data);
            
            switch (data.type) {
                case 'connected':
                    console.log('Client ID:', data.client_id);
                    break;
                    
                case 'processing':
                    // 处理中状态
                    if (data.stage === 'asr') {
                        updateStatus('processing', '识别中...');
                        inputTips.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> 正在识别语音...';
                    } else if (data.stage === 'llm') {
                        updateStatus('processing', '思考中...');
                        inputTips.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> AI 正在思考...';
                    } else if (data.stage === 'tts') {
                        updateStatus('processing', '合成中...');
                        inputTips.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> 正在合成语音...';
                        // 显示回复文本
                        if (data.reply_text) {
                            subtitle.textContent = data.reply_text;
                            subtitle.style.display = 'block';
                        }
                    }
                    break;
                    
                case 'asr_result':
                    // 语音识别结果
                    addMessage('user', data.text);
                    updateStatus('processing', '思考中...');
                    inputTips.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> AI 正在思考...';
                    break;
                    
                case 'reply':
                    // 完整回复（文本消息）
                    isProcessing = false;
                    addMessage('assistant', data.reply_text);
                    
                    // 播放音频
                    if (data.audio_data) {
                        playAudioFromBase64(data.audio_data, data.audio_format || 'mp3');
                    } else if (data.audio_url) {
                        playAudioWithLipSync(data.audio_url);
                    }
                    
                    updateStatus('connected', '已就绪');
                    inputTips.innerHTML = '<i class="fa-solid fa-circle-info"></i> 按住麦克风按钮说话，或直接输入文字';
                    subtitle.style.display = 'none';
                    break;
                    
                case 'audio_reply':
                    // 完整回复（语音消息，兼容旧格式）
                    isProcessing = false;
                    addMessage('assistant', data.text);
                    
                    if (data.audio_url) {
                        playAudioWithLipSync(data.audio_url);
                    }
                    
                    updateStatus('connected', '已就绪');
                    inputTips.innerHTML = '<i class="fa-solid fa-circle-info"></i> 按住麦克风按钮说话，或直接输入文字';
                    break;
                    
                case 'cleared':
                    messagesContainer.innerHTML = '<div class="welcome-message"><div class="welcome-icon"><i class="fa-solid fa-hand" style="color:#6366f1;"></i></div><h3>对话已清除</h3><p>重新开始吧！</p></div>';
                    break;
                    
                case 'error':
                    console.error('[服务器错误]', data.message);
                    isProcessing = false;
                    updateStatus('connected', '已就绪');
                    inputTips.innerHTML = '<i class="fa-solid fa-circle-exclamation" style="color:#ef4444;"></i> ' + data.message;
                    setTimeout(() => {
                        inputTips.innerHTML = '<i class="fa-solid fa-circle-info"></i> 按住麦克风按钮说话，或直接输入文字';
                    }, 5000);
                    break;
                    
                case 'pong':
                    // 心跳响应
                    break;
                    
                default:
                    console.log('[未知消息类型]', data.type);
            }
        }
        
        // ==================== 消息处理 ====================
        function addMessage(role, content) {
            const msgDiv = document.createElement('div');
            msgDiv.className = 'message ' + role;
            
            const avatarIcon = role === 'user' ? '<i class="fa-solid fa-user"></i>' : '<i class="fa-solid fa-robot"></i>';
            const time = new Date().toLocaleTimeString('zh-CN', { hour: '2-digit', minute: '2-digit' });
            
            msgDiv.innerHTML = `
                <div class="message-avatar">${avatarIcon}</div>
                <div class="message-content">
                    <div class="message-bubble">
                        <p>${escapeHtml(content)}</p>
                    </div>
                    <span class="message-time">${time}</span>
                </div>
            `;
            
            // 移除欢迎消息
            const welcome = messagesContainer.querySelector('.welcome-message');
            if (welcome) welcome.remove();
            
            messagesContainer.appendChild(msgDiv);
            messagesContainer.scrollTop = messagesContainer.scrollHeight;
        }
        
        function sendTextMessage() {
            const text = messageInput.value.trim();
            if (!text || !isConnected || isProcessing) return;
            
            messageInput.value = '';
            addMessage('user', text);
            
            isProcessing = true;
            updateStatus('processing', '思考中...');
            inputTips.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> AI 正在思考...';
            
            ws.send(JSON.stringify({
                type: 'text',
                text: text
            }));
        }
        
        function clearHistory() {
            if (!isConnected) return;
            ws.send(JSON.stringify({ type: 'clear' }));
        }
        
        // ==================== 录音功能（使用 PCM 格式）====================
        let recordingStream = null;
        let recordingSource = null;
        let recordingProcessor = null;
        let pcmData = [];
        const SAMPLE_RATE = 16000; // 阿里云推荐采样率
        
        async function startRecording() {
            if (!isConnected || isProcessing) return;
            
            // 检查是否支持 getUserMedia
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                showMicError('您的浏览器不支持录音功能，请使用 Chrome/Edge/Safari 浏览器');
                return;
            }
            
            // 检查是否是安全上下文（HTTPS 或 localhost）
            if (!window.isSecureContext) {
                showMicError('麦克风功能需要 HTTPS 安全连接，请使用 HTTPS 访问或在 localhost 测试');
                return;
            }
            
            try {
                recordingStream = await navigator.mediaDevices.getUserMedia({ 
                    audio: {
                        echoCancellation: true,
                        noiseSuppression: true,
                        autoGainControl: true,
                        sampleRate: SAMPLE_RATE
                    } 
                });
                
                // 使用独立的 AudioContext 用于录音
                recordingContext = new (window.AudioContext || window.webkitAudioContext)({
                    sampleRate: SAMPLE_RATE
                });
                recordingSource = recordingContext.createMediaStreamSource(recordingStream);
                
                // 创建处理节点（兼容旧版浏览器）
                const bufferSize = 4096;
                recordingProcessor = recordingContext.createScriptProcessor(bufferSize, 1, 1);
                
                pcmData = [];
                
                recordingProcessor.onaudioprocess = (e) => {
                    if (!isRecording) return;
                    const inputData = e.inputBuffer.getChannelData(0);
                    // 复制 Float32 数据
                    pcmData.push(new Float32Array(inputData));
                };
                
                recordingSource.connect(recordingProcessor);
                recordingProcessor.connect(recordingContext.destination);
                
                isRecording = true;
                
                voiceBtn.classList.add('recording');
                voiceBtn.querySelector('.mic-icon').style.opacity = '0';
                voiceBtn.querySelector('.recording-wave').style.display = 'flex';
                
                updateStatus('recording', '正在听...');
                inputTips.innerHTML = '<span class="recording-dot"></span> 正在录音...松开发送';
                
            } catch (error) {
                console.error('录音失败:', error);
                
                let errorMsg = '无法访问麦克风';
                
                if (error.name === 'NotAllowedError' || error.name === 'PermissionDeniedError') {
                    errorMsg = '麦克风权限被拒绝，请在浏览器设置中允许麦克风访问';
                } else if (error.name === 'NotFoundError' || error.name === 'DevicesNotFoundError') {
                    errorMsg = '未检测到麦克风设备，请检查设备连接';
                } else if (error.name === 'NotReadableError' || error.name === 'TrackStartError') {
                    errorMsg = '麦克风被其他程序占用，请关闭其他录音程序';
                } else if (error.name === 'OverconstrainedError') {
                    errorMsg = '麦克风不支持当前配置';
                } else if (error.name === 'SecurityError') {
                    errorMsg = '安全限制：请使用 HTTPS 访问';
                }
                
                showMicError(errorMsg);
            }
        }
        
        function showMicError(message) {
            inputTips.innerHTML = '<i class="fa-solid fa-circle-exclamation" style="color:#ef4444;"></i> ' + message;
            
            // 5秒后恢复
            setTimeout(() => {
                inputTips.innerHTML = '<i class="fa-solid fa-circle-info"></i> 按住麦克风按钮说话，或直接输入文字';
            }, 5000);
        }
        
        function stopRecording() {
            if (!isRecording) return;
            
            isRecording = false;
            
            // 停止处理节点
            if (recordingProcessor) {
                recordingProcessor.disconnect();
                recordingProcessor = null;
            }
            if (recordingSource) {
                recordingSource.disconnect();
                recordingSource = null;
            }
            
            // 停止媒体流
            if (recordingStream) {
                recordingStream.getTracks().forEach(track => track.stop());
                recordingStream = null;
            }
            
            voiceBtn.classList.remove('recording');
            voiceBtn.querySelector('.mic-icon').style.opacity = '1';
            voiceBtn.querySelector('.recording-wave').style.display = 'none';
            
            // 如果有录音数据，转换并发送
            if (pcmData.length > 0 && ws && ws.readyState === WebSocket.OPEN) {
                isProcessing = true;
                updateStatus('processing', '识别中...');
                inputTips.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> 正在识别语音...';
                
                // 合并所有 PCM 数据
                const totalLength = pcmData.reduce((acc, chunk) => acc + chunk.length, 0);
                const mergedPcm = new Float32Array(totalLength);
                let offset = 0;
                for (const chunk of pcmData) {
                    mergedPcm.set(chunk, offset);
                    offset += chunk.length;
                }
                
                // 转换为 16-bit PCM WAV
                const wavBuffer = float32ToWav(mergedPcm, SAMPLE_RATE);
                
                console.log('[录音] WAV 大小:', wavBuffer.byteLength, '字节, 时长约:', (mergedPcm.length / SAMPLE_RATE).toFixed(1), '秒');
                
                // 发送 WAV 数据
                ws.send(wavBuffer);
                
                pcmData = [];
            }
            
            // 关闭录音的 AudioContext
            if (recordingContext && recordingContext.state !== 'closed') {
                recordingContext.close().catch(() => {});
                recordingContext = null;
            }
        }
        
        // Float32 PCM 转 WAV 格式
        function float32ToWav(samples, sampleRate) {
            const buffer = new ArrayBuffer(44 + samples.length * 2);
            const view = new DataView(buffer);
            
            // WAV 头部
            writeString(view, 0, 'RIFF');
            view.setUint32(4, 36 + samples.length * 2, true);
            writeString(view, 8, 'WAVE');
            writeString(view, 12, 'fmt ');
            view.setUint32(16, 16, true); // Subchunk1Size
            view.setUint16(20, 1, true); // PCM 格式
            view.setUint16(22, 1, true); // 单声道
            view.setUint32(24, sampleRate, true);
            view.setUint32(28, sampleRate * 2, true); // ByteRate
            view.setUint16(32, 2, true); // BlockAlign
            view.setUint16(34, 16, true); // BitsPerSample
            writeString(view, 36, 'data');
            view.setUint32(40, samples.length * 2, true);
            
            // PCM 数据
            let offset = 44;
            for (let i = 0; i < samples.length; i++, offset += 2) {
                let s = Math.max(-1, Math.min(1, samples[i]));
                view.setInt16(offset, s < 0 ? s * 0x8000 : s * 0x7FFF, true);
            }
            
            return buffer;
        }
        
        function writeString(view, offset, string) {
            for (let i = 0; i < string.length; i++) {
                view.setUint8(offset + i, string.charCodeAt(i));
            }
        }
        
        // ==================== 音频播放与口型同步 ====================
        async function playAudioWithLipSync(audioUrl) {
            updateStatus('speaking', '正在说话...');
            setAvatarSpeaking(true);
            
            try {
                if (!audioContext) {
                    audioContext = new (window.AudioContext || window.webkitAudioContext)();
                }
                
                const response = await fetch(audioUrl);
                const arrayBuffer = await response.arrayBuffer();
                const audioBuffer = await audioContext.decodeAudioData(arrayBuffer);
                
                const analyser = audioContext.createAnalyser();
                analyser.fftSize = 256;
                const bufferLength = analyser.frequencyBinCount;
                const dataArray = new Uint8Array(bufferLength);
                
                const source = audioContext.createBufferSource();
                source.buffer = audioBuffer;
                source.connect(analyser);
                analyser.connect(audioContext.destination);
                
                source.start(0);
                
                // 口型同步
                let animationId;
                const updateLipSync = () => {
                    analyser.getByteFrequencyData(dataArray);
                    
                    let sum = 0;
                    for (let i = 0; i < bufferLength; i++) {
                        sum += dataArray[i];
                    }
                    const average = sum / bufferLength;
                    const mouthOpen = Math.min(1, average / 128);
                    
                    // 更新动态头像口型
                    avatarState.mouthOpen = mouthOpen;
                    
                    // 更新 Live2D 口型
                    if (live2dModel && live2dModel.internalModel) {
                        try {
                            live2dModel.internalModel.coreModel.setParameterValueById('ParamMouthOpenY', mouthOpen);
                        } catch (e) {}
                    }
                    
                    animationId = requestAnimationFrame(updateLipSync);
                };
                
                updateLipSync();
                
                source.onended = () => {
                    cancelAnimationFrame(animationId);
                    subtitle.style.display = 'none';
                    updateStatus('connected', '已就绪');
                    setAvatarSpeaking(false);
                    
                    // 重置口型
                    avatarState.mouthOpen = 0;
                    if (live2dModel && live2dModel.internalModel) {
                        try {
                            live2dModel.internalModel.coreModel.setParameterValueById('ParamMouthOpenY', 0);
                        } catch (e) {}
                    }
                };
                
            } catch (error) {
                console.error('音频播放失败:', error);
                subtitle.style.display = 'none';
                updateStatus('connected', '已就绪');
                setAvatarSpeaking(false);
            }
        }
        
        // 从 Base64 播放音频
        async function playAudioFromBase64(base64Data, format = 'mp3') {
            try {
                // 将 Base64 转为 ArrayBuffer
                const binaryString = atob(base64Data);
                const len = binaryString.length;
                const bytes = new Uint8Array(len);
                for (let i = 0; i < len; i++) {
                    bytes[i] = binaryString.charCodeAt(i);
                }
                
                // 创建 Blob URL
                const blob = new Blob([bytes], { type: 'audio/' + format });
                const audioUrl = URL.createObjectURL(blob);
                
                // 使用已有的播放函数
                await playAudioWithLipSync(audioUrl);
                
                // 播放完成后释放 URL
                URL.revokeObjectURL(audioUrl);
            } catch (error) {
                console.error('Base64 音频播放失败:', error);
                updateStatus('connected', '已就绪');
            }
        }
        
        // ==================== Live2D 初始化 ====================
        async function initLive2D() {
            const canvas = document.getElementById('live2dCanvas');
            const avatarCanvas = document.getElementById('avatarCanvas');
            
            // 先尝试加载 Live2D
            if (canvas && window.PIXI && window.PIXI.live2d) {
                try {
                    const modelUrl = 'assets/live2d/default/model.json';
                    const checkResponse = await fetch(modelUrl, { method: 'HEAD' }).catch(() => null);
                    
                    if (checkResponse && checkResponse.ok) {
                        const app = new PIXI.Application({
                            view: canvas,
                            autoStart: true,
                            resizeTo: canvas.parentElement,
                            backgroundColor: 0x00000000,
                            backgroundAlpha: 0
                        });
                        
                        const model = await PIXI.live2d.Live2DModel.from(modelUrl);
                        live2dModel = model;
                        
                        model.anchor.set(0.5, 0.5);
                        model.position.set(app.view.width / 2, app.view.height / 2);
                        model.scale.set(0.3);
                        
                        app.stage.addChild(model);
                        canvas.style.display = 'block';
                        avatarCanvas.style.display = 'none';
                        
                        console.log('Live2D 模型加载成功');
                        return;
                    }
                } catch (error) {
                    console.warn('Live2D 加载失败，使用动态头像:', error.message);
                }
            }
            
            // 使用动态 Canvas 头像
            initDynamicAvatar();
        }
        
        // ==================== 动态头像渲染 ====================
        function initDynamicAvatar() {
            const canvas = document.getElementById('avatarCanvas');
            if (!canvas) return;
            
            const ctx = canvas.getContext('2d');
            const dpr = window.devicePixelRatio || 1;
            
            // 设置画布大小
            function resizeCanvas() {
                const rect = canvas.parentElement.getBoundingClientRect();
                canvas.width = rect.width * dpr;
                canvas.height = rect.height * dpr;
                canvas.style.width = rect.width + 'px';
                canvas.style.height = rect.height + 'px';
                ctx.scale(dpr, dpr);
            }
            
            resizeCanvas();
            window.addEventListener('resize', resizeCanvas);
            
            // 动画循环
            function animate() {
                const width = canvas.width / dpr;
                const height = canvas.height / dpr;
                
                ctx.clearRect(0, 0, width, height);
                
                // 更新状态
                updateAvatarState();
                
                // 绘制头像
                drawAvatar(ctx, width / 2, height / 2, Math.min(width, height) * 0.35);
                
                requestAnimationFrame(animate);
            }
            
            animate();
            console.log('动态头像初始化成功');
        }
        
        function updateAvatarState() {
            const now = Date.now();
            
            // 呼吸动画
            avatarState.breathPhase = (now % 4000) / 4000 * Math.PI * 2;
            
            // 眨眼
            avatarState.blinkTimer -= 16;
            if (avatarState.blinkTimer <= 0) {
                if (avatarState.eyeOpen > 0.1) {
                    // 随机眨眼间隔 2-5秒
                    avatarState.blinkTimer = 2000 + Math.random() * 3000;
                }
            }
            
            // 眨眼动画
            if (avatarState.blinkTimer > 0 && avatarState.blinkTimer < 150) {
                const blinkProgress = avatarState.blinkTimer / 150;
                avatarState.eyeOpen = blinkProgress < 0.5 ? 1 - blinkProgress * 2 : (blinkProgress - 0.5) * 2;
            } else {
                avatarState.eyeOpen = 1;
            }
            
            // 说话时的嘴巴动画
            if (avatarState.isSpeaking) {
                avatarState.mouthOpen = 0.3 + Math.sin(now / 80) * 0.3 + Math.sin(now / 120) * 0.2;
            } else {
                avatarState.mouthOpen *= 0.85; // 平滑关闭
            }
            
            // 头部轻微晃动
            avatarState.headTilt = Math.sin(now / 2000) * 0.02;
        }
        
        function drawAvatar(ctx, cx, cy, size) {
            ctx.save();
            
            // 应用呼吸和头部倾斜
            const breathOffset = Math.sin(avatarState.breathPhase) * size * 0.01;
            ctx.translate(cx, cy + breathOffset);
            ctx.rotate(avatarState.headTilt);
            
            // 绘制光晕效果
            const glowGradient = ctx.createRadialGradient(0, 0, size * 0.5, 0, 0, size * 1.2);
            glowGradient.addColorStop(0, 'rgba(99, 102, 241, 0.15)');
            glowGradient.addColorStop(1, 'rgba(99, 102, 241, 0)');
            ctx.fillStyle = glowGradient;
            ctx.beginPath();
            ctx.arc(0, 0, size * 1.2, 0, Math.PI * 2);
            ctx.fill();
            
            // 绘制头发（后层）
            drawHair(ctx, size, 'back');
            
            // 绘制脸部
            drawFace(ctx, size);
            
            // 绘制眼睛
            drawEyes(ctx, size);
            
            // 绘制嘴巴
            drawMouth(ctx, size);
            
            // 绘制头发（前层）
            drawHair(ctx, size, 'front');
            
            // 绘制装饰
            drawDecorations(ctx, size);
            
            ctx.restore();
        }
        
        function drawFace(ctx, size) {
            // 脸部轮廓
            ctx.save();
            
            // 脸部渐变
            const faceGradient = ctx.createLinearGradient(0, -size * 0.5, 0, size * 0.6);
            faceGradient.addColorStop(0, '#ffecd2');
            faceGradient.addColorStop(1, '#fcb69f');
            
            ctx.fillStyle = faceGradient;
            ctx.beginPath();
            ctx.ellipse(0, size * 0.05, size * 0.65, size * 0.75, 0, 0, Math.PI * 2);
            ctx.fill();
            
            // 脸颊红晕
            ctx.fillStyle = 'rgba(255, 150, 150, 0.3)';
            ctx.beginPath();
            ctx.ellipse(-size * 0.4, size * 0.15, size * 0.15, size * 0.1, 0, 0, Math.PI * 2);
            ctx.fill();
            ctx.beginPath();
            ctx.ellipse(size * 0.4, size * 0.15, size * 0.15, size * 0.1, 0, 0, Math.PI * 2);
            ctx.fill();
            
            ctx.restore();
        }
        
        function drawEyes(ctx, size) {
            const eyeY = -size * 0.05;
            const eyeSpacing = size * 0.28;
            const eyeHeight = size * 0.18 * avatarState.eyeOpen;
            
            [-1, 1].forEach(side => {
                const ex = side * eyeSpacing;
                
                ctx.save();
                ctx.translate(ex, eyeY);
                
                // 眼白
                ctx.fillStyle = '#fff';
                ctx.beginPath();
                ctx.ellipse(0, 0, size * 0.14, eyeHeight, 0, 0, Math.PI * 2);
                ctx.fill();
                
                if (avatarState.eyeOpen > 0.3) {
                    // 瞳孔
                    const pupilGradient = ctx.createRadialGradient(0, 0, 0, 0, 0, size * 0.1);
                    pupilGradient.addColorStop(0, '#1a1a2e');
                    pupilGradient.addColorStop(0.7, '#4a4a6a');
                    pupilGradient.addColorStop(1, '#6366f1');
                    
                    ctx.fillStyle = pupilGradient;
                    ctx.beginPath();
                    ctx.ellipse(0, 0, size * 0.09, size * 0.11 * avatarState.eyeOpen, 0, 0, Math.PI * 2);
                    ctx.fill();
                    
                    // 高光
                    ctx.fillStyle = 'rgba(255, 255, 255, 0.9)';
                    ctx.beginPath();
                    ctx.ellipse(-size * 0.03, -size * 0.03, size * 0.025, size * 0.03, 0, 0, Math.PI * 2);
                    ctx.fill();
                    
                    ctx.fillStyle = 'rgba(255, 255, 255, 0.5)';
                    ctx.beginPath();
                    ctx.ellipse(size * 0.02, size * 0.02, size * 0.015, size * 0.015, 0, 0, Math.PI * 2);
                    ctx.fill();
                }
                
                // 眼睑/眉毛
                ctx.strokeStyle = '#5a4a4a';
                ctx.lineWidth = size * 0.02;
                ctx.lineCap = 'round';
                ctx.beginPath();
                ctx.arc(0, -size * 0.02, size * 0.15, -Math.PI * 0.8, -Math.PI * 0.2);
                ctx.stroke();
                
                ctx.restore();
            });
        }
        
        function drawMouth(ctx, size) {
            const mouthY = size * 0.32;
            const mouthOpen = avatarState.mouthOpen;
            
            ctx.save();
            ctx.translate(0, mouthY);
            
            if (mouthOpen > 0.05) {
                // 张开的嘴
                const mouthHeight = size * 0.08 + mouthOpen * size * 0.15;
                
                // 嘴巴外形
                ctx.fillStyle = '#8b4a5a';
                ctx.beginPath();
                ctx.ellipse(0, 0, size * 0.12, mouthHeight, 0, 0, Math.PI * 2);
                ctx.fill();
                
                // 舌头
                ctx.fillStyle = '#c97a8a';
                ctx.beginPath();
                ctx.ellipse(0, mouthHeight * 0.3, size * 0.08, mouthHeight * 0.5, 0, 0, Math.PI);
                ctx.fill();
                
                // 牙齿
                ctx.fillStyle = '#fff';
                ctx.beginPath();
                ctx.ellipse(0, -mouthHeight * 0.5, size * 0.08, mouthHeight * 0.3, 0, Math.PI, 0);
                ctx.fill();
            } else {
                // 闭合的微笑
                ctx.strokeStyle = '#8b5a5a';
                ctx.lineWidth = size * 0.02;
                ctx.lineCap = 'round';
                ctx.beginPath();
                ctx.arc(0, -size * 0.02, size * 0.1, Math.PI * 0.15, Math.PI * 0.85);
                ctx.stroke();
            }
            
            ctx.restore();
        }
        
        function drawHair(ctx, size, layer) {
            ctx.save();
            
            const hairGradient = ctx.createLinearGradient(-size * 0.8, -size, size * 0.8, size * 0.3);
            hairGradient.addColorStop(0, '#4a3f6b');
            hairGradient.addColorStop(0.5, '#6366f1');
            hairGradient.addColorStop(1, '#8b5cf6');
            
            ctx.fillStyle = hairGradient;
            
            if (layer === 'back') {
                // 后层头发
                ctx.beginPath();
                ctx.moveTo(-size * 0.7, -size * 0.2);
                ctx.quadraticCurveTo(-size * 0.9, size * 0.3, -size * 0.6, size * 0.7);
                ctx.quadraticCurveTo(-size * 0.3, size * 0.9, 0, size * 0.75);
                ctx.quadraticCurveTo(size * 0.3, size * 0.9, size * 0.6, size * 0.7);
                ctx.quadraticCurveTo(size * 0.9, size * 0.3, size * 0.7, -size * 0.2);
                ctx.quadraticCurveTo(size * 0.5, -size * 0.8, 0, -size * 0.85);
                ctx.quadraticCurveTo(-size * 0.5, -size * 0.8, -size * 0.7, -size * 0.2);
                ctx.fill();
            } else {
                // 前层刘海
                ctx.beginPath();
                ctx.moveTo(-size * 0.6, -size * 0.3);
                ctx.quadraticCurveTo(-size * 0.4, -size * 0.75, -size * 0.15, -size * 0.25);
                ctx.quadraticCurveTo(0, -size * 0.6, size * 0.15, -size * 0.25);
                ctx.quadraticCurveTo(size * 0.4, -size * 0.75, size * 0.6, -size * 0.3);
                ctx.quadraticCurveTo(size * 0.5, -size * 0.9, 0, -size * 0.95);
                ctx.quadraticCurveTo(-size * 0.5, -size * 0.9, -size * 0.6, -size * 0.3);
                ctx.fill();
                
                // 头发高光
                ctx.strokeStyle = 'rgba(255, 255, 255, 0.3)';
                ctx.lineWidth = size * 0.02;
                ctx.beginPath();
                ctx.moveTo(-size * 0.3, -size * 0.6);
                ctx.quadraticCurveTo(-size * 0.1, -size * 0.75, size * 0.1, -size * 0.55);
                ctx.stroke();
            }
            
            ctx.restore();
        }
        
        function drawDecorations(ctx, size) {
            // 头顶装饰（天线/发饰）
            ctx.save();
            
            const antennaWave = Math.sin(Date.now() / 300) * size * 0.02;
            
            // 发饰底座
            ctx.fillStyle = '#ffd700';
            ctx.beginPath();
            ctx.ellipse(0, -size * 0.9, size * 0.08, size * 0.04, 0, 0, Math.PI * 2);
            ctx.fill();
            
            // 小星星装饰
            ctx.fillStyle = '#ffd700';
            ctx.translate(0, -size * 1.05 + antennaWave);
            
            // 绘制星星
            ctx.beginPath();
            for (let i = 0; i < 5; i++) {
                const angle = (i * 2 * Math.PI / 5) - Math.PI / 2;
                const innerAngle = angle + Math.PI / 5;
                const outerR = size * 0.08;
                const innerR = size * 0.04;
                
                if (i === 0) {
                    ctx.moveTo(Math.cos(angle) * outerR, Math.sin(angle) * outerR);
                } else {
                    ctx.lineTo(Math.cos(angle) * outerR, Math.sin(angle) * outerR);
                }
                ctx.lineTo(Math.cos(innerAngle) * innerR, Math.sin(innerAngle) * innerR);
            }
            ctx.closePath();
            ctx.fill();
            
            // 星星高光
            ctx.fillStyle = 'rgba(255, 255, 255, 0.6)';
            ctx.beginPath();
            ctx.arc(-size * 0.02, -size * 0.02, size * 0.02, 0, Math.PI * 2);
            ctx.fill();
            
            ctx.restore();
        }
        
        // 设置头像说话状态
        function setAvatarSpeaking(speaking) {
            avatarState.isSpeaking = speaking;
            if (speaking) {
                avatarState.expression = 'happy';
            } else {
                avatarState.expression = 'normal';
            }
        }
        
        // ==================== 辅助函数 ====================
        function updateStatus(status, text) {
            statusIndicator.className = 'status-indicator ' + status;
            statusIndicator.querySelector('.status-text').textContent = text;
        }
        
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
        
        // ==================== 初始化 ====================
        
        // 页面加载完成后执行
        window.addEventListener('load', async function() {
            console.log('页面加载完成，检查登录状态...');
            
            try {
                // 检查用户是否已登录
                const res = await fetch('api.php/auth/check');
                const data = await res.json();
                
                if (data.is_logged_in && data.user) {
                    console.log('用户已登录:', data.user);
                    showUser(data.user);
                    
                    // 用户已登录，启动 WebSocket 连接
                    connectWebSocket();
                    
                    // 这里可以添加初始化 Live2D 的代码 (如果之前没初始化)
                    // initLive2D(); 
                } else {
                    console.log('用户未登录，显示登录框');
                    // 没登录，显示登录弹窗 (WebSocket 暂时不连，等登录成功再连)
                    document.getElementById('auth-modal').style.display = 'flex';
                }
            } catch (e) {
                console.error('鉴权检查失败:', e);
                // 出错也显示登录框保底
                document.getElementById('auth-modal').style.display = 'flex';
            }
        });
    </script>
</body>
</html>
