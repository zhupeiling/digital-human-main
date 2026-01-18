<?php
// src/Services/AuthService.php

class AuthService {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    // 注册
    public function register($username, $password) {
        // 1. 检查用户名是否存在
        $stmt = $this->pdo->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            return ['success' => false, 'message' => '用户名已存在'];
        }

        // 2. 密码加密 (使用 PHP 自带的安全哈希)
        $hash = password_hash($password, PASSWORD_DEFAULT);

        // 3. 插入数据库
        $stmt = $this->pdo->prepare("INSERT INTO users (username, password) VALUES (?, ?)");
        if ($stmt->execute([$username, $hash])) {
            return ['success' => true, 'message' => '注册成功，请登录'];
        }
        return ['success' => false, 'message' => '注册失败'];
    }

    // 登录
    public function login($username, $password) {
        $stmt = $this->pdo->prepare("SELECT id, username, password FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, $user['password'])) {
            // 设置 Session
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            return ['success' => true, 'user' => ['id' => $user['id'], 'username' => $user['username']]];
        }

        return ['success' => false, 'message' => '用户名或密码错误'];
    }

    // 获取当前用户
    public function getCurrentUser() {
        if (isset($_SESSION['user_id'])) {
            return ['id' => $_SESSION['user_id'], 'username' => $_SESSION['username']];
        }
        return null;
    }

    // 登出
    public function logout() {
        session_destroy();
        return ['success' => true];
    }
}